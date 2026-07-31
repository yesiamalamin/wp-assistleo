jQuery(document).ready(function ($) {
    "use strict";

    var params = window.leorickey_chatbot_params;
    var $container = $("#leorickey-chatbot-container");
    var sessionId = "session_" + new Date().getTime() + "_" + Math.random().toString(36).substr(2, 9);
    var messages = [];
    var HISTORY_KEY = "leorickey_conversation";
    var USER_INFO_KEY = "leorickey_user_info";
    var hasOpenedOnce = false;

    var supportsVoice = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder);
    var mediaRecorder = null;
    var audioChunks = [];
    var isRecording = false;
    var recordingAutoStopTimer = null;

    var isCollectingUserInfo = false;
    var collectionStep = 0;
    var collectedUserData = { name: "", email: "", profession: "" };

    // A visitor is "known" (skip the name/email/profession questions)
    // if they're logged into WordPress, or if we already collected their
    // info in an earlier visit on this browser.
    function isKnownUser() {
        return !!(params.logged_in_user && params.logged_in_user.email) || localStorage.getItem(USER_INFO_KEY) !== null;
    }

    function getKnownUserName() {
        if (params.logged_in_user && params.logged_in_user.name) { return params.logged_in_user.name; }
        try {
            var stored = localStorage.getItem(USER_INFO_KEY);
            if (stored) {
                var parsed = JSON.parse(stored);
                if (parsed && parsed.name) { return parsed.name; }
            }
        } catch (err) { /* ignore malformed storage */ }
        return "";
    }

    function resetUserInfoCollection() {
        collectionStep = 0;
        collectedUserData = { name: "", email: "", profession: "" };
    }

    // --- Conversation persistence (one single thread, not per-feature) ---

    function saveHistoryToStorage() {
        try {
            localStorage.setItem(HISTORY_KEY, JSON.stringify({ messages: messages, last_updated: new Date().getTime() }));
        } catch (err) {
            console.error("Error saving to local storage:", err);
        }
    }

    function isExpired(lastUpdated, ttlSeconds) {
        return (new Date().getTime() - lastUpdated) > 1000 * ttlSeconds;
    }

    function loadHistoryFromStorage() {
        try {
            var raw = localStorage.getItem(HISTORY_KEY);
            if (!raw) { return []; }
            var saved = JSON.parse(raw);
            var ttlMinutes = params.i18n.chat_expire;
            var ttlSeconds = 60 * ttlMinutes;
            if (ttlSeconds > 0 && saved.last_updated && isExpired(saved.last_updated, ttlSeconds)) {
                localStorage.removeItem(HISTORY_KEY);
                return [];
            }
            return saved.messages || [];
        } catch (err) {
            console.error("Error loading or processing local storage:", err);
            return [];
        }
    }

    // --- Bot response formatting (bold / bullet / numbered lists -> HTML) ---

    function formatBotResponse(text) {
        var hasBullets = text.includes("1.") || text.includes("\u2022") || text.includes("*");
        var hasBold = text.includes("**") || text.includes("##");
        if (!hasBullets && !hasBold) {
            return text.split("\n").map(function (l) { return l.trim(); })
                .filter(function (l) { return l.length > 0; })
                .map(function (l) { return "<p>" + l + "</p>"; }).join("");
        }
        var converted = text
            .replace(/\*\*(.*?)\*\*/g, "<strong>$1</strong>")
            .replace(/^\s*[\*\-\u2022]\s+(.+)$/gm, "<li>$1</li>")
            .replace(/^\s*(\d+)\.\s+(.+)$/gm, "<li>$2</li>");
        var html = converted.split("\n").map(function (line) {
            line = line.trim();
            if (!line) { return ""; }
            if (line.startsWith("<li>")) { return line; }
            return "<p>" + line + "</p>";
        }).join("\n");
        html = html.replace(/((?:<li>(?:(?!<\/li>).)*<\/li>\n*)+)/g, function (block) {
            return /^\d+\./.test(block) ? "<ol>" + block + "</ol>" : "<ul>" + block + "</ul>";
        });
        return '<div class="ai-response-formatted">' + html + '</div>';
    }

    // --- Messages ---

    function appendMessage(role, rawText, shouldStore) {
        if (shouldStore === undefined) { shouldStore = true; }
        var $body = $(".leorickey-chat-body");
        $body.find(".typing-indicator").remove();

        var text = role === "bot" ? formatBotResponse(rawText) : rawText;
        var avatarHtml = (role === "bot" && params.agent_avatar_url) ? '<img src="' + params.agent_avatar_url + '" alt="" class="avatar" onerror="this.remove()">' : "";

        var playButtonHtml = "";
        if (role === "bot" && supportsVoice) {
            playButtonHtml = '<button class="play-voice-btn" data-text="' + encodeURIComponent(rawText) + '" title="Play Voice"><i class="fa-solid fa-volume-low"></i></button>';
        }
        var feedbackHtml = (role === "bot") ? '<span class="leorickey-feedback"><button class="feedback-btn feedback-up" data-excerpt="' + encodeURIComponent(rawText.substring(0, 200)) + '" title="Helpful">\uD83D\uDC4D</button><button class="feedback-btn feedback-down" data-excerpt="' + encodeURIComponent(rawText.substring(0, 200)) + '" title="Not helpful">\uD83D\uDC4E</button></span>' : "";

        var actionsHtml = (playButtonHtml || feedbackHtml) ? '<div class="leorickey-message-actions">' + playButtonHtml + feedbackHtml + '</div>' : '';
        var html = '<div class="leorickey-message ' + role + '">' + avatarHtml + '<div class="leorickey-message-content"><div class="text">' + text + '</div>' + actionsHtml + '</div></div>';
        $body.append(html);

        if (shouldStore && role && rawText) {
            messages.push({ role: role === "bot" ? "assistant" : "user", content: rawText });
            saveHistoryToStorage();
        }
        $body.scrollTop($body[0].scrollHeight);
    }

    var idleNudgeTimer = null;

    function scheduleIdleNudge() {
        if (idleNudgeTimer) { clearTimeout(idleNudgeTimer); }
        idleNudgeTimer = setTimeout(function () {
            if (isCollectingUserInfo) { return; }
            var $body = $(".leorickey-chat-body");
            if ($body.find(".leorickey-quick-commands").length > 0 && $body.find(".leorickey-quick-commands").last().is(":visible") && $body.children().last().hasClass("leorickey-quick-commands")) {
                return; // already showing suggestions as the last thing
            }
            appendQuickCommands();
        }, 25000);
    }

    function appendQuickCommands() {
        var $body = $(".leorickey-chat-body");
        var flags = params.feature_flags || { chat: true, jobs: true, cv: true, interview: true };
        var showHumanOption = !params.business_hours_enabled || params.is_within_business_hours;
        var html = '<div class="leorickey-quick-commands">'
            + (flags.jobs ? '<button class="quick-command-btn" data-command="jobs"><span class="option-icon">\uD83E\uDDF3</span><span>' + params.i18n.find_jobs + '</span></button>' : '')
            + (flags.cv ? '<button class="quick-command-btn" data-command="cv"><span class="option-icon">\uD83D\uDCC4</span><span>' + params.i18n.cv_analysis + '</span></button>' : '')
            + (flags.interview ? '<button class="quick-command-btn" data-command="interview"><span class="option-icon">\uD83C\uDFA4</span><span>' + params.i18n.interview_with_ai + '</span></button>' : '')
            + (showHumanOption ? '<button class="quick-command-btn" data-command="human"><span class="option-icon">\uD83D\uDC64</span><span>Talk to a human</span></button>' : '')
            + '</div>';
        $body.append(html);

        if (params.suggested_questions && params.suggested_questions.length > 0) {
            var suggestionsHtml = '<div class="leorickey-suggested-questions">';
            params.suggested_questions.slice(0, 5).forEach(function (q) {
                suggestionsHtml += '<button class="suggested-question-btn" data-question="' + encodeURIComponent(q) + '">' + q + '</button>';
            });
            suggestionsHtml += '</div>';
            $body.append(suggestionsHtml);
        }

        $body.scrollTop($body[0].scrollHeight);
    }

    function showTypingIndicator() {
        var $body = $(".leorickey-chat-body");
        var avatarHtml = params.agent_avatar_url ? '<img src="' + params.agent_avatar_url + '" alt="" class="avatar" onerror="this.remove()">' : "";
        var html = '<div class="leorickey-message bot typing-indicator">' + avatarHtml
            + '<div class="text"><span class="typing-dot"></span><span class="typing-dot"></span><span class="typing-dot"></span></div></div>';
        $body.append(html);
        $body.scrollTop($body[0].scrollHeight);
    }

    function hideTypingIndicator() {
        $(".typing-indicator").remove();
    }

    // --- Name/email/profession intro flow (runs once, right at the start,
    // only for visitors we don't already recognize) ---

    function handleUserInfoAnswer(answer) {
        switch (collectionStep) {
            case 0:
                collectedUserData.name = answer;
                appendMessage("bot", "Thank you! What's your email address?");
                collectionStep++;
                break;
            case 1:
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(answer)) {
                    appendMessage("bot", "That doesn't look like a valid email address. Please try again.");
                    return;
                }
                collectedUserData.email = answer;
                appendMessage("bot", "Great! What's your profession?");
                collectionStep++;
                break;
            case 2:
                collectedUserData.profession = answer;
                submitCollectedUserInfo();
                break;
        }
    }

    function submitCollectedUserInfo() {
        $.ajax({
            url: params.ajax_url,
            type: "POST",
            data: { action: "leorickey_save_user_data", nonce: params.nonce, user_data: collectedUserData },
            success: function (response) {
                if (response.success) {
                    localStorage.setItem(USER_INFO_KEY, JSON.stringify(collectedUserData));
                    isCollectingUserInfo = false;
                    if (params.business_hours_enabled && !params.is_within_business_hours) {
                        appendMessage("bot", params.offline_message, false);
                    }
                    appendMessage("bot", "Thanks " + collectedUserData.name + "! " + params.welcome_message);
                    messages.push({
                        role: "system",
                        content: "User Info - Name: " + collectedUserData.name + ", Email: " + collectedUserData.email + ", Profession: " + collectedUserData.profession
                    });
                    appendQuickCommands();
                } else {
                    appendMessage("bot", "There was an error saving your information. Please try again.");
                    resetUserInfoCollection();
                }
            },
            error: function () {
                appendMessage("bot", "There was an error saving your information. Please try again.");
                resetUserInfoCollection();
            }
        });
    }

    function startUserInfoCollection() {
        isCollectingUserInfo = true;
        resetUserInfoCollection();
        appendMessage("bot", "Welcome! Before we start, I'd like to know a bit about you. What's your name?", true);
    }

    // --- Sending a chat message (single unified conversation - the AI
    // itself figures out what the user wants from the message content) ---

    function requestHumanHandoff() {
        appendMessage("user", "I'd like to talk to a human, please.");
        showTypingIndicator();
        var lastMessages = messages.slice(-3).map(function (m) { return m.role + ": " + m.content; }).join(" | ");
        $.ajax({
            url: params.ajax_url,
            type: "POST",
            data: { action: "leorickey_request_human", nonce: params.nonce, recent_message: lastMessages },
            success: function (response) {
                hideTypingIndicator();
                appendMessage("bot", (response.data && response.data.message) || "Someone from our team will reach out to you soon.");
            },
            error: function () {
                hideTypingIndicator();
                appendMessage("bot", "I couldn't reach our team right now, but you can contact us directly using the links below.");
            }
        });
    }

    function sendMessage(presetText) {
        var $input = $("#leorickey-user-input");
        var text = presetText !== undefined ? presetText : $input.val().trim();
        if (!text) { return; }

        appendMessage("user", text);
        if (presetText === undefined) { $input.val(""); }
        if (idleNudgeTimer) { clearTimeout(idleNudgeTimer); }

        if (isCollectingUserInfo) {
            handleUserInfoAnswer(text);
            return;
        }

        showTypingIndicator();
        $.ajax({
            url: params.ajax_url,
            type: "POST",
            data: { action: "leorickey_handle_chat", nonce: params.nonce, message: text, history: messages, mode: "chat", session_id: sessionId },
            success: function (response) {
                hideTypingIndicator();
                if (response.success && response.data.message) {
                    appendMessage("bot", response.data.message);
                } else {
                    appendMessage("bot", (response.data && response.data.message) || "Sorry, I could not process your request.");
                }
                scheduleIdleNudge();
            },
            error: function () {
                hideTypingIndicator();
                appendMessage("bot", "Sorry, there was a connection error.");
                scheduleIdleNudge();
            }
        });
    }

    // --- CV upload (always available via the attach button - not gated
    // behind a special screen) ---

    function uploadCv(file) {
        if (!file) { return; }

        appendMessage("user", "Uploading CV: " + file.name);
        showTypingIndicator();

        var formData = new FormData();
        formData.append("action", "leorickey_cv_analysis");
        formData.append("nonce", params.nonce_cv);
        formData.append("cv_file", file);
        formData.append("session_id", sessionId);

        $.ajax({
            url: params.ajax_url,
            type: "POST",
            data: formData,
            processData: false,
            contentType: false,
            success: function (response) {
                hideTypingIndicator();
                if (response.success && response.data) {
                    appendMessage("bot", response.data.message || "CV analyzed successfully");
                    var result = response.data.data;
                    if (result) {
                        appendMessage("bot", buildCvAnalysisHtml(result));
                        appendMessage("bot", "Want me to find jobs matching this, or set up a mock interview based on your CV?", false);
                        appendQuickCommands();
                    } else {
                        appendMessage("bot", "Error: Analysis data structure not found.");
                    }
                } else {
                    appendMessage("bot", (response.data && response.data.message) || "Sorry, an error occurred during analysis.");
                }
            },
            error: function () {
                hideTypingIndicator();
                appendMessage("bot", "Sorry, a connection error occurred while uploading your CV.");
            }
        });
    }

    function buildCvAnalysisHtml(result) {
        var html = '<div class="h-cv-analysis">';
        html += "<p><b>CV Analysis Result</b></p>";
        html += "<p><b>Score:</b> " + (result.score || "N/A") + "/100</p>";
        html += "<p><b>Summary:</b> " + (result.summary || "N/A") + "</p>";
        html += buildCvListSection("Strengths", result.strengths);
        html += buildCvListSection("Weaknesses", result.weaknesses);
        html += buildCvListSection("Suggestions", result.suggestions);
        if (result.relevant_jobs && result.relevant_jobs.length > 0) {
            html += "<p><b>Jobs for You:</b></p><ul>";
            result.relevant_jobs.forEach(function (job) {
                if (typeof job === "object" && job.title) {
                    html += "<li>" + (job.link ? '<a href="' + job.link + '" target="_blank">' + job.title + "</a>" : job.title) + "</li>";
                }
            });
            html += "</ul>";
        }
        html += "</div>";
        return html;
    }

    function buildCvListSection(label, items) {
        if (!items || items.length === 0) { return ""; }
        var html = "<p><b>" + label + ":</b></p><ul>";
        items.forEach(function (item) { html += "<li>" + item + "</li>"; });
        html += "</ul>";
        return html;
    }

    // --- Voice recording (mic button -> Whisper transcription) ---

    function startVoiceRecording() {
        if (!supportsVoice) { console.warn("Voice recording not supported in this browser"); return; }
        navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
            mediaRecorder = new MediaRecorder(stream);
            mediaRecorder.ondataavailable = function (e) { audioChunks.push(e.data); };
            mediaRecorder.onstop = function () {
                var blob = new Blob(audioChunks, { type: "audio/wav" });
                uploadVoiceRecording(blob);
                audioChunks = [];
            };
        }).catch(function (err) {
            console.error("Error accessing microphone:", err);
            alert("Could not access microphone. Please check your browser permissions.");
        });
    }

    function beginRecordingUi() {
        if (!mediaRecorder || isRecording) { return; }
        audioChunks = [];
        mediaRecorder.start();
        isRecording = true;

        var $micBtn = $("#voice-record-btn");
        $micBtn.addClass("recording").html('<i class="fa-solid fa-stop"></i>').attr("title", "Stop Recording");
        $(".input-area").addClass("recording");
        $(".send-btn").hide();

        var $input = $("#leorickey-user-input");
        $input.attr("placeholder", "\uD83D\uDD34 Recording... Click stop button to finish").prop("disabled", true).val("");

        recordingAutoStopTimer = setTimeout(function () { if (isRecording) { stopRecordingUi(); } }, 30000);
    }

    function stopRecordingUi() {
        if (!mediaRecorder || !isRecording) { return; }
        mediaRecorder.stop();
        isRecording = false;
        if (recordingAutoStopTimer) { clearTimeout(recordingAutoStopTimer); recordingAutoStopTimer = null; }

        var $micBtn = $("#voice-record-btn");
        $micBtn.removeClass("recording").html('<i class="fa-solid fa-microphone"></i>').attr("title", "Voice Input");
        $(".input-area").removeClass("recording");
        $(".send-btn").show();
        $("#leorickey-user-input").attr("placeholder", "Processing voice...").prop("disabled", true);
    }

    function uploadVoiceRecording(blob) {
        var formData = new FormData();
        formData.append("action", "leorickey_voice_to_text");
        formData.append("nonce", params.nonce);
        formData.append("audio_file", blob, "voice_input.wav");

        showTypingIndicator();
        $.ajax({
            url: params.ajax_url,
            type: "POST",
            data: formData,
            processData: false,
            contentType: false,
            success: function (response) {
                hideTypingIndicator();
                var $input = $("#leorickey-user-input");
                $input.prop("disabled", false).attr("placeholder", params.i18n.type_a_message);
                $(".send-btn").show();
                if (response.success && response.data.transcription) {
                    var transcription = response.data.transcription;
                    $input.val(transcription);
                    if (transcription.trim()) {
                        $input.focus();
                        setTimeout(function () { if ($input.val() === transcription) { sendMessage(); } }, 2000);
                    }
                } else {
                    appendMessage("bot", "Sorry, I could not understand your voice input. Please try again or type your message.");
                }
            },
            error: function () {
                hideTypingIndicator();
                var $input = $("#leorickey-user-input");
                $input.prop("disabled", false).attr("placeholder", params.i18n.type_a_message);
                $(".send-btn").show();
                appendMessage("bot", "Sorry, there was an error processing your voice input.");
            }
        });
    }

    // --- Text-to-speech playback for a bot message ---

    function playTextAsVoice(text) {
        var formData = new FormData();
        formData.append("action", "leorickey_text_to_speech");
        formData.append("nonce", params.nonce);
        formData.append("text", text);

        $.ajax({
            url: params.ajax_url,
            type: "POST",
            data: formData,
            processData: false,
            contentType: false,
            success: function (response) {
                if (response.success && response.data.audio_data) {
                    var binary = atob(response.data.audio_data);
                    var bytes = new Uint8Array(binary.length);
                    for (var i = 0; i < binary.length; i++) { bytes[i] = binary.charCodeAt(i); }
                    var blob = new Blob([bytes], { type: response.data.mime_type });
                    var url = URL.createObjectURL(blob);
                    var audio = new Audio(url);
                    audio.play().catch(function (err) {
                        console.error("Error playing audio:", err);
                        alert("Could not play audio. Please try again.");
                    });
                    audio.addEventListener("ended", function () { URL.revokeObjectURL(url); });
                } else {
                    alert("Could not generate voice for this message. Please try again.");
                }
            },
            error: function () { alert("Error generating voice. Please try again."); }
        });
    }

    // --- Header (single version - no separate "specific mode" header) ---

    function buildHeaderHtml() {
        var statusText = (params.i18n && params.i18n.online_status) || "Online";
        var avatarHtml = params.bot_icon_url ? '<img src="' + params.bot_icon_url + '" alt="" class="leorickey-header-avatar" onerror="this.remove()">' : '<span class="leorickey-header-avatar leorickey-header-avatar-fallback"></span>';

        return '<div class="leorickey-chat-header">'
            + '<div class="leorickey-header-info">'
            +   '<div class="leorickey-header-avatar-wrap">' + avatarHtml + '<span class="leorickey-status-dot"></span></div>'
            +   '<div class="leorickey-header-text">'
            +     '<h3 class="main-header-title">' + params.i18n.chatbox_default_title + '</h3>'
            +     '<span class="leorickey-header-status">' + statusText + '</span>'
            +   '</div>'
            + '</div>'
            + '<button class="close-btn" aria-label="Close">&times;</button>'
            + '</div>';
    }

    function buildFooterHtml() {
        var micButton = supportsVoice ? '<button class="voice-btn" id="voice-record-btn" title="Voice Input"><i class="fa-solid fa-microphone"></i></button>' : "";
        var flags = params.feature_flags || { cv: true };
        var attachButton = flags.cv ? '<button class="attach-btn" id="leorickey-attach-btn" title="Attach CV (PDF or DOCX)"><i class="fa-solid fa-paperclip"></i></button><input type="file" id="cv-file-input" accept=".pdf,.docx" style="display:none;">' : "";
        return '<div class="input-area">'
            + attachButton
            + '<input type="text" id="leorickey-user-input" placeholder="' + params.i18n.type_a_message + '" autocomplete="off">'
            + micButton
            + '<button class="send-btn" aria-label="Send">&#10147;</button>'
            + '</div>';
    }

    // --- Opening the widget for the first time this session ---

    function getStoredUserData() {
        try {
            var stored = localStorage.getItem(USER_INFO_KEY);
            return stored ? JSON.parse(stored) : null;
        } catch (err) { return null; }
    }

    /**
     * A visitor recognized only via localStorage (not WP login) is known
     * to the BROWSER, but the server has no idea who they are this fresh
     * session - without this, their persisted history/identity never
     * actually reaches the backend, silently breaking "remember me".
     * This resends their cached info to the same endpoint the intro
     * questions use, quietly, so the server re-links this session to
     * their record and restores their history.
     */
    function silentlyReidentifyKnownUser(onDone) {
        var stored = getStoredUserData();
        if (!stored || !stored.email) { if (onDone) { onDone(); } return; }
        $.ajax({
            url: params.ajax_url,
            type: "POST",
            data: { action: "leorickey_save_user_data", nonce: params.nonce, user_data: stored },
            complete: function () { if (onDone) { onDone(); } }
        });
    }

    function openWidget() {
        $(".leorickey-launcher .icon-open").hide();
        $(".leorickey-launcher .icon-close").show();
        $(".leorickey-chat-window").addClass("open");
        $(".leorickey-docked-bar").hide();

        if (hasOpenedOnce) { return; }
        hasOpenedOnce = true;

        $(".leorickey-chat-footer").html(buildFooterHtml());

        messages = loadHistoryFromStorage();
        if (messages.length > 0) {
            messages.forEach(function (item) {
                if (item.role === "system") { return; }
                appendMessage(item.role === "assistant" ? "bot" : "user", item.content, false);
            });
            var isLoggedInAlready = !!(params.logged_in_user && params.logged_in_user.email);
            if (!isLoggedInAlready && isKnownUser()) {
                // Re-identify the visitor to the server on every open, not
                // just the very first one - otherwise a brand new session
                // (transient expired, or a different session_id) never
                // learns who this returning visitor is, and nothing gets
                // persisted or recognized from here on.
                silentlyReidentifyKnownUser();
            }
            appendQuickCommands();
            scheduleIdleNudge();
            return;
        }

        if (!isKnownUser()) {
            startUserInfoCollection();
        } else {
            var knownName = getKnownUserName();
            var greeting = knownName ? ("Welcome back, " + knownName + "! " + params.welcome_message) : params.welcome_message;
            var isLoggedIn = !!(params.logged_in_user && params.logged_in_user.email);
            if (!isLoggedIn) {
                silentlyReidentifyKnownUser();
            }
            if (params.business_hours_enabled && !params.is_within_business_hours) {
                appendMessage("bot", params.offline_message, false);
            }
            appendMessage("bot", greeting, true);
            appendQuickCommands();
        }
    }

    function closeWidget() {
        $(".leorickey-launcher .icon-open").show();
        $(".leorickey-launcher .icon-close").hide();
        $(".leorickey-chat-window").removeClass("open");
        $(".leorickey-docked-bar").css("display", "flex");
    }

    // --- Build the widget shell and wire up all event handlers ---

    $container.html(
        '<div class="leorickey-docked-bar">'
        + '<input type="text" id="leorickey-docked-input" placeholder="' + (params.i18n.type_a_message || 'Write a message...') + '" autocomplete="off">'
        + '<button class="leorickey-docked-send" aria-label="Send">&#8593;</button>'
        + '</div>'
        + '<div class="leorickey-launcher">'
        + '<img src="' + params.bot_icon_url + '" alt="Chat Icon" class="icon-open">'
        + '<span class="icon-close">&times;</span>'
        + '</div>'
        + '<div class="leorickey-chat-window">'
        + buildHeaderHtml()
        + '<div class="leorickey-chat-body"></div>'
        + '<div class="leorickey-chat-footer"></div>'
        + '</div>'
    );

    var themeMode = params.theme_mode || "light";
    var wantsDark = themeMode === "dark" || (themeMode === "auto" && window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches);
    if (wantsDark) { $(".leorickey-chat-window").addClass("leorickey-dark"); }

    function openWidgetWithMessage(text) {
        openWidget();
        setTimeout(function () { sendMessage(text); }, 350); // let the widget/footer finish rendering first
    }

    $container.on("click", ".leorickey-docked-send", function () {
        var text = $("#leorickey-docked-input").val().trim();
        if (!text) { $(".leorickey-launcher").trigger("click"); return; }
        $("#leorickey-docked-input").val("");
        openWidgetWithMessage(text);
    });
    $container.on("keypress", "#leorickey-docked-input", function (e) {
        if (e.which === 13) { $(".leorickey-docked-send").trigger("click"); }
    });

    $container.on("click", ".leorickey-launcher", function () {
        if ($(".leorickey-chat-window").hasClass("open")) {
            closeWidget();
        } else {
            openWidget();
        }
    });

    $container.on("click", ".close-btn", closeWidget);

    $container.on("click", ".send-btn", function () { sendMessage(); });

    $container.on("keypress", "#leorickey-user-input", function (e) {
        if (e.which === 13) { sendMessage(); }
    });

    $container.on("click", "#leorickey-attach-btn", function () {
        $("#cv-file-input").trigger("click");
    });

    $container.on("change", "#cv-file-input", function (e) {
        var file = e.target.files[0];
        uploadCv(file);
        $(this).val("");
    });

    $container.on("click", ".quick-command-btn", function () {
        var command = $(this).data("command");
        if (command === "cv") {
            appendMessage("user", "I'd like to get my CV analyzed.");
            appendMessage("bot", "Sure! Use the paperclip icon next to the message box to upload your CV (PDF or DOCX) and I'll analyze it right here.");
            return;
        }
        if (command === "human") {
            requestHumanHandoff();
            return;
        }
        var presetText = command === "jobs" ? "I'm looking for a job, can you help me find one?" : "I'd like to practice with a mock interview.";
        sendMessage(presetText);
    });

    $container.on("click", ".suggested-question-btn", function () {
        var question = decodeURIComponent($(this).data("question"));
        sendMessage(question);
    });

    $container.on("click", ".feedback-btn", function () {
        var $btn = $(this);
        if ($btn.hasClass("feedback-sent")) { return; }
        var rating = $btn.hasClass("feedback-up") ? "up" : "down";
        var excerpt = decodeURIComponent($btn.data("excerpt"));
        $btn.closest(".leorickey-feedback").find(".feedback-btn").addClass("feedback-sent").prop("disabled", true);
        $btn.addClass("feedback-selected");
        $.ajax({
            url: params.ajax_url,
            type: "POST",
            data: { action: "leorickey_feedback", nonce: params.nonce, rating: rating, message_excerpt: excerpt }
        });
    });

    $container.on("click", "#voice-record-btn", function (e) {
        e.preventDefault();
        if (!supportsVoice) {
            alert("Voice recording is not supported in your browser. Please type your message instead.");
            return;
        }
        if (!mediaRecorder) {
            startVoiceRecording();
            setTimeout(function () { if (mediaRecorder) { beginRecordingUi(); } }, 400);
            return;
        }
        if (isRecording) { stopRecordingUi(); } else { beginRecordingUi(); }
    });

    $container.on("click", ".play-voice-btn", function (e) {
        e.preventDefault();
        var $btn = $(this);
        var text = decodeURIComponent($btn.data("text"));
        var originalHtml = $btn.html();
        $btn.html('<i class="fa-solid fa-spinner fa-spin"></i>').prop("disabled", true);
        playTextAsVoice(text);
        setTimeout(function () { $btn.html(originalHtml); $btn.prop("disabled", false); }, 2000);
    });
});
