jQuery(document).ready(function($) {
    
    // Load previously processed message IDs to prevent duplicates after page refresh
    try {
        // Wait for the unified session manager to be available
        const waitForSessionManager = function() {
            if (window.leorickeySessionManager) {
                initializeWithUnifiedSession();
            } else {
                setTimeout(waitForSessionManager, 100); // Check again in 100ms
            }
        };
        
        const initializeWithUnifiedSession = function() {
            // Get the current session ID from unified manager
            const currentSessionId = getCurrentSessionId();
            console.log('LeoRickey: Loading processed messages for unified session:', currentSessionId);
            
            // Load messages specific to this session
            const storageKey = 'leorickey_processed_messages_' + currentSessionId;
            const savedProcessedMessages = JSON.parse(localStorage.getItem(storageKey) || '{}');
            
            // Initialize cache for this session
            processedMessageCache[currentSessionId] = savedProcessedMessages;
            
            const messageCount = Object.keys(savedProcessedMessages).length;
            console.log('LeoRickey: Loaded', messageCount, 'processed messages for current session');
        };
        
        // Start waiting for session manager
        waitForSessionManager();
        
        // Clean up old storage format if exists
        if (localStorage.getItem('leorickey_processed_message_ids')) {
            localStorage.removeItem('leorickey_processed_message_ids');
        }
    } catch (e) {
        console.error('LeoRickey: Error loading processed message IDs:', e);
        // Clear potentially corrupted data
        const currentSessionId = getCurrentSessionId();
        const storageKey = 'leorickey_processed_messages_' + currentSessionId;
        localStorage.removeItem(storageKey);
    }
    
    // Wait for the chat to be initialized
    setTimeout(function() {
        enhanceChatControls();
        // Agent session state restoration removed
    }, 1000);
    
    function enhanceChatControls() {
        // Add minimize button to chat headers
        if ($('.leorickey-chat-header .close-btn').length > 0) {
            
            // Add minimize button for home chat (positioned absolutely like close button)
            if ($('.home-main-chat-box').length && !$('.home-main-chat-box .minimize-btn').length) {
                $('.home-main-chat-box').append('<button class="minimize-btn home-minimize" title="Minimize Chat">−</button>');
            }
            
            // Add minimize button before close button in specific chat
            if ($('.specific-chat-box-content').length && !$('.specific-chat-box-content .minimize-btn').length) {
                $('.specific-chat-box-content .close-btn').before('<button class="minimize-btn" title="Minimize Chat">−</button>');
            }
            
            // Mode switch button removed (agent mode no longer exists)
            
            // Add enhanced close button styling and functionality
            $('.close-btn').attr('title', 'Clear Chat & Close');
            
            console.log('LeoRickey: Chat controls enhanced');
        }
        
        // Add custom CSS for new buttons
        addCustomCSS();
        
        // Bind events
        bindChatEvents();
    }
    
    function addCustomCSS() {
        $('<style>')
            .prop('type', 'text/css')
            .html(`
                .minimize-btn {
                    background: none;
                    border: none;
                    color: #fff;
                    font-size: 20px;
                    font-weight: bold;
                    cursor: pointer;
                    padding: 5px 8px;
                    border-radius: 6px;
                    transition: all 0.3s ease;
                    line-height: 1;
                    position: relative;
                    overflow: hidden;
                }
                
                .minimize-btn::before {
                    content: '';
                    position: absolute;
                    top: 0;
                    left: 0;
                    right: 0;
                    bottom: 0;
                    background: linear-gradient(135deg, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 100%);
                    opacity: 0;
                    transition: opacity 0.3s ease;
                }
                
                /* Position minimize button for home chat */
                .home-main-chat-box .minimize-btn.home-minimize {
                    position: absolute;
                    right: 45px;
                    top: 13px;
                    padding: 5px 6px;
                    font-size: 18px;
                }
                
                /* Position minimize button for specific chat */
                .specific-chat-box-content .minimize-btn {
                    margin-right: 8px;
                    padding: 5px 6px;
                    font-size: 18px;
                }
                
                /* Ensure close button has consistent sizing */
                .leorickey-chat-header .close-btn {
                    padding: 5px 6px;
                    font-size: 18px;
                    border-radius: 6px;
                    transition: all 0.3s ease;
                    position: relative;
                    overflow: hidden;
                }
                
                .minimize-btn:hover {
                    background: rgba(255, 255, 255, 0.1);
                    transform: translateY(-1px);
                }
                
                .minimize-btn:hover::before {
                    opacity: 1;
                }
                
                .close-btn {
                    transition: all 0.3s ease;
                }
                
                .close-btn:hover {
                    background: rgba(220, 53, 69, 0.15);
                    transform: translateY(-1px);
                }
                
                /* Hide chat window when minimized, keep launcher visible */
                .leorickey-chat-window.minimized {
                    display: none !important;
                }
                
                /* Mode switch button CSS removed */
                
                /* Confirmation modal styles - fixed positioning over chat */
                .leorickey-confirm-overlay {
                    background-color: rgba(6, 48, 106, 0.85);
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    border-radius: 10px;
                    backdrop-filter: blur(5px);
                    animation: overlayFadeIn 0.3s ease-out;
                }
                
                @keyframes overlayFadeIn {
                    from {
                        opacity: 0;
                        backdrop-filter: blur(0px);
                    }
                    to {
                        opacity: 1;
                        backdrop-filter: blur(5px);
                    }
                }
                
                .leorickey-confirm-content {
                    background: linear-gradient(135deg, #ffffff 0%, #f6fbff 100%);
                    padding: 25px;
                    border-radius: 12px;
                    box-shadow: 
                        0 8px 32px rgba(14,45,95,0.25),
                        0 2px 8px rgba(14,45,95,0.08);
                    max-width: 280px;
                    width: 90%;
                    text-align: center;
                    position: relative;
                    transform: scale(0.9);
                    animation: modalFadeIn 0.3s ease-out forwards;
                    border: 1px solid rgba(17,84,184,0.1);
                }
                
                @keyframes modalFadeIn {
                    to {
                        transform: scale(1);
                    }
                }
                
                .leorickey-confirm-content h3 {
                    margin: 0 0 15px 0;
                    background: linear-gradient(135deg, #1154b8 0%, #3ea1ff 100%);
                    -webkit-background-clip: text;
                    -webkit-text-fill-color: transparent;
                    font-size: 18px;
                    font-weight: 600;
                }
                
                .leorickey-confirm-content p {
                    color: #4a5568;
                    margin: 12px 0;
                    line-height: 1.6;
                    font-size: 14px;
                }
                
                .leorickey-confirm-buttons {
                    margin-top: 25px;
                    display: flex;
                    gap: 12px;
                    justify-content: center;
                }
                
                .leorickey-confirm-buttons button {
                    padding: 10px 20px;
                    border: none;
                    border-radius: 6px;
                    cursor: pointer;
                    font-size: 14px;
                    font-weight: 500;
                    transition: all 0.3s ease;
                    min-width: 100px;
                    position: relative;
                    overflow: hidden;
                }
                
                .leorickey-btn-confirm {
                    background: linear-gradient(135deg, #dc3545 0%, #ff4d5d 100%);
                    color: white;
                    box-shadow: 0 2px 8px rgba(220,53,69,0.3);
                }
                
                .leorickey-btn-confirm:hover {
                    background: linear-gradient(135deg, #c82333 0%, #dc3545 100%);
                    transform: translateY(-1px);
                    box-shadow: 0 4px 12px rgba(220,53,69,0.4);
                }
                
                .leorickey-btn-cancel {
                    background: linear-gradient(135deg, #1154b8 0%, #3ea1ff 100%);
                    color: white;
                    box-shadow: 0 2px 8px rgba(14,45,95,0.15);
                }
                
                .leorickey-btn-cancel:hover {
                    background: linear-gradient(135deg, #06306a 0%, #1154b8 100%);
                    transform: translateY(-1px);
                    box-shadow: 0 4px 12px rgba(14,45,95,0.25);
                }
                
                /* Escalation styles removed */
                
                /* All escalation and typing styles removed */
            `)
            .appendTo('head');
    }
    
    // Mode switch button function removed (agent mode no longer exists)
    
    function bindChatEvents() {
        // Minimize button functionality
        $(document).on('click', '.minimize-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const chatWindow = $('.leorickey-chat-window');
            const launcher = $('.leorickey-launcher');
            
            // Simply hide the chat window, show launcher with profile image
            chatWindow.addClass('minimized');
            launcher.show();
            
            // Ensure launcher shows profile image, not cross
            launcher.find('.icon-open').show();
            launcher.find('.icon-close').hide();
        });
        
        // Setup launcher click to restore minimized chat
        $(document).on('click', '.leorickey-launcher', function() {
            const chatWindow = $('.leorickey-chat-window');
            
            if (chatWindow.hasClass('minimized')) {
                chatWindow.removeClass('minimized');
                $(this).find('.icon-open').hide();
                $(this).find('.icon-close').show();
                chatWindow.addClass('open');
            }
        });
        
        // Mode switch button functionality removed
        
        // Enhanced close button functionality
        $(document).on('click', '.close-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            showConfirmationModal();
        });
    }
    
    function showConfirmationModal() {
        // Find the chat window container
        const chatWindow = $('.leorickey-chat-window');
        
        // Remove any existing modal
        $('.leorickey-confirm-overlay').remove();
        
        // Get chat window position and dimensions
        const chatRect = chatWindow[0].getBoundingClientRect();
        
        const overlay = $(`
            <div class="leorickey-confirm-overlay" role="dialog" aria-modal="true" aria-labelledby="leorickey-confirm-title">
            <div class="leorickey-confirm-content">
                <h3 id="leorickey-confirm-title">
                <span class="leorickey-confirm-icon" aria-hidden="true" style="display:inline-flex;vertical-align:middle;margin-right:8px;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false" aria-hidden="true">
                    <path d="M3 6h18" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M8 6v-1.5A1.5 1.5 0 0 1 9.5 3h5A1.5 1.5 0 0 1 16 4.5V6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M10 11v6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M14 11v6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                Clear Chat History?
                </h3>
                <p>This will clear all chat history and memory, and close the chat window.</p>
                <p><strong>This action cannot be undone.</strong></p>
                <div class="leorickey-confirm-buttons">
                <button class="leorickey-btn-cancel">Cancel</button>
                <button class="leorickey-btn-confirm">Clear & Close</button>
                </div>
            </div>
            </div>
        `);
        
        // Position the overlay to match the chat window
        overlay.css({
            position: 'fixed',
            top: chatRect.top + 'px',
            left: chatRect.left + 'px',
            width: chatRect.width + 'px',
            height: chatRect.height + 'px',
            zIndex: 100000
        });
        
        // Append to body for proper z-index layering
        $('body').append(overlay);
        
        // Handle modal buttons
        overlay.find('.leorickey-btn-cancel').on('click', function() {
            overlay.remove();
        });
        
        overlay.find('.leorickey-btn-confirm').on('click', function() {
            overlay.remove();
            clearChatHistory();
            closeChatWindow();
        });
        
        // Close modal when clicking outside content
        overlay.on('click', function(e) {
            if (e.target === overlay[0]) {
                overlay.remove();
            }
        });
        
        // Close modal with Escape key
        $(document).on('keydown.leorickey-modal', function(e) {
            if (e.keyCode === 27) { // Escape key
                overlay.remove();
                $(document).off('keydown.leorickey-modal');
            }
        });
        
        // Handle window resize
        $(window).on('resize.leorickey-modal', function() {
            const newChatRect = chatWindow[0].getBoundingClientRect();
            overlay.css({
                top: newChatRect.top + 'px',
                left: newChatRect.left + 'px',
                width: newChatRect.width + 'px',
                height: newChatRect.height + 'px'
            });
        });
        
        // Clean up resize handler when modal is removed
        overlay.on('remove', function() {
            $(window).off('resize.leorickey-modal');
        });
    }
    
    function clearChatHistory() {
        try {
            // First, generate a completely new session ID
            const newSessionId = "session_" + new Date().getTime() + "_" + Math.random().toString(36).substr(2, 9);
            console.log('LeoRickey: Generating new session:', newSessionId);
            
            // Clear main chat history arrays from the main script
            if (window.leorickey_chatbot_params) {
                // Reset main script's message history
                if (typeof window.o !== 'undefined') window.o = [];
                if (typeof window.messages !== 'undefined') window.messages = [];
                if (typeof window.chatHistory !== 'undefined') window.chatHistory = [];
            }
            
            // Clear all storage first
            const chatStorageKey = 'leorickey_chat_histories';
            localStorage.removeItem(chatStorageKey);
            sessionStorage.removeItem(chatStorageKey);
            localStorage.removeItem('leorickey_chat_state');
            localStorage.removeItem('leorickey_current_mode');
            
            // Clear all leorickey related storage
            for (let i = localStorage.length - 1; i >= 0; i--) {
                const key = localStorage.key(i);
                if (key && (
                    key.startsWith('leorickey_') || 
                    key.startsWith('session_') || 
                    key.includes('chat_histories')
                )) {
                    localStorage.removeItem(key);
                }
            }
            
            // Set the new session ID in all necessary places
            localStorage.setItem('leorickey_unified_session_id', newSessionId);
            localStorage.setItem('leorickey_session_id', newSessionId);
            window.leorickey_session_id = newSessionId;
            window.currentSessionId = newSessionId;
            
            if (window.leorickey_chatbot_params) {
                window.leorickey_chatbot_params.session_id = newSessionId;
            }
            
            // Reset global variables and states
            window.leorickeyFormData = {
                currentForm: null,
                collectedData: {},
                currentField: 0,
                formFields: []
            };
            
            // Clear message cache
            for (let sessionId in processedMessageCache) {
                delete processedMessageCache[sessionId];
            }
            processedMessageCache[newSessionId] = {};
            
            // Make AJAX call to clear server-side session and create new one
            $.ajax({
                url: leorickey_ajax_obj.ajax_url,
                type: 'POST',
                data: {
                    action: 'leorickey_clear_session',
                    nonce: leorickey_ajax_obj.nonce,
                    new_session_id: newSessionId,
                    clear_memory: true
                },
                success: function(response) {
                    console.log('LeoRickey: Server session reset with new ID');
                    // Reset UI state and reinitialize chat
                    resetUIState(true);
                },
                error: function() {
                    console.error('LeoRickey: Failed to reset server session');
                    // Still reset UI
                    resetUIState(true);
                }
            });
            
            console.log('LeoRickey: Chat history cleared successfully with new session:', newSessionId);
            
        } catch (error) {
            console.error('LeoRickey: Error clearing chat history:', error);
        }
    }
    
    function resetUIState(reinitialize = false) {
        // Clear all chat modes and states
        window.currentChatMode = null;
        if (window.leorickey_chatbot_params) {
            window.leorickey_chatbot_params.current_mode = null;
        }
        
        // Reset chat window to initial state
        $('.leorickey-chat-window').removeClass('open minimized');
        $('.leorickey-chat-body').empty();
        
        if (reinitialize) {
            // Reinitialize the welcome screen using the main script's function if available
            if (typeof window.initializeChat === 'function') {
                window.initializeChat();
            } else {
                // Fallback initialization
                const welcomeHtml = `
                    <div class="leorickey-initial-options">
                        <div class="leorickey-main-options">
                            <div class="leorickey-contact-links">
                                ${generateContactLinks()}
                            </div>
                            <div class="leorickey-action-links">
                                ${getDefaultActionButtons()}
                            </div>
                        </div>
                    </div>
                `;
                $('.leorickey-chat-body').html(welcomeHtml);
            }
        }
        
        // Reset all UI elements
        $('.specific-chat-box-content').hide();
        $('.home-main-chat-box').show();
        $('.leorickey-chat-footer').empty();
        $('.leorickey-chat-window').css('height', '');
        
        // Reset launcher state
        $('.leorickey-launcher .icon-open').show();
        $('.leorickey-launcher .icon-close').hide();
        
        // Clear any ongoing processes
        if (window.typingTimer) clearTimeout(window.typingTimer);
        $('.typing-indicator').remove();
        
        // Clear any remaining chat state
        window.lastMessageTime = 0;
        window.isProcessing = false;
        
        // Force clear any remaining messages
        setTimeout(() => {
            $('.leorickey-message').remove();
            $('.leorickey-chat-body .message').remove();
        }, 100);
    }
    
    function generateContactLinks() {
        if (!window.leorickey_chatbot_params || !window.leorickey_chatbot_params.contact_info) {
            return '';
        }
        
        const info = window.leorickey_chatbot_params.contact_info;
        let links = '';
        
        if (info.phone) {
            links += `<a href="tel:${info.phone}" title="Phone"><i class="fa-solid fa-phone-volume"></i></a>`;
        }
        if (info.email) {
            links += `<a href="mailto:${info.email}" title="Email"><i class="fa-regular fa-envelope"></i></a>`;
        }
        if (info.whatsapp) {
            links += `<a href="${info.whatsapp}" target="_blank" title="WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>`;
        }
        if (info.social) {
            info.social.forEach(social => {
                if (social.url && social.name) {
                    links += `<a href="${social.url}" target="_blank" title="${social.name}"><i class="${social.icon_class}"></i></a>`;
                }
            });
        }
        
        return links;
    }
    
    // Helper function to get default action buttons HTML
    function getDefaultActionButtons() {
        const defaultButtons = [
            { mode: 'chat', text: 'Chat with AI' },
            { mode: 'jobs', text: 'Find Jobs' },
            { mode: 'cv', text: 'CV Analysis' },
            { mode: 'interview_ai', text: 'Interview with AI' }
        ];
        
        return defaultButtons.map(btn => 
            `<button class="action-btn" data-mode="${btn.mode}">${btn.text}</button>`
        ).join('');
    }
    
    function closeChatWindow() {
        // Remove minimized class if present
        $('.leorickey-chat-window').removeClass('minimized');
        
        // Close the chat window
        $('.leorickey-chat-window').removeClass('open');
        $('.leorickey-launcher .icon-open').show();
        $('.leorickey-launcher .icon-close').hide();
        
        // Reset to home view
        $('.home-main-chat-box').show();
        $('.specific-chat-box-content').hide();
    }
    
    // Public function to manually clear chat (for debugging)
    window.leorickeyClearChat = function() {
        clearChatHistory();
        console.log('LeoRickey: Chat manually cleared');
    };
    
    // Removed live agent escalation functionality
    
    // Duplicate message cleanup function removed (was agent-specific)
    
    // Live agent functionality has been removed
    
    function scrollToBottom() {
        const chatBody = $('.leorickey-chat-body');
        if (chatBody.length) {
            chatBody.scrollTop(chatBody[0].scrollHeight);
        }
    }
    
    // Override the main chat message sending to intercept messages when in agent mode
    function addUserMessage(message) {
        $('.leorickey-chat-body').append(`
            <div class="leorickey-message user-message">
                <div class="text">${message}</div>
            </div>
        `);
        scrollToBottom();
    }
    
    // Agent mode event handlers removed
    
    // Agent polling functions removed    // Store processed message IDs to prevent duplicates - using an object to track by session
    const processedMessageCache = {
        // Format: { sessionId: { messageId: true, ... } }
    };
    
    // Polling function removed
    
    /**
     * Get current chat history for escalation
     */
    function getChatHistory() {
        const history = [];
        $('.leorickey-message').each(function() {
            const messageElement = $(this);
            let type = 'user';
            let message = '';
            
            if (messageElement.hasClass('user-message') || messageElement.hasClass('user')) {
                type = 'user';
                message = messageElement.find('.message-text').text() || messageElement.text();
            } else if (messageElement.hasClass('bot-message') || messageElement.hasClass('bot')) {
                type = 'bot';
                message = messageElement.find('.message-text').text() || messageElement.text();
            }
            
            if (message.trim()) {
                history.push({
                    type: type,
                    message: message.trim()
                });
            }
        });
        
        return history;
    }
    
    // Generate a unique ID for a message based on its content and timestamp
    function generateMessageId(messageData) {
        const content = messageData.message || '';
        const agent = messageData.agent_name || '';
        const timestamp = messageData.timestamp || Date.now();
        
        // Create a simple hash of the message content
        let hash = 0;
        for (let i = 0; i < content.length; i++) {
            hash = ((hash << 5) - hash) + content.charCodeAt(i);
            hash |= 0; // Convert to 32bit integer
        }
        
        return `${hash}_${agent.replace(/\s+/g, '')}_${timestamp}`;
    }
    
    // Force session ID override function for debugging
    function forceSessionIdSync() {
        // Check all possible session ID storage locations
        const sources = {
            'window.currentSessionId': window.currentSessionId,
            'localStorage': localStorage.getItem('leorickey_session_id'),
            'window.n': (typeof n !== 'undefined') ? n : null,
            'window.leorickey_session_id': window.leorickey_session_id,
            'params': window.leorickey_chatbot_params ? window.leorickey_chatbot_params.session_id : null
        };
        
        console.log('LeoRickey: All session ID sources:', sources);
        
        // Try to find a non-default session ID - SUPPORT BOTH WITH AND WITHOUT UNDERSCORE
        let realSessionId = null;
        let sourceUsed = null;
        
        // First prioritize the localStorage value since it's most reliable across refreshes
        if (sources['localStorage'] && 
            sources['localStorage'] !== 'default' && 
            (sources['localStorage'].includes('session_') || sources['localStorage'].includes('session'))) {
            realSessionId = sources['localStorage'];
            sourceUsed = 'localStorage';
        } 
        // Then try other sources
        else {
            for (let source in sources) {
                const id = sources[source];
                if (id && 
                    id !== 'default' && 
                    (id.includes('session_') || id.includes('session'))) {
                    realSessionId = id;
                    sourceUsed = source;
                    break;
                }
            }
        }
        
        if (realSessionId) {
            // Update all session storage locations
            window.currentSessionId = realSessionId;
            localStorage.setItem('leorickey_session_id', realSessionId);
            if (window.leorickey_chatbot_params) {
                window.leorickey_chatbot_params.session_id = realSessionId;
            }
            window.leorickey_session_id = realSessionId;
            
            // Also set the main script variable if it exists
            if (typeof n !== 'undefined') {
                n = realSessionId;
            }
            
            console.log('LeoRickey: Synchronized all session IDs to:', realSessionId, 'from source:', sourceUsed);
            return realSessionId;
        }
        
        // If we couldn't find a real session ID, generate a new one
        const newSessionId = "session" + new Date().getTime() + Math.random().toString(36).substr(2, 9);
        console.log('LeoRickey: No valid session ID found, creating new one:', newSessionId);
        
        // Set in all locations
        window.currentSessionId = newSessionId;
        localStorage.setItem('leorickey_session_id', newSessionId);
        if (window.leorickey_chatbot_params) {
            window.leorickey_chatbot_params.session_id = newSessionId;
        }
        window.leorickey_session_id = newSessionId;
        if (typeof n !== 'undefined') {
            n = newSessionId;
        }
        
        return newSessionId;
    }
    
    // Agent message functions removed
    
    // Agent session functions removed
    
    function getCurrentSessionId() {
        // Use the unified session manager from main script if available
        if (window.leorickeySessionManager && window.leorickeySessionManager.getCurrentSessionId) {
            const sessionId = window.leorickeySessionManager.getCurrentSessionId();
            console.log('LeoRickey: Using unified session ID from main script:', sessionId);
            return sessionId;
        }
        
        // Fallback: Try to get session ID from unified storage
        let sessionId = localStorage.getItem('leorickey_unified_session_id') || 
                       localStorage.getItem('leorickey_session_id') || 
                       window.leorickey_session_id || 
                       window.currentSessionId;
        
        if (sessionId && sessionId !== 'default') {
            console.log('LeoRickey: Using existing session ID from storage:', sessionId);
            // Sync to all locations if we have a valid session ID
            if (window.leorickeySessionManager && window.leorickeySessionManager.syncSessionId) {
                window.leorickeySessionManager.syncSessionId(sessionId);
            }
            return sessionId;
        }
        
        // Generate new session ID with consistent format (matching main script)
        sessionId = "session_" + new Date().getTime() + "_" + Math.random().toString(36).substr(2, 9);
        console.log('LeoRickey: Generated new unified session ID:', sessionId);
        
        // Store in unified location
        localStorage.setItem('leorickey_unified_session_id', sessionId);
        localStorage.setItem('leorickey_session_id', sessionId);
        window.leorickey_session_id = sessionId;
        window.currentSessionId = sessionId;
        
        // Sync through session manager if available
        if (window.leorickeySessionManager && window.leorickeySessionManager.syncSessionId) {
            window.leorickeySessionManager.syncSessionId(sessionId);
        }
        
        console.log('LeoRickey: ✅ Final synchronized session ID:', sessionId);
        return sessionId;
    }
    
    function scrollToBottom() {
        const chatBody = $('.leorickey-chat-body');
        if (chatBody.length) {
            chatBody[0].scrollTop = chatBody[0].scrollHeight;
        }
    }
    
    /**
     * Forward user message to agent when in agent mode
     */
    // Agent message forwarding functions removed    // Hook into the main chat system's AJAX responses
    $(document).ajaxSuccess(function(event, xhr, settings) {
        // Check if settings.data exists and contains our action, handling both string and object cases
        if (settings.data && (
            (typeof settings.data === 'string' && settings.data.includes('action=leorickey_handle_chat')) ||
            (typeof settings.data === 'object' && settings.data.action === 'leorickey_handle_chat')
        )) {
            try {
                const response = JSON.parse(xhr.responseText);
                if (response.data && response.data.debug) {
                    console.log('LeoRickey: OpenAI debug:', response.data.debug);
                }
                if (response.success && response.data) {
                    // Store session ID from chat response
                    if (response.data.session_id) {
                        console.log('LeoRickey: Storing session ID from chat response:', response.data.session_id);
                        window.currentSessionId = response.data.session_id;
                        localStorage.setItem('leorickey_session_id', response.data.session_id);
                        
                        // Update the main chat system's session ID if it exists
                        if (window.leorickey_chatbot_params) {
                            window.leorickey_chatbot_params.session_id = response.data.session_id;
                        }
                    }
                    
                    // Escalation handling removed
                }
            } catch (e) {
                console.error('LeoRickey: Error parsing AJAX response:', e);
            }
        }
    });
    
    // Escalation functions removed - placeholder object
    window.leorickeyEscalation = {
        // All live agent functions removed
        debugSessionIds: function() {
            console.log('=== LeoRickey Unified Session Debug ===');
            console.log('Unified Session Manager:', window.leorickeySessionManager ? 'Available' : 'Not Available');
            if (window.leorickeySessionManager) {
                console.log('Unified Current Session:', window.leorickeySessionManager.getCurrentSessionId());
            }
            console.log('localStorage unified_session_id:', localStorage.getItem('leorickey_unified_session_id'));
            console.log('localStorage leorickey_session_id:', localStorage.getItem('leorickey_session_id'));
            console.log('window.currentSessionId:', window.currentSessionId);
            console.log('window.leorickey_session_id:', window.leorickey_session_id);
            console.log('window.n (main script):', typeof n !== 'undefined' ? n : 'undefined');
            console.log('chatbot_params session:', window.leorickey_chatbot_params ? window.leorickey_chatbot_params.session_id : 'undefined');
            console.log('Enhancement getCurrentSessionId():', getCurrentSessionId());
            console.log('===================================');
        },
        forceSessionId: function(sessionId) {
            console.log('LeoRickey: FORCE setting unified session ID to:', sessionId);
            
            // Use unified session manager if available
            if (window.leorickeySessionManager) {
                window.leorickeySessionManager.syncSessionId(sessionId);
            } else {
                // Fallback manual sync
                window.currentSessionId = sessionId;
                localStorage.setItem('leorickey_unified_session_id', sessionId);
                localStorage.setItem('leorickey_session_id', sessionId);
                window.leorickey_session_id = sessionId;
                if (typeof n !== 'undefined') {
                    n = sessionId;
                }
                if (window.leorickey_chatbot_params) {
                    window.leorickey_chatbot_params.session_id = sessionId;
                }
            }
            
            // Initialize message cache for new session
            if (!processedMessageCache[sessionId]) {
                const storageKey = 'leorickey_processed_messages_' + sessionId;
                processedMessageCache[sessionId] = JSON.parse(localStorage.getItem(storageKey) || '{}');
            }
            
            console.log('LeoRickey: ✅ Unified session ID force-set completed');
            
            // Start polling immediately
            if (!window.agentPollingInterval) {
                startAgentPolling();
            }
        },
        fixSessionId: function() {
            console.log('LeoRickey: 🔧 FIXING session ID synchronization...');
            
            // Force a complete session sync
            const sessionId = getCurrentSessionId();
            console.log('LeoRickey: ✅ Session fixed and synchronized to:', sessionId);
            
            // Force immediate poll
            pollForAgentResponse();
            
            return sessionId;
        },
        checkMainScript: function() {
            console.log('LeoRickey: 🔍 Checking main chat script variables...');
            console.log('typeof n:', typeof n);
            console.log('n value:', typeof n !== 'undefined' ? n : 'UNDEFINED');
            console.log('window.leorickey_chatbot_params:', window.leorickey_chatbot_params);
            
            // Try to find the main script's session variable
            if (typeof n !== 'undefined') {
                console.log('LeoRickey: Found main script session variable n:', n);
                if (n !== window.currentSessionId) {
                    console.log('LeoRickey: 🚨 SESSION MISMATCH! Main script has:', n, 'Enhancement has:', window.currentSessionId);
                    this.forceSessionId(n);
                }
            }
        },
        debugActiveSessionFormat: function() {
            const sessionId = getCurrentSessionId();
            console.log('LeoRickey: 🔍 ACTIVE SESSION FORMAT DEBUG 🔍');
            console.log('Current session ID:', sessionId);
            
            // Check for session ID format
            const hasUnderscore = sessionId.includes('session_');
            const noUnderscore = sessionId.includes('session') && !sessionId.includes('session_');
            
            console.log('Session format:', hasUnderscore ? 'WITH underscore' : (noUnderscore ? 'WITHOUT underscore' : 'UNKNOWN'));
            
            // Troubleshooting info
            console.log('To fix polling issues, you can try both formats:');
            if (hasUnderscore) {
                const noUnderscoreVersion = sessionId.replace('session_', 'session');
                console.log('WITHOUT underscore:', noUnderscoreVersion);
                console.log('Try: leorickeyEscalation.forceSessionId("' + noUnderscoreVersion + '");');
            } else if (noUnderscore) {
                const withUnderscoreVersion = sessionId.replace('session', 'session_');
                console.log('WITH underscore:', withUnderscoreVersion);
                console.log('Try: leorickeyEscalation.forceSessionId("' + withUnderscoreVersion + '");');
            }
            
            // Attempt immediate polling with both formats
            console.log('Attempting immediate polling with current format...');
            pollForAgentResponse();
            
            return sessionId;
        },
        clearMessageCache: function(allSessions = false) {
            const currentSessionId = getCurrentSessionId();
            console.log('LeoRickey: 🧹 Clearing processed message cache...');
            
            if (allSessions) {
                // Clear all sessions
                console.log('LeoRickey: Clearing message cache for ALL sessions');
                
                // Clear memory cache for all sessions
                Object.keys(processedMessageCache).forEach(sessionId => {
                    delete processedMessageCache[sessionId];
                });
                
                // Clear localStorage cache for all sessions
                for (let i = localStorage.length - 1; i >= 0; i--) {
                    const key = localStorage.key(i);
                    if (key && key.startsWith('leorickey_processed_messages_')) {
                        localStorage.removeItem(key);
                    }
                }
                
                console.log('LeoRickey: ✅ ALL session message caches cleared');
            } else {
                // Clear only current session
                console.log('LeoRickey: Clearing message cache for current session:', currentSessionId);
                
                // Clear memory cache for this session
                if (processedMessageCache[currentSessionId]) {
                    processedMessageCache[currentSessionId] = {};
                }
                
                // Clear localStorage cache for this session
                const storageKey = 'leorickey_processed_messages_' + currentSessionId;
                localStorage.removeItem(storageKey);
                
                console.log('LeoRickey: ✅ Message cache cleared for session:', currentSessionId);
            }
            
            // Force an immediate poll to show new messages
            setTimeout(() => {
                pollForAgentResponse();
            }, 500);
            
            return true;
        },
        resetChat: function() {
            console.log('LeoRickey: 🔄 Performing complete chat reset...');
            
            // Clear processed message cache for ALL sessions
            this.clearMessageCache(true);
            
            // Reset agent typing indicator
            hideAgentTyping();
            
            // Stop any existing polling
            if (window.agentPollingInterval) {
                clearInterval(window.agentPollingInterval);
                window.agentPollingInterval = null;
            }
            
            // Stop duplicate checking interval
            if (window.dupeCheckInterval) {
                clearInterval(window.dupeCheckInterval);
                window.dupeCheckInterval = null;
            }
            
            // Reset global tracking variables
            window.recentMessageHashes = {};
            window.pollInProgress = false;
            window.emptyResponseCount = 0;
            
            // Cleanup call removed (was agent-specific)
            const removedCount = 0;
            
            // Force browser to reflow DOM if many duplicates were removed
            if (removedCount > 5) {
                console.log('LeoRickey: 🔄 Forcing DOM reflow after removing many duplicates...');
                setTimeout(() => {
                    $('.leorickey-chat-body').hide().show(0);
                }, 100);
            }
            
            // Agent polling removed
            
            console.log('LeoRickey: ✅ Chat reset complete.');
            return true;
        },
        
        purgeServerResponses: function() {
            console.log('LeoRickey: 🗑️ Purging server-side agent responses...');
            
            // Get current session ID
            const sessionId = getCurrentSessionId();
            
            // Make a direct AJAX call to delete all responses
            $.ajax({
                url: leorickey_ajax_obj.ajax_url,
                type: 'POST',
                data: {
                    action: 'leorickey_purge_agent_responses',
                    nonce: leorickey_ajax_obj.nonce,
                    session_id: sessionId,
                    purge_all: true
                },
                success: function(response) {
                    console.log('LeoRickey: Server response purge result:', response);
                },
                error: function(xhr, status, error) {
                    console.error('LeoRickey: Error purging server responses:', error);
                }
            });
            
            // Clear frontend caches
            this.clearMessageCache(true);
            
            return true;
        },
        
        returnToAIMode: function() {
            console.log('LeoRickey: Live agent mode has been removed');
            return false;
        }
    };
    
    // Auto-start polling removed (was agent-specific)
    
    // Unified session monitoring - check for changes every 10 seconds
    // This ensures all components stay in sync with the unified session manager
    setInterval(function() {
        // Only monitor if unified session manager is available
        if (window.leorickeySessionManager) {
            const currentUnifiedSessionId = window.leorickeySessionManager.getCurrentSessionId();
            const localSessionId = localStorage.getItem('leorickey_unified_session_id');
            
            // Check if local storage is out of sync with the unified manager
            if (currentUnifiedSessionId !== localSessionId) {
                console.log('LeoRickey: 🔄 Session sync required - updating to:', currentUnifiedSessionId);
                
                // Sync through the unified manager
                window.leorickeySessionManager.syncSessionId(currentUnifiedSessionId);
                
                // Initialize processed message cache for new session if needed
                if (!processedMessageCache[currentUnifiedSessionId]) {
                    const storageKey = 'leorickey_processed_messages_' + currentUnifiedSessionId;
                    processedMessageCache[currentUnifiedSessionId] = JSON.parse(localStorage.getItem(storageKey) || '{}');
                    console.log('LeoRickey: Initialized message cache for session:', currentUnifiedSessionId);
                }
            }
        }
    }, 10000); // Reduced frequency to 10 seconds
    
    console.log('LeoRickey: Chat enhancement script loaded');
    
    /**
     * Save agent session state to localStorage
     */
    // Agent session state functions removed
});
