jQuery(document).ready(function ($) {
    "use strict";

    $(".leorickey-sidebar-nav .leorickey-side-tab").on("click", function (e) {
        e.preventDefault();
        var target = $(this).data("tab");
        $(".leorickey-side-tab").removeClass("active");
        $(this).addClass("active");
        $(".leorickey-dashboard-content .tab-content").removeClass("active");
        $("#" + target).addClass("active");
    });

    $(document).on("click", ".leorickey-view-thread-btn", function () {
        var targetId = $(this).data("target");
        $("#" + targetId).toggle();
        $(this).text($(this).text() === "View" ? "Hide" : "View");
    });

    function updateLivePreview() {
        var $preview = $(".leorickey-preview-window");
        if (!$preview.length) { return; }
        var primary = $('[data-preview="primary_color"]').val() || "#2563eb";
        var headerBg = $('[data-preview="header_bg_color"]').val() || "#ffffff";
        var botBubbleBg = $('[data-preview="bot_bubble_bg_color"]').val() || "#ffffff";
        var themeMode = $('[data-preview="theme_mode"]').val() || "light";

        $preview.toggleClass("is-dark", themeMode === "dark");
        $(".leorickey-preview-user").css("background-color", primary);
        if (themeMode !== "dark") {
            $(".leorickey-preview-header").css("background-color", headerBg);
            $(".leorickey-preview-bot").css("background-color", botBubbleBg);
        } else {
            $(".leorickey-preview-header").css("background-color", "");
            $(".leorickey-preview-bot").css("background-color", "");
        }
    }

    // Color pickers fire their change event on the underlying input;
    // Iris (WP's color picker) also triggers a plain "change".
    $(document).on("change input", "[data-preview]", updateLivePreview);
    updateLivePreview();

    // --- Chatbot icon picker (built-in swatches + custom image upload) ---

    function markSelectedIconSwatch() {
        $(".leorickey-icon-swatch").each(function () {
            var $swatch = $(this);
            $swatch.toggleClass("is-selected", $swatch.find('input[type="radio"]').is(":checked"));
        });
    }
    markSelectedIconSwatch();

    $(document).on("change", '.leorickey-icon-swatch input[type="radio"]', function () {
        markSelectedIconSwatch();
        var $previewIcon = $("#leorickey-preview-icon");
        if (!$previewIcon.length) { return; }
        if ($(this).val() === "custom") {
            var customUrl = $("#chatbot_image").val();
            if (customUrl) { $previewIcon.attr("src", customUrl); }
        } else {
            var iconUrl = $(this).data("icon-url");
            if (iconUrl) { $previewIcon.attr("src", iconUrl); }
        }
    });

    $(document).on("click", "#leorickey-upload-icon-btn", function (e) {
        e.preventDefault();
        if (typeof wp === "undefined" || !wp.media) { return; }
        var frame = wp.media({
            title: "Select Chatbot Icon",
            button: { text: "Use this image" },
            multiple: false,
            library: { type: "image" }
        });
        frame.on("select", function () {
            var attachment = frame.state().get("selection").first().toJSON();
            $("#chatbot_image").val(attachment.url);
            $("#leorickey-custom-icon-preview").attr("src", attachment.url).show();
            $("#leorickey-remove-icon-btn").show();
            $('.leorickey-icon-swatch-custom input[type="radio"]').prop("checked", true).trigger("change");
        });
        frame.open();
    });

    $(document).on("click", "#leorickey-remove-icon-btn", function (e) {
        e.preventDefault();
        $("#chatbot_image").val("");
        $("#leorickey-custom-icon-preview").attr("src", "").hide();
        $(this).hide();
    });

    // --- Home Screen: banner image uploader ---

    $(document).on("click", "#leorickey-upload-banner-btn", function (e) {
        e.preventDefault();
        if (typeof wp === "undefined" || !wp.media) { return; }
        var frame = wp.media({
            title: "Select Banner Image",
            button: { text: "Use this image" },
            multiple: false,
            library: { type: "image" }
        });
        frame.on("select", function () {
            var attachment = frame.state().get("selection").first().toJSON();
            $("#banner_image").val(attachment.url);
            $("#leorickey-banner-preview-img").attr("src", attachment.url).show();
            $("#leorickey-remove-banner-btn").show();
        });
        frame.open();
    });

    $(document).on("click", "#leorickey-remove-banner-btn", function (e) {
        e.preventDefault();
        $("#banner_image").val("");
        $("#leorickey-banner-preview-img").attr("src", "").hide();
        $(this).hide();
    });

    // --- Home Screen: Live Chat method fields (show only the one in use) ---

    function updateLiveChatFieldVisibility() {
        var method = $("#leorickey_live_chat_method").val();
        $(".leorickey-live-chat-field").each(function () {
            $(this).closest("tr").toggle($(this).data("method") === method);
        });
    }
    if ($("#leorickey_live_chat_method").length) {
        updateLiveChatFieldVisibility();
        $(document).on("change", "#leorickey_live_chat_method", updateLiveChatFieldVisibility);
    }

    // --- Training tab ---
    // --- Training tab ---
    $(document).on("click", "#leorickey-train-url-btn", function () {
        var url = $("#leorickey-training-url").val().trim();
        var $status = $("#leorickey-training-url-status");
        var $btn = $(this);
        if (!url) {
            $status.text("Please enter a URL.").css("color", "#dc2626");
            return;
        }
        $btn.prop("disabled", true).text("Fetching...");
        $status.text("");
        $.ajax({
            url: leorickey_admin.ajax_url,
            type: "POST",
            data: { action: "leorickey_train_from_url", nonce: leorickey_admin.nonce, url: url },
            success: function (response) {
                $btn.prop("disabled", false).text("Fetch & Train");
                if (response.success) {
                    $status.text(response.data.message).css("color", "#16a34a");
                    setTimeout(function () { location.reload(); }, 1200);
                } else {
                    $status.text((response.data && response.data.message) || "Error").css("color", "#dc2626");
                }
            },
            error: function () {
                $btn.prop("disabled", false).text("Fetch & Train");
                $status.text("Connection error.").css("color", "#dc2626");
            }
        });
    });

    $(document).on("click", "#leorickey-add-training-btn", function () {
        var question = $("#leorickey-training-question").val().trim();
        var answer = $("#leorickey-training-answer").val().trim();
        var $status = $("#leorickey-training-status");
        if (!question || !answer) {
            $status.text("Please fill in both fields.").css("color", "#dc2626");
            return;
        }
        $.ajax({
            url: leorickey_admin.ajax_url,
            type: "POST",
            data: { action: "leorickey_add_training", nonce: leorickey_admin.nonce, question: question, answer: answer },
            success: function (response) {
                if (response.success) {
                    $status.text("Added!").css("color", "#16a34a");
                    location.reload();
                } else {
                    $status.text((response.data && response.data.message) || "Error").css("color", "#dc2626");
                }
            }
        });
    });

    $(document).on("click", ".leorickey-delete-training-btn", function () {
        if (!confirm("Delete this trained answer?")) { return; }
        var id = $(this).data("id");
        var $row = $(this).closest("tr");
        $.ajax({
            url: leorickey_admin.ajax_url,
            type: "POST",
            data: { action: "leorickey_delete_training", nonce: leorickey_admin.nonce, id: id },
            success: function (response) {
                if (response.success) { $row.fadeOut(200, function () { $row.remove(); }); }
            }
        });
    });

    $(document).on("click", "#leorickey-save-training-roles-btn", function () {
        var roles = [];
        $(".leorickey-training-role-cb:checked").each(function () { roles.push($(this).val()); });
        var $status = $("#leorickey-training-roles-status");
        $.ajax({
            url: leorickey_admin.ajax_url,
            type: "POST",
            data: { action: "leorickey_save_training_roles", nonce: leorickey_admin.nonce, roles: roles },
            success: function (response) {
                $status.text(response.success ? "Saved!" : "Error saving.").css("color", response.success ? "#16a34a" : "#dc2626");
            }
        });
    });
});
