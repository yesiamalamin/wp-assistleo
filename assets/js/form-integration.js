// LeoRickey Form Integration Enhancement
jQuery(document).ready(function($) {
    
    // Global form handling variables
    window.leorickeyFormData = {
        currentForm: null,
        collectedData: {},
        currentField: 0,
        formFields: []
    };

    // Form submission handler
    function submitFormData(formType, formData, conversationContext) {
        $.ajax({
            url: leorickey_ajax_obj.ajax_url,
            type: 'POST',
            data: {
                action: 'leorickey_submit_form',
                nonce: leorickey_ajax_obj.nonce,
                form_data: {
                    form_type: formType,
                    fields: formData,
                    conversation_context: conversationContext
                },
                conversation_context: conversationContext
            },
            success: function(response) {
                if (response.success) {
                    // Add success message to chat
                    addMessageToChat('bot', '<p><b>✅ Form Submitted Successfully!</b></p><p>' + response.data.message + '</p>');
                } else {
                    addMessageToChat('bot', '<p><b>❌ Form Submission Failed</b></p><p>' + response.data.message + '</p>');
                }
            },
            error: function() {
                addMessageToChat('bot', '<p><b>❌ Connection Error</b></p><p>Sorry, there was a connection error. Please try again.</p>');
            }
        });
    }

    // Enhanced message handler to detect form submission confirmation
    function enhanceMessageHandling() {
        // Override or enhance the existing message sending function
        const originalSendMessage = window.sendMessage || function() {};
        
        window.sendMessage = function(message, mode) {
            // Check if this is a form confirmation
            if (message.toLowerCase().includes('yes') || message.toLowerCase().includes('confirm') || message.toLowerCase().includes('submit')) {
                if (window.leorickeyFormData.currentForm && Object.keys(window.leorickeyFormData.collectedData).length > 0) {
                    // This might be a form confirmation
                    // Let the AI handle it, but also prepare for potential form submission
                    console.log('Potential form confirmation detected');
                }
            }
            
            // Call original function
            originalSendMessage(message, mode);
        };
    }

    // Helper function to add messages to chat (this should match your existing chat function)
    function addMessageToChat(sender, message) {
        // This should integrate with your existing chat message function
        // For now, we'll try to use the existing function name pattern
        if (typeof window.f === 'function') {
            window.f(sender, message);
        } else if (typeof window.addMessage === 'function') {
            window.addMessage(sender, message);
        } else {
            console.log('Chat message function not found:', sender, message);
        }
    }

    // Enhanced AI response handler to detect form-related responses
    function enhanceAIResponseHandling() {
        // This should be called when AI response is received
        $(document).on('leorickey_ai_response', function(event, response) {
            // Check if AI is asking for form submission confirmation
            if (response.includes('Should I submit') || response.includes('confirm') && response.includes('form')) {
                // AI is asking for confirmation
                window.leorickeyFormData.awaitingConfirmation = true;
            }
            
            // Check if AI is mentioning form submission success
            if (response.includes('form submitted') || response.includes('submission successful')) {
                // Reset form data
                window.leorickeyFormData = {
                    currentForm: null,
                    collectedData: {},
                    currentField: 0,
                    formFields: []
                };
            }
        });
    }

    // Parse form data from AI conversation
    function parseFormDataFromConversation(conversation) {
        const formData = {};
        const lines = conversation.split('\n');
        
        for (let line of lines) {
            // Look for patterns like "Name: John Doe" or "- Name: John Doe"
            const match = line.match(/^[\s\-]*([^:]+):\s*(.+)$/);
            if (match) {
                const fieldName = match[1].trim().toLowerCase().replace(/\s+/g, '_');
                const fieldValue = match[2].trim();
                if (fieldValue && fieldValue !== 'N/A') {
                    formData[fieldName] = fieldValue;
                }
            }
        }
        
        return formData;
    }

    // Special command handler for form submission
    window.leorickeySubmitForm = function(formType, conversationContext) {
        // Parse form data from the conversation
        const formData = parseFormDataFromConversation(conversationContext);
        
        if (Object.keys(formData).length === 0) {
            addMessageToChat('bot', '<p>❌ No form data found to submit. Please provide the required information first.</p>');
            return;
        }
        
        // Submit the form
        submitFormData(formType, formData, conversationContext);
    };

    // Enhanced chat input handler
    function enhanceChatInput() {
        $(document).on('keypress', '#leorickey-user-input', function(e) {
            if (e.which === 13) { // Enter key
                const message = $(this).val().trim();
                if (message) {
                    // Check for special form commands
                    if (message.toLowerCase().startsWith('/submit-form')) {
                        const parts = message.split(' ');
                        const formType = parts[1] || 'Contact Form';
                        const conversationHistory = getConversationHistory();
                        window.leorickeySubmitForm(formType, conversationHistory);
                        $(this).val('');
                        return false;
                    }
                }
            }
        });
    }

    // Get conversation history
    function getConversationHistory() {
        let history = '';
        $('.leorickey-chat-body .message').each(function() {
            const sender = $(this).hasClass('user-message') ? 'User' : 'Assistant';
            const content = $(this).find('.message-content').text() || $(this).text();
            history += sender + ': ' + content + '\n';
        });
        return history;
    }

    // Initialize enhancements
    enhanceMessageHandling();
    enhanceAIResponseHandling();
    enhanceChatInput();

    // Add custom CSS for form-related messages
    $('<style>')
        .prop('type', 'text/css')
        .html(`
            .form-confirmation {
                background-color: #e8f5e8;
                border-left: 4px solid #4caf50;
                padding: 10px;
                margin: 10px 0;
            }
            .form-error {
                background-color: #ffeaea;
                border-left: 4px solid #f44336;
                padding: 10px;
                margin: 10px 0;
            }
            .form-summary {
                background-color: #f8f9fa;
                border: 2px solid #0073aa;
                border-radius: 8px;
                padding: 15px;
                margin: 15px 0;
                box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            }
            .form-summary h4 {
                margin-top: 0;
                color: #0073aa;
                font-size: 16px;
            }
            .form-summary ul {
                margin: 10px 0;
                padding-left: 20px;
            }
            .form-summary li {
                margin: 8px 0;
                line-height: 1.4;
            }
            .form-summary p:last-child {
                margin-bottom: 0;
                font-weight: bold;
                color: #0073aa;
            }
            .contact-options {
                background-color: #f0f8ff;
                border-radius: 8px;
                padding: 15px;
                margin: 10px 0;
            }
            .contact-options ol {
                margin: 10px 0;
            }
            .contact-options li {
                margin: 8px 0;
                line-height: 1.5;
            }
        `)
        .appendTo('head');

    console.log('LeoRickey Form Integration Enhanced');
});
