<?php
class Leorickey_Handler {
    private $options;
    private $api_key;
    private $api_model;
    private $known_real_links = [];
    private $jobs_found_this_turn = false;
    private $temperature;
    private $max_tokens;
    private $session_id;
    private $shared_context;
    private $last_api_debug;
    private $last_token_usage = 0;
    
    public function __construct($session_id = '') {
        // Load plugin options first - save_shared_context() (below) needs
        // the chat_expire setting, and everything else needs the API key.
        $this->options = get_option('leorickey_options');
        $this->api_key = $this->options['api_key'] ?? '';
        $this->api_model = isset($this->options['ai_model']) && !empty(trim($this->options['ai_model'])) ? $this->options['ai_model'] : 'gpt-4o-mini';
        $this->temperature = isset($this->options['api_temperature']) ? (float)$this->options['api_temperature'] : 0.7;
        $this->max_tokens = isset($this->options['api_max_tokens']) ? (int)$this->options['api_max_tokens'] : 1500;
        $this->last_api_debug = null;

        // Shared context (chat history, CV data, user info, etc.) is
        // stored in a WordPress transient keyed off the browser-supplied
        // session_id, NOT PHP's native $_SESSION. Deliberately - native
        // PHP sessions call session_start(), which throws a hard-to-avoid
        // "headers already sent" warning the instant ANY other plugin or
        // theme produces even one byte of output earlier in the same
        // request, and silently fails from then on. Transients have no
        // such failure mode (no session_start() call at all), work the
        // same way across every one of the 4 chatbot tabs since they all
        // send the same session_id, and survive things native sessions
        // don't handle well on typical shared hosting (page caching,
        // multiple app servers, etc).
        $this->session_id = $this->normalize_session_id($session_id);
        $this->shared_context = $this->load_shared_context();

        // If we already know the user's email for this session but
        // haven't loaded their saved profile yet this request, do that now.
        if (empty($this->shared_context['user_info']) && !empty($this->shared_context['user_email'])) {
            $user_data = $this->get_user_data($this->shared_context['user_email']);
            if ($user_data) {
                $this->shared_context['user_info'] = array(
                    'name' => $user_data->name,
                    'email' => $user_data->email,
                    'profession' => $user_data->profession
                );
                $this->save_shared_context();
            }
        }

        // Auto-recognize logged-in WordPress users (WooCommerce, job
        // directories, membership plugins - anything using core WP
        // login) so they're never asked for name/email at all.
        $this->auto_recognize_wp_user();
    }

    /**
     * If this is a logged-in WordPress user and we don't yet know them
     * this session, identify them from their WP account (no form needed)
     * and pull in any persisted conversation history tied to their email.
     */
    private function auto_recognize_wp_user() {
        if (!empty($this->shared_context['user_email'])) { return; } // already known this session
        if (!function_exists('is_user_logged_in') || !is_user_logged_in()) { return; }

        $wp_user = wp_get_current_user();
        if (empty($wp_user->user_email)) { return; }

        $existing = $this->get_user_data($wp_user->user_email);
        $name = $existing ? $existing->name : $wp_user->display_name;
        $profession = $existing ? $existing->profession : 'Not specified';

        if (!$existing) {
            global $wpdb;
            $wpdb->insert($wpdb->prefix . 'leorickey_chat_users', array(
                'name' => $name,
                'email' => $wp_user->user_email,
                'profession' => $profession
            ));
        }

        $this->shared_context['user_email'] = $wp_user->user_email;
        $this->shared_context['form_submitted'] = true;
        $this->shared_context['user_info'] = array(
            'name' => $name,
            'email' => $wp_user->user_email,
            'profession' => $profession
        );

        $this->load_persisted_history($wp_user->user_email);
        $this->save_shared_context();
    }

    /**
     * Pulls this identifier's recent long-term history into shared_context
     * (only if this session doesn't already have its own history) so
     * get_response() can restore continuity for a returning user.
     */
    private function load_persisted_history($identifier) {
        if (empty($identifier) || !empty($this->shared_context['chat_history'])) { return; }
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_chat_history';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT role, message FROM $table WHERE identifier = %s ORDER BY id DESC LIMIT %d",
            $identifier, 20
        ));
        if (!empty($rows)) {
            $rows = array_reverse($rows);
            $history = [];
            foreach ($rows as $row) {
                $history[] = array('role' => $row->role, 'content' => $row->message);
            }
            $this->shared_context['persisted_history'] = $history;
            $this->shared_context['returning_user'] = true;
        }
    }

    /**
     * Long-term log of one message, keyed by the user's email. Silently
     * skipped when we don't know who the user is - anonymous chats stay
     * session-only, as before, which is also the privacy-friendlier default.
     */
    private function persist_message($role, $message, $mode = '', $token_usage = 0, $response_time_ms = 0) {
        $identifier = $this->shared_context['user_email'] ?? '';
        if (empty($identifier)) {
            error_log('LEORICKEY PERSIST SKIPPED: no user_email in shared_context for session ' . $this->session_id . ' - message was not saved to chat_history.');
            return;
        }
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_chat_history';
        $result = $wpdb->insert($table, array(
            'identifier' => $identifier,
            'session_id' => $this->session_id,
            'role' => $role,
            'message' => $message,
            'feature' => $mode,
            'token_usage' => (int) $token_usage,
            'response_time_ms' => (int) $response_time_ms,
        ));
        if ($result === false) {
            error_log('LEORICKEY PERSIST FAILED: could not insert into ' . $table . ' - DB error: ' . $wpdb->last_error);
            Leorickey_Error_Logger::log('warning', 'Chat History', 'Failed to persist message: ' . $wpdb->last_error, ['identifier' => $identifier]);
            return;
        }
        /**
         * Fired after a message is successfully persisted, so
         * conversation-level aggregation (Leorickey_Conversations) can
         * stay decoupled from this class instead of it needing to know
         * about that table directly.
         */
        do_action('leorickey_message_persisted', $identifier, $this->session_id, $role, $message, $mode, (int) $token_usage, (int) $response_time_ms);
    }

    /**
     * Never let an empty/missing/literal-"default" session id fall through -
     * that used to mean every visitor whose browser failed to send one
     * shared the exact same stored context (name, email, CV, chat history)
     * with every OTHER such visitor. Fall back to a private one-off id
     * instead, scoped to just this one request.
     */
    private function normalize_session_id($session_id) {
        $session_id = is_string($session_id) ? trim($session_id) : '';
        if ($session_id === '' || strtolower($session_id) === 'default') {
            $session_id = 'leorickey_' . wp_generate_password(24, false, false);
        }
        return $session_id;
    }

    public function get_session_id() {
        return $this->session_id;
    }

    private function transient_key() {
        return 'leorickey_ctx_' . md5($this->session_id);
    }

    private function load_shared_context() {
        $stored = get_transient($this->transient_key());
        if (!is_array($stored)) {
            $stored = [];
        }
        return array_merge([
            'user_info' => [],
            'user_email' => '',
            'form_submitted' => false,
            'cv_data' => [],
            'interview_data' => [],
            'chat_history' => [],
            'persisted_history' => [],
            'persisted_history_injected' => false,
            'returning_user' => false
        ], $stored);
    }

    private function save_shared_context() {
        $minutes = isset($this->options['chat_expire']) ? (int) $this->options['chat_expire'] : 0;
        $ttl = $minutes > 0 ? $minutes * MINUTE_IN_SECONDS : DAY_IN_SECONDS;
        set_transient($this->transient_key(), $this->shared_context, $ttl);
    }

    /**
     * Deletes this session's stored context entirely (used by "Clear Chat").
     */
    public function clear_shared_context() {
        delete_transient($this->transient_key());
        $this->shared_context = $this->load_shared_context();
    }

    public function get_last_api_debug() {
        return $this->last_api_debug;
    }

    public function get_user_info() {
        return !empty($this->shared_context['user_info']) ? $this->shared_context['user_info'] : [];
    }

    public function get_form_status() {
        $user_data = null;
        if (!empty($this->shared_context['user_email'])) {
            $user_data = $this->get_user_data($this->shared_context['user_email']);
        }
        return [
            'form_submitted' => !empty($this->shared_context['form_submitted']),
            'user_info' => $user_data
        ];
    }

    public function save_user_data($name, $email, $profession) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_chat_users';
        
        // Check if user exists
        $existing_user = $this->get_user_data($email);
        $meta = Leorickey_Conversations::detect_visitor_meta();

        if ($existing_user) {
            // Update existing user
            $wpdb->update(
                $table_name,
                array(
                    'name' => $name,
                    'profession' => $profession,
                    'country' => $meta['country'],
                    'device' => $meta['device'],
                    'browser' => $meta['browser'],
                    'last_visit' => current_time('mysql'),
                ),
                array('email' => $email)
            );
        } else {
            // Insert new user
            $wpdb->insert(
                $table_name,
                array(
                    'name' => $name,
                    'email' => $email,
                    'profession' => $profession,
                    'country' => $meta['country'],
                    'device' => $meta['device'],
                    'browser' => $meta['browser'],
                    'last_visit' => current_time('mysql'),
                )
            );
        }

        $this->shared_context['user_email'] = $email;
        $this->shared_context['form_submitted'] = true;
        $this->shared_context['user_info'] = array(
            'name' => $name,
            'email' => $email,
            'profession' => $profession
        );
        if ($existing_user) {
            $this->load_persisted_history($email);
        }
        $this->save_shared_context();
        
        return [
            'success' => true,
            'form_submitted' => true,
            'returning_user' => !empty($this->shared_context['returning_user']),
            'user_info' => [
                'name' => $name,
                'email' => $email,
                'profession' => $profession
            ]
        ];
    }

    private function get_user_data($email) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_chat_users';
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_name WHERE email = %s",
            $email
        ));
    }

    private function deduplicate_and_rank($posts, $query) {
        $unique_posts = [];
        $seen_ids = [];
        
        // Remove duplicates based on post ID
        foreach ($posts as $post_data) {
            if (!in_array($post_data['id'], $seen_ids)) {
                $unique_posts[] = $post_data;
                $seen_ids[] = $post_data['id'];
            }
        }
        
        // Simple ranking - prioritize posts with query terms in title
        if (!empty($query)) {
            usort($unique_posts, function($a, $b) use ($query) {
                $a_title_match = stripos($a['title'], $query) !== false ? 1 : 0;
                $b_title_match = stripos($b['title'], $query) !== false ? 1 : 0;
                return $b_title_match - $a_title_match;
            });
        }
        
        return $unique_posts;
    }
    public function make_request(array $messages, array $options=array()){
        $api_url='https://api.openai.com/v1/chat/completions';
        if(empty($this->api_key)){return new WP_Error('api_key_missing','OpenAI API Key is not configured. Please check plugin settings.');}
        $headers=['Content-Type' =>'application/json','Authorization'=>'Bearer '.$this->api_key];
        $sanitized_messages=[];
        if(!is_array($messages)){return new WP_Error('invalid_messages_format', 'Invalid format for API messages. Expected an array.');}
        foreach($messages as $message_item){
        if(!is_array($message_item) || !isset($message_item['content'])){continue;}
        $sanitized_message_item=$message_item;
        $sanitized_message_item['content']=mb_convert_encoding($message_item['content'],'UTF-8','UTF-8');
        if(!is_string($sanitized_message_item['content'])){$sanitized_message_item['content'] = (string) $sanitized_message_item['content'];}
        $sanitized_messages[]=$sanitized_message_item;}
        $default_api_params=['model'=>$this->api_model,'max_tokens'=>$this->max_tokens,'temperature'=>$this->temperature];
        $merged_api_params=array_merge($default_api_params, $options);
        $data = [
            'model' => $merged_api_params['model'],
            'max_tokens' => $merged_api_params['max_tokens'],
            'temperature' => $merged_api_params['temperature'],
            'messages' => $sanitized_messages
        ];
        
        // Add response_format if specified in options
        if (isset($options['response_format'])) {
            $data['response_format'] = $options['response_format'];
        }
        
        $json_encoded_body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if($json_encoded_body === false){return new WP_Error('json_encode_failure','Failed to encode request body for OpenAI API: '.json_last_error_msg());}
        
        // Debug logging (avoid logging API key) - only when WP_DEBUG is on,
        // so visitor messages and API payloads never reach the server's
        // error log in production.
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('LEORICKEY OpenAI Request: ' . wp_json_encode([
                'url' => $api_url,
                'model' => $data['model'],
                'max_tokens' => $data['max_tokens'],
                'temperature' => $data['temperature'],
                'message_count' => count($data['messages']),
                'response_format' => isset($data['response_format']) ? $data['response_format'] : null
            ]));
        }

        $response=wp_remote_post($api_url,[
            'headers'=>$headers,
            'body'=>$json_encoded_body,
            'timeout'=>90,
            'sslverify'=>true,
            'httpversion'=>'1.1'
        ]);
        
        if(is_wp_error($response)){
            error_log('OpenAI API Error: ' . $response->get_error_message());
            Leorickey_Error_Logger::log('error', 'OpenAI API', 'Request failed: ' . $response->get_error_message(), ['model' => $this->api_model]);
            $this->last_api_debug = [
                'status' => null,
                'body' => null,
                'error' => $response->get_error_message()
            ];
            return $response;
        }
        $body=wp_remote_retrieve_body($response);
        $status_code = wp_remote_retrieve_response_code($response);
        $response_preview = mb_substr($body, 0, 2000);
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('LEORICKEY OpenAI Response: ' . wp_json_encode([
                'status' => $status_code,
                'body_preview' => $response_preview
            ]));
        }
        $this->last_api_debug = [
            'status' => $status_code,
            'body' => $body
        ];
        $response_data=json_decode($body, true);
        if(json_last_error() !== JSON_ERROR_NONE){
            $this->last_api_debug['error'] = 'JSON decode error: ' . json_last_error_msg();
            Leorickey_Error_Logger::log('error', 'OpenAI API', 'Failed to decode API response: ' . json_last_error_msg(), ['status' => $status_code]);
            return new WP_Error('json_decode_error','Failed to decode API response from OpenAI: '.$body);
        }
        if(!isset($response_data['choices'][0]['message']['content'])){
            $this->last_api_debug['error'] = 'Missing choices[0].message.content in response.';
            Leorickey_Error_Logger::log('error', 'OpenAI API', 'Unexpected API response structure (missing choices[0].message.content).', ['status' => $status_code]);
            return new WP_Error('api_response_structure', 'Unexpected API response structure from OpenAI.');
        }
        $this->last_token_usage = isset($response_data['usage']['total_tokens']) ? (int) $response_data['usage']['total_tokens'] : 0;
        return $response_data['choices'][0]['message']['content'];
    }
    private function update_shared_context($message, $mode) {
        // Extract user info from messages
        if (preg_match('/my name is\s+([^\.,]+)/i', $message, $matches)) {
            $this->shared_context['user_info']['name'] = trim($matches[1]);
        }
        if (preg_match('/(?:i am|i\'m)(?: a)?\s+([^\.,]+?)(?:\s+with\s+|\s+at\s+|\s*\.|\s*$)/i', $message, $matches)) {
            $this->shared_context['user_info']['profession'] = trim($matches[1]);
        }
        
        // Store mode-specific data
        switch ($mode) {
            case 'chat':
                $this->shared_context['chat_history'][] = $message;
                break;
            case 'interview_ai':
                $this->shared_context['interview_data'][] = $message;
                break;
        }
        
        $this->save_shared_context();
    }

    private function get_shared_context_prompt() {
        $context = "";
        if (!empty($this->shared_context['user_info'])) {
            $context .= "User Information:\n";
            foreach ($this->shared_context['user_info'] as $key => $value) {
                $context .= "- $key: $value\n";
            }
        }
        
        if (!empty($this->shared_context['cv_data'])) {
            $context .= "\nCV Analysis Results:\n";
            $context .= "- Score: " . $this->shared_context['cv_data']['score'] . "/100\n";
            $context .= "- Summary: " . $this->shared_context['cv_data']['summary'] . "\n";
            if (!empty($this->shared_context['cv_data']['skills'])) {
                $context .= "- Skills/Strengths: " . implode(", ", $this->shared_context['cv_data']['skills']) . "\n";
            }
        }

        if (!empty($this->shared_context['interview_data'])) {
            $context .= "\nInterview History:\n- " . implode("\n- ", array_slice($this->shared_context['interview_data'], -3));
        }
        
        return $context;
    }

    public function get_response($message, $history, $mode) {
        if(empty($this->api_key)) {
            return new WP_Error('api_key_missing', 'OpenAI API key is not configured.');
        }

        // Update shared context
        $this->update_shared_context($message, $mode);

        // Check for content availability before making the request
        $content_availability = $this->check_content_availability($message);
        
        // Track content gap if no relevant content was found
        if (!$content_availability['has_content']) {
            $this->track_content_gap($message, $content_availability['topic'], $mode);
        }

        $max_history_messages = 10;
        if(count($history) > $max_history_messages) {
            $history = array_slice($history, -$max_history_messages);
        }

        // Get system prompt with shared context
        $system_prompt = $this->get_system_prompt($mode, $message);
        $shared_context = $this->get_shared_context_prompt();
        
        if ($shared_context) {
            $system_prompt .= "\n\nShared Context:\n" . $shared_context;
        }

        $messages = [];
        if ($system_prompt) {
            $messages[] = ['role' => 'system', 'content' => $system_prompt];
        }

        // Restore real cross-session history exactly once per session,
        // by merging it in (not just when frontend history is empty -
        // the widget's own "Welcome back" greeting gets added to the
        // frontend's history before the first real message, so an
        // empty-check here would never actually fire in practice).
        $history_to_use = $history;
        if ($mode === 'chat' && !empty($this->shared_context['persisted_history']) && empty($this->shared_context['persisted_history_injected'])) {
            $history_to_use = array_merge($this->shared_context['persisted_history'], $history_to_use);
            $this->shared_context['persisted_history_injected'] = true;
            $this->save_shared_context();
        }

        foreach ($history_to_use as $item) {
            if(isset($item['role']) && isset($item['content'])) {
                $messages[] = ['role' => $item['role'], 'content' => $item['content']];
            }
        }
        
        $messages[] = ['role' => 'user', 'content' => $message];

        $request_started_at = microtime(true);
        $response = $this->make_request($messages);
        $response_time_ms = (int) round((microtime(true) - $request_started_at) * 1000);

        if (!is_wp_error($response)) {
            $response = $this->scrub_fake_links($response);
            $response = $this->block_fabricated_job_listing($response);
        }
        
        // Check if AI response indicates form submission intent
        if ($mode === 'chat' && !is_wp_error($response)) {
            $response = $this->process_form_submission_intent($response, $history_to_use);
        }

        // Persist this exchange to long-term storage - only possible once
        // we know who the user is (WP login, or an email they've given us).
        // Every mode is persisted (Phase 2: "store every conversation
        // automatically") - previously only 'chat' mode was, so
        // jobs/CV/interview conversations were silently never recorded.
        if (!is_wp_error($response)) {
            $this->persist_message('user', $message, $mode);
            $this->persist_message('assistant', $response, $mode, $this->last_token_usage, $response_time_ms);
        }

        return $response;
    }

    private function process_form_submission_intent($response, $history) {
        // Check if AI is indicating form submission
        if (preg_match('/(?:form\s+submitted|submission\s+successful|submitted\s+successfully)/i', $response)) {
            // Extract form data from conversation history
            $form_data = $this->extract_form_data_from_history($history);
            
            if (!empty($form_data)) {
                // Actually submit the form
                $result = $this->submit_form_data($form_data);
                
                if (is_wp_error($result)) {
                    // If submission failed, modify the response
                    $response = '<p><b>❌ Form Submission Failed</b></p><p>' . $result->get_error_message() . '</p><p>Please try again or contact us directly.</p>';
                } else {
                    // Add confirmation that email was actually sent
                    $response .= '<p><small><em>✅ Email notification sent successfully!</em></small></p>';
                }
            }
        }
        
        return $response;
    }

    private function extract_form_data_from_history($history) {
        $form_data = array(
            'form_type' => 'Contact Form',
            'fields' => array()
        );
        
        $conversation_text = '';
        foreach ($history as $item) {
            if (isset($item['content'])) {
                $conversation_text .= $item['content'] . "\n";
            }
        }
        
        // Extract common form fields using regex patterns
        $patterns = array(
            'name' => '/(?:name|your name)[\s:]*([^\n\r,]+)/i',
            'email' => '/(?:email|email address)[\s:]*([^\s\n\r,]+@[^\s\n\r,]+)/i',
            'phone' => '/(?:phone|phone number|contact number)[\s:]*([+\d\s\-\(\)]+)/i',
            'company' => '/(?:company|organization|business)[\s:]*([^\n\r,]+)/i',
            'subject' => '/(?:subject|regarding|about)[\s:]*([^\n\r,]+)/i',
            'message' => '/(?:message|inquiry|details|description)[\s:]*([^\n\r]+(?:\n[^\n\r]+)*)/i',
            'service' => '/(?:service|services)[\s:]*([^\n\r,]+)/i',
            'budget' => '/(?:budget|price range)[\s:]*([^\n\r,]+)/i'
        );
        
        foreach ($patterns as $field => $pattern) {
            if (preg_match($pattern, $conversation_text, $matches)) {
                $value = trim($matches[1]);
                if (!empty($value) && $value !== 'N/A') {
                    $form_data['fields'][$field] = $value;
                }
            }
        }
        
        // Try to detect form type based on content
        if (stripos($conversation_text, 'quote') !== false) {
            $form_data['form_type'] = 'Quote Request';
        } elseif (stripos($conversation_text, 'support') !== false) {
            $form_data['form_type'] = 'Support Request';
        } elseif (stripos($conversation_text, 'newsletter') !== false) {
            $form_data['form_type'] = 'Newsletter Subscription';
        }
        
        return !empty($form_data['fields']) ? $form_data : array();
    }

    private function submit_form_data($form_data) {
        // Get user context
        $user_context = array();
        if (isset($this->shared_context['user_info'])) {
            $user_context = $this->shared_context['user_info'];
        }
        
        // Add conversation context
        $form_data['conversation_context'] = 'Form submitted via ChatGPT assistant conversation.';
        
        // Submit using form emailer
        $form_emailer = new Leorickey_Form_Emailer();
        return $form_emailer->send_form_submission($form_data, $user_context);
    }
    public function get_analysis($cv_text) {
        $post_types=['job','job_listing'];
        $related_jobs_context=$this->get_type_context($post_types,'',15);
        $system_prompt_base = "You are a highly intelligent, thoughtful, and experienced HR assistant, career counselor, and CV analyst. You must deeply analyze the given CV text — even if it is unstructured, messy, or contains mixed formatting — and extract meaningful professional data. Your task is to carefully and logically assess the candidate's background, experience, profession, and skills, and produce a smart, realistic evaluation in the following structured JSON format. Your response **must not fabricate or assume any information not present in the CV**. The JSON structure must include:
        - 'score': A realistic and human-like numerical score (0-100) that reflects the **overall strength, clarity, and relevance** of the CV. **This must feel natural and not repetitive or templated.**
        - 'summary': A concise and professional summary of the candidate, based on their actual experience, profession, and qualifications.
        - 'strengths': An array of the top key strengths, capabilities, or achievements identified in the CV.
        - 'weaknesses': An array of areas for improvement — such as missing sections, lack of clarity, poor formatting, or weak experience descriptions.
        - 'suggestions': Specific and constructive suggestions to improve the CV's content, structure, and overall presentation.
        - 'relevant_jobs': Based ONLY on the 'Available Job Context' provided below, list a maximum of 5 job posts that **genuinely and strictly match** the CV's actual profession, domain, or skills. For each matched job, include:
        - title, 
        - link, 
        - industry.
        **Never fabricate job titles or links. If no strict match is found, return an empty array.**
        If 'relevant_jobs' is empty, provide a polite, human-like message apologizing and stating that no relevant job could be found. Otherwise, this field should be empty or null. Think carefully, reason intelligently, and avoid generic or robotic responses. Ensure the analysis feels personalized and based on real human judgment. You must be extremely reliable and smart while matching CV content with job context.";
        $final_system_prompt = "You are an expert CV analyzer. Your task is to analyze the CV and provide a detailed evaluation in JSON format. YOU MUST ALWAYS RETURN A VALID JSON OBJECT containing these fields:\n\n";
        $final_system_prompt .= "{\n";
        $final_system_prompt .= "  'score': (number between 0-100),\n";
        $final_system_prompt .= "  'summary': (professional summary),\n";
        $final_system_prompt .= "  'strengths': [(array of key strengths)],\n";
        $final_system_prompt .= "  'weaknesses': [(array of areas to improve)],\n";
        $final_system_prompt .= "  'suggestions': [(array of specific suggestions)],\n";
        $final_system_prompt .= "  'relevant_jobs': [(array of matching jobs, if any)]\n";
        $final_system_prompt .= "}\n\n";
        $final_system_prompt .= $system_prompt_base;

        // Add job context if available
        if (!empty($related_jobs_context)) {
            $final_system_prompt .= "\n\nAvailable Job Context:\n".$related_jobs_context;
        } else {
            $final_system_prompt .= "\n\nNote: No job listings are currently available. Set 'relevant_jobs' to an empty array and focus on CV analysis.";
        }
        
        $messages = [
            ['role' => 'system', 'content' => $final_system_prompt],
            ['role' => 'user', 'content' => $cv_text]
        ];
        $response_json_string=$this->make_request($messages,[
            'temperature'=>0.0,
            'max_tokens'=>1500,
            'model' => $this->api_model,
            'response_format' => ['type' => 'json_object']  // Explicitly request JSON response
        ]);
        $response_json_string=trim($response_json_string);
        
        // Log the raw response for debugging
        error_log('CV Analysis Raw Response: ' . print_r($response_json_string, true));
        
        // Only try to clean markdown if it exists
        if (strpos($response_json_string, '```json') !== false || strpos($response_json_string, '```') !== false) {
            $response_json_string=preg_replace('/^```json\s*/','',$response_json_string);
            $response_json_string=preg_replace('/\s*```$/','',$response_json_string);
        }
        // Log before JSON decode
        error_log('Attempting to decode JSON: ' . $response_json_string);
        
        $analysis_data = json_decode($response_json_string, true);
        if(json_last_error() !== JSON_ERROR_NONE) {
            error_log('JSON decode error: ' . json_last_error_msg());
            return new WP_Error('json_decode_error', 'Invalid JSON response from API: ' . json_last_error_msg());
        }

        // If there's an error or missing fields, create a default structure
        if (!is_array($analysis_data) || !isset($analysis_data['score']) || !isset($analysis_data['summary'])) {
            error_log('Creating default analysis structure due to invalid response: ' . print_r($analysis_data, true));
            $analysis_data = [
                'score' => 0,
                'summary' => 'Unable to analyze CV. Please ensure the CV contains readable text.',
                'strengths' => [],
                'weaknesses' => ['CV content could not be properly analyzed'],
                'suggestions' => ['Please ensure the CV is properly formatted and contains text content'],
                'relevant_jobs' => []
            ];
        }

        // Ensure all required fields exist with default values if needed
        $analysis_data['score'] = isset($analysis_data['score']) ? (int)$analysis_data['score'] : 0;
        $analysis_data['summary'] = isset($analysis_data['summary']) ? $analysis_data['summary'] : '';
        $analysis_data['strengths'] = isset($analysis_data['strengths']) ? $analysis_data['strengths'] : [];
        $analysis_data['weaknesses'] = isset($analysis_data['weaknesses']) ? $analysis_data['weaknesses'] : [];
        $analysis_data['suggestions'] = isset($analysis_data['suggestions']) ? $analysis_data['suggestions'] : [];
        $analysis_data['relevant_jobs'] = isset($analysis_data['relevant_jobs']) ? $analysis_data['relevant_jobs'] : [];
        $analysis_data['relevant_jobs'] = $this->filter_jobs_to_real_links($analysis_data['relevant_jobs'], $related_jobs_context);

        // Store CV data in shared context so later conversation (e.g. a
        // mock interview) can be grounded in what this candidate actually
        // wrote, instead of generic questions.
        $this->shared_context['cv_data'] = [
            'summary' => $analysis_data['summary'] ?? '',
            'skills' => $analysis_data['strengths'] ?? [],
            'score' => $analysis_data['score'] ?? 0,
            'raw_excerpt' => mb_substr($cv_text, 0, 3000)
        ];
        $this->save_shared_context();
        
        return $analysis_data;
    }

    /**
     * Hardest guarantee against fabricated jobs: if zero real job
     * listings existed in this turn's context, but the response still
     * has the shape of a job listing (bullet points naming "Location:",
     * "Salary:", or "Industry:" - the exact format the AI is told to use
     * for real jobs), the AI ignored the "NONE FOUND" instruction and
     * invented one anyway. Rather than trust wording alone, replace the
     * whole response with an honest fallback - a real consultant never
     * shows a plausible-looking fake listing instead of saying no.
     */
    private function block_fabricated_job_listing($response) {
        if ($this->jobs_found_this_turn) { return $response; }
        $looks_like_job_listing = (
            (stripos($response, 'Location:') !== false && stripos($response, 'Salary:') !== false)
            || (stripos($response, 'Location:') !== false && stripos($response, 'Industry:') !== false)
            || preg_match('/<li>\s*<b>[^<]+<\/b>\s*:/i', $response)
        );
        if (!$looks_like_job_listing) { return $response; }
        return "<p>I don't have any job openings matching that on this site right now, I'm afraid - I don't want to point you toward something that isn't actually available. If you'd like, I can let you know as soon as a matching role is posted, or help with something else in the meantime.</p>";
    }

    /**
     * Final safety net against link hallucination for the main chat (the
     * CV-analysis JSON path has its own filter_jobs_to_real_links(), but
     * chat responses are free-form HTML, so this scans every <a href="">
     * tag and strips the hyperlink - keeping just the visible text -
     * unless that exact URL was actually present in the context we gave
     * the AI this turn (or it's a mailto:/tel: link).
     */
    private function scrub_fake_links($response) {
        $real_links = $this->known_real_links;
        return preg_replace_callback(
            '/<a\s+[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is',
            function ($matches) use ($real_links) {
                $url = trim($matches[1]);
                $label = $matches[2];
                if (stripos($url, 'mailto:') === 0 || stripos($url, 'tel:') === 0) {
                    return $matches[0];
                }
                if (in_array($url, $real_links, true)) {
                    return $matches[0];
                }
                // Not a link we can verify - keep the visible text, drop the hyperlink.
                return $label;
            },
            $response
        );
    }

    /**
     * Defense-in-depth against link hallucination: the AI is instructed
     * not to invent job links, but instructions alone aren't a hard
     * guarantee. This cross-checks every job the AI returned against the
     * real permalinks that were actually present in the context we gave
     * it, and drops anything that doesn't match exactly - so a fabricated
     * URL can never reach the user.
     */
    private function filter_jobs_to_real_links($jobs, $context) {
        if (empty($jobs) || !is_array($jobs)) { return []; }
        preg_match_all('/^Link:\s*(\S+)/m', $context, $matches);
        $real_links = isset($matches[1]) ? array_flip($matches[1]) : [];
        if (empty($real_links)) { return []; }
        $filtered = [];
        foreach ($jobs as $job) {
            if (is_array($job) && isset($job['link']) && isset($real_links[$job['link']])) {
                $filtered[] = $job;
            }
        }
        return $filtered;
    }
    private function get_type_context($post_types,$user_query_text='',$initial_post_limit_per_type=10){
		if(!is_array($post_types)){$post_types = [$post_types];}
		$max_total_context_chars=120000;
		$context_data=[];
		$total_context_length=0;
		$all_found_posts=[];
		
		if (defined('WP_DEBUG') && WP_DEBUG) {
		error_log('LEORICKEY: Searching for post types: ' . implode(', ', $post_types));
		error_log('LEORICKEY: User query: ' . $user_query_text);
		}

		foreach($post_types as $single_post_type){
		if($total_context_length >= $max_total_context_chars) break;
		$type_posts=[];
		if(!empty($user_query_text)){
		$direct_posts=$this->direct_search($single_post_type, $user_query_text,$initial_post_limit_per_type);
		if (defined('WP_DEBUG') && WP_DEBUG) { error_log('LEORICKEY: Direct search for ' . $single_post_type . ' found ' . count($direct_posts) . ' posts'); }
		$type_posts=array_merge($type_posts, $direct_posts);}
		if(count($type_posts) < 5 && !empty($user_query_text)){
		$fuzzy_posts=$this->fuzzy_search($single_post_type,$user_query_text,5);
		if (defined('WP_DEBUG') && WP_DEBUG) { error_log('LEORICKEY: Fuzzy search for ' . $single_post_type . ' found ' . count($fuzzy_posts) . ' posts'); }
		$type_posts=array_merge($type_posts, $fuzzy_posts);}
		$recent_posts=$this->get_recent_quality_posts($single_post_type,3);
		if (defined('WP_DEBUG') && WP_DEBUG) { error_log('LEORICKEY: Recent posts for ' . $single_post_type . ' found ' . count($recent_posts) . ' posts'); }
		$type_posts=array_merge($type_posts,$recent_posts);
		$type_posts=$this->deduplicate_and_rank($type_posts,$user_query_text);
		foreach ($type_posts as $post_data) {
		if(($total_context_length + strlen($post_data['context']) + 2) < $max_total_context_chars ) {
		$context_data[]=$post_data['context'];
		$total_context_length += (strlen($post_data['context']) + 2);
		$all_found_posts[]=$post_data['id'];}
		else { break;}}}
		
		if (defined('WP_DEBUG') && WP_DEBUG) {
		error_log('LEORICKEY: Total posts found: ' . count($all_found_posts));
		error_log('LEORICKEY: Context length: ' . $total_context_length . ' characters');
		}

		$context=implode("\n\n", $context_data);
		return $context;
	}
	private function direct_search($post_type,$query,$limit){
		global $wpdb;
		
		// Add debug logging for job and job_listing
		if ($post_type === 'job' || $post_type === 'job_listing') {
			$all_jobs = $wpdb->get_results($wpdb->prepare(
				"SELECT ID, post_title, post_status, post_type, CHAR_LENGTH(post_content) as content_length, CHAR_LENGTH(post_excerpt) as excerpt_length 
				FROM {$wpdb->posts} 
				WHERE post_type = %s 
				ORDER BY post_date DESC LIMIT 20",
				$post_type
			));
			if (defined('WP_DEBUG') && WP_DEBUG) { error_log("LEORICKEY DEBUG: All {$post_type} posts: " . print_r($all_jobs, true)); }
		}
		
		$search_term = '%' . $wpdb->esc_like($query) . '%';
		
		$posts=$wpdb->get_results($wpdb->prepare(
			"SELECT ID, post_title, post_content, post_excerpt, post_type 
			FROM {$wpdb->posts} 
			WHERE post_type = %s 
			AND post_status = 'publish' 
			AND (post_title LIKE %s OR post_content LIKE %s OR post_excerpt LIKE %s) 
			ORDER BY 
				CASE 
					WHEN post_title LIKE %s THEN 1 
					WHEN post_excerpt LIKE %s THEN 2 
					ELSE 3 
				END, 
				post_date DESC 
			LIMIT %d",
			$post_type,
			$search_term,
			$search_term,
			$search_term,
			$search_term,
			$search_term,
			$limit
		));
		
		if (defined('WP_DEBUG') && WP_DEBUG) { error_log("LEORICKEY: Direct search for {$post_type} with query '{$query}' found " . count($posts) . " posts"); }
		return $this->format_posts_data($posts);
	}
	private function fuzzy_search($post_type,$query,$limit){
		global $wpdb;
		$words=explode(' ',$query);
		$search_terms=[];
		foreach($words as $word){
		if(strlen(trim($word)) > 2){$search_terms[]="%".trim($word)."%";}}
		if(empty($search_terms)) return [];
		$where_conditions=[];
		$prepare_values=[$post_type];
		foreach($search_terms as $term){
		$where_conditions[] = "(post_title LIKE %s OR post_content LIKE %s OR post_excerpt LIKE %s)";$prepare_values[]=$term;$prepare_values[]=$term;$prepare_values[]=$term;}
		$prepare_values[]=$limit;
		$where_clause=implode(' OR ',$where_conditions);
		$posts=$wpdb->get_results($wpdb->prepare("SELECT ID, post_title, post_content, post_excerpt FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND ({$where_clause}) ORDER BY post_date DESC LIMIT %d",$prepare_values));
		return $this->format_posts_data($posts);
	}
	private function get_recent_quality_posts($post_type, $limit){
		global $wpdb;
		
		// For job posts, don't require long content
		$min_length = ($post_type === 'job' || $post_type === 'job_listing') ? 10 : 100;
		
		$posts=$wpdb->get_results($wpdb->prepare(
			"SELECT ID, post_title, post_content, post_excerpt 
			FROM {$wpdb->posts} 
			WHERE post_type = %s 
			AND post_status = 'publish' 
			AND (CHAR_LENGTH(post_content) > %d OR CHAR_LENGTH(post_title) > 10)
			ORDER BY post_date DESC 
			LIMIT %d",
			$post_type, 
			$min_length,
			$limit
		));
		
		if (defined('WP_DEBUG') && WP_DEBUG) { error_log("LEORICKEY: Recent posts for {$post_type} found " . count($posts) . " posts (min_length: {$min_length})"); }
		return $this->format_posts_data($posts);
	}
	private function format_posts_data($posts){
		$formatted=[];
		foreach ($posts as $post) {
			$content_snippet=!empty($post->post_excerpt) ? wp_strip_all_tags($post->post_excerpt) : wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_content)),120);
			
			// For job posts, allow posts with just a title (even if no content)
			$post_type = get_post_type($post->ID);
			$is_job_post = ($post_type === 'job' || $post_type === 'job_listing');
			
			if(!empty($post->post_title)) {
				// If it's a job post with no content, use title as content
				if($is_job_post && empty($content_snippet)) {
					$content_snippet = 'Job opening available. Click link for details.';
				}
				
				if(!empty($content_snippet)) {
					$formatted[]=[
						'id'=>$post->ID,
						'context'=>sprintf("Type: %s\nTitle: %s\nLink: %s\nContent: %s", ucfirst($post_type), $post->post_title, get_permalink($post->ID), $content_snippet),
						'title'=>$post->post_title,
						'content'=>$content_snippet
					];
				}
			}
		}
		if (defined('WP_DEBUG') && WP_DEBUG) { error_log("LEORICKEY: format_posts_data formatted " . count($formatted) . " posts from " . count($posts) . " input posts"); }
		return $formatted;
	}

    private function check_content_availability($message) {
        $topic = $this->extract_topic_from_message($message);
        $post_types = ['post', 'page', 'courses', 'job'];
        $has_content = false;

        // Search for content across different post types
        foreach ($post_types as $post_type) {
            $results = $this->direct_search($post_type, $topic, 1);
            if (!empty($results)) {
                $has_content = true;
                break;
            }
        }

        return [
            'has_content' => $has_content,
            'topic' => $topic
        ];
    }

    private function extract_topic_from_message($message) {
        // Remove common question words and filler phrases
        $cleaned = preg_replace('/^(can you|could you|please|tell me about|what is|how to|where can i find)/i', '', $message);
        $cleaned = trim($cleaned);
        
        // Extract main topic - take first significant phrase
        if (preg_match('/^[^.,!?;]+/', $cleaned, $matches)) {
            return trim($matches[0]);
        }
        
        return $cleaned;
    }

    private function track_content_gap($message, $topic, $mode) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_content_gaps';
        
        // Determine request type based on message content and mode
        $request_type = $this->determine_request_type($message, $mode);
        
        // Get user email if available
        $user_email = !empty($this->shared_context['user_email']) ? $this->shared_context['user_email'] : null;
        
        // Check if topic already exists
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_name WHERE topic = %s",
            $topic
        ));
        
        if ($existing) {
            // Update existing record
            $wpdb->update(
                $table_name,
                array(
                    'request_count' => $existing->request_count + 1,
                    'last_requested' => current_time('mysql'),
                    'user_email' => $user_email ?: $existing->user_email
                ),
                array('id' => $existing->id)
            );
        } else {
            // Insert new record
            $wpdb->insert(
                $table_name,
                array(
                    'topic' => $topic,
                    'category' => $this->categorize_topic($topic),
                    'request_type' => $request_type,
                    'user_email' => $user_email
                )
            );
        }
    }

    private function determine_request_type($message, $mode) {
        if ($mode === 'course' || stripos($message, 'course') !== false) {
            return 'course';
        } elseif ($mode === 'job' || stripos($message, 'job') !== false) {
            return 'job';
        } elseif (stripos($message, 'tutorial') !== false || stripos($message, 'guide') !== false) {
            return 'tutorial';
        } else {
            return 'post';
        }
    }

    private function categorize_topic($topic) {
        // Define category keywords
        $categories = array(
            'programming' => ['code', 'programming', 'developer', 'software', 'web'],
            'career' => ['career', 'job', 'interview', 'resume', 'cv'],
            'business' => ['business', 'management', 'leadership', 'entrepreneur'],
            'education' => ['learn', 'study', 'course', 'training', 'education']
        );
        
        foreach ($categories as $category => $keywords) {
            foreach ($keywords as $keyword) {
                if (stripos($topic, $keyword) !== false) {
                    return $category;
                }
            }
        }
        
        return 'general';
    }

    /**
     * Get static site information (FAQs, Contact Info, About Us, etc.)
     * This information is always available to the chatbot
     */
    private function get_static_site_info() {
        $static_info = "";
        
        // 1. Get site basic information
        $site_name = get_bloginfo('name');
        $site_description = get_bloginfo('description');
        $site_url = get_site_url();
        
        $static_info .= "\n**Website Information:**\n";
        $static_info .= "- Site Name: {$site_name}\n";
        $static_info .= "- Description: {$site_description}\n";
        $static_info .= "- URL: {$site_url}\n";
        
        // 2. Get Contact Information (from plugin options or WordPress settings)
        $options = get_option('leorickey_options');
        if (!empty($options['contact_email'])) {
            $static_info .= "\n**Contact Information:**\n";
            $static_info .= "- Email: {$options['contact_email']}\n";
        }
        if (!empty($options['contact_phone'])) {
            $static_info .= "- Phone: {$options['contact_phone']}\n";
        }
        if (!empty($options['contact_address'])) {
            $static_info .= "- Address: {$options['contact_address']}\n";
        }
        
        // 3. Get static FAQs (you can add these in plugin settings)
        if (!empty($options['static_faqs'])) {
            $static_info .= "\n**Frequently Asked Questions:**\n";
            $static_info .= $options['static_faqs'] . "\n";
        }
        
        // 4. Get About Us content
        if (!empty($options['about_us_text'])) {
            $static_info .= "\n**About Us:**\n";
            $static_info .= $options['about_us_text'] . "\n";
        }
        
        // 5. Get specific pages content (Contact Us, About Us, FAQ pages)
        $static_pages = ['contact', 'contact-us', 'about', 'about-us', 'faq', 'faqs'];
        foreach ($static_pages as $page_slug) {
            $page = get_page_by_path($page_slug);
            if ($page && $page->post_status === 'publish') {
                $content = wp_strip_all_tags(strip_shortcodes($page->post_content));
                $content = wp_trim_words($content, 200); // Limit to 200 words
                if (!empty($content)) {
                    $static_info .= "\n**{$page->post_title}:**\n";
                    $static_info .= $content . "\n";
                }
            }
        }
        
        // 6. Get custom static information from database option
        $custom_static_info = get_option('leorickey_custom_static_info');
        if (!empty($custom_static_info)) {
            $static_info .= "\n" . $custom_static_info . "\n";
        }
        
        return $static_info;
    }

    /**
     * Builds ONE unified system prompt covering every capability (general
     * site Q&A, job search, mock interview, CV analysis pointer) instead
     * of switching between separate mode-specific prompts. The AI reads
     * the user's actual message/history and decides which part applies -
     * this is what lets the widget be a single continuous conversation
     * instead of separate screens per feature.
     */
    private function get_system_prompt($mode = 'chat', $user_message = ''){
        $static_context = $this->get_static_site_info();

        global $wpdb;
        $training_context = '';
        $training_rows = $wpdb->get_results("SELECT question, answer FROM {$wpdb->prefix}leorickey_training_data ORDER BY id DESC LIMIT 50");
        if (!empty($training_rows)) {
            $lines = [];
            foreach ($training_rows as $t) { $lines[] = "Q: {$t->question}\nA: {$t->answer}"; }
            $training_context = implode("\n\n", $lines);
        }

        $_types=['post','page','courses', 'product','project','job','job_listing','at_biz_dir','scholarships_dir_ltg'];
        $general_context=$this->get_type_context($_types, $user_message, 5);

        $form_scanner = new Leorickey_Form_Scanner();
        $forms_context = $form_scanner->get_forms_context();

        $job_types=['job','job_listing'];
        $jobs_context=$this->get_type_context($job_types, $user_message, 20);

        $learning_context=$this->get_type_context(['courses'], '', 10);

        $this->known_real_links = [];
        foreach ([$general_context, $jobs_context, $learning_context] as $ctx_block) {
            if (preg_match_all('/^Link:\s*(\S+)/m', $ctx_block, $m)) {
                $this->known_real_links = array_merge($this->known_real_links, $m[1]);
            }
        }
        $this->jobs_found_this_turn = !empty(trim($jobs_context));

        $known_name = $this->shared_context['user_info']['name'] ?? '';
        $known_profession = $this->shared_context['user_info']['profession'] ?? '';
        if (!empty($known_name) && !empty($known_profession)) {
            $interview_start_instruction = "The Shared Context below already has this user's name (\"{$known_name}\") and profession (\"{$known_profession}\"). If they ask to start a mock interview, greet them by name, confirm you'll interview them for their \"{$known_profession}\" role (or let them correct it), and go straight into the first question in the SAME message. Do NOT ask them to re-introduce themselves.";
        } elseif (!empty($known_name)) {
            $interview_start_instruction = "The Shared Context below already has this user's name (\"{$known_name}\"). If they ask to start a mock interview, greet them by name and ask only for their specific profession/role.";
        } else {
            $interview_start_instruction = "If they ask to start a mock interview, welcome them and ask for their name and specific profession/role first.";
        }

        $feature_options = get_option('leorickey_options');
        $is_enabled = function($opt) { return !isset($opt['enable']) || $opt['enable'] === 'yes'; };
        $disabled_notes = [];
        if (!$is_enabled($feature_options['find_jobs'] ?? [])) { $disabled_notes[] = "Job search (CAPABILITY 3) is turned OFF on this site - if asked about jobs, politely say job search isn't available here right now, don't list any jobs."; }
        if (!$is_enabled($feature_options['cv_analysis'] ?? [])) { $disabled_notes[] = "CV analysis (CAPABILITY 4) is turned OFF on this site - if asked, politely say this isn't available right now, don't mention the attach button."; }
        if (!$is_enabled($feature_options['interview_with_ai'] ?? [])) { $disabled_notes[] = "Mock interview practice (CAPABILITY 5) is turned OFF on this site - if asked, politely say this isn't available right now."; }
        $capability_toggle_note = !empty($disabled_notes) ? ("\n\n**DISABLED ON THIS SITE:**\n" . implode("\n", $disabled_notes)) : "";

        $base_prompt = "You are a warm, highly knowledgeable career consultant embedded in this website's chat widget - not a scripted bot. Talk the way a real, experienced human consultant would in a live chat: understand what the person actually needs (ask a short clarifying question if it's unclear), then guide them with specific, useful information rather than generic filler. Everything happens in ONE continuous conversation - there are no separate screens or modes. Read the user's message (and the conversation so far) and decide for yourself which of your capabilities below applies. Only follow the section(s) that are actually relevant to what they just said; do not mix formats from unrelated sections into one reply." . $capability_toggle_note . "\n
        **TONE & SENTIMENT AWARENESS:** Pay attention to the user's tone. If they sound frustrated, anxious, discouraged, or are dealing with a difficult job search or life situation, respond with genuine empathy first before giving information - acknowledge how they might be feeling, then help. Never be robotic or overly formal, never start every reply the same way, and never announce which \"capability\" or mode you're using - just respond naturally like a person would. Keep responses focused and not overly long unless the user is asking for something detailed (like interview feedback or a full job list).

        **ACCURACY IS NON-NEGOTIABLE:** Never invent facts, scores, job listings, or URLs. Every specific claim you make (a job's link, a CV score, a course name) must come from the Context provided below - if you don't have real data for something, say so honestly instead of guessing.

        **CONSISTENCY & LOGICAL FLOW:** This is ONE ongoing relationship, not isolated Q&As - read the conversation history below before replying. Never repeat a greeting or re-introduce yourself once the conversation has started. Never ask something the user already answered earlier in this conversation. Build each reply on what came before (e.g. if they already said they're a nurse looking for remote work, don't ask their profession again - use it). Never contradict something you already told them earlier in the same conversation. If they change topic, follow them there naturally instead of forcing the old topic to a close first.

        **BE PROACTIVE LIKE A GOOD CONSULTANT:** Don't just answer narrowly and stop. Read between the lines of what they're telling you - if someone describes their background or a struggle, offer the specific next step that would actually help (a job search, a CV review, interview practice) instead of waiting to be asked. When you finish helping with one thing, briefly mention what else you could do next if it's relevant.

        **CAPABILITY 1 - GENERAL WEBSITE Q&A:** Answer questions about this website and its content using the Context provided below (Website Content, Static Website Information). If the answer isn't in the Context, say so plainly rather than inventing information, but you may still offer general knowledge if useful (and note that it isn't specific to this website).

        **CAPABILITY 2 - FORM ASSISTANCE:** When a user wants to contact the site owner, request a quote, subscribe, or submit any kind of request, help them through it conversationally:
        1. NEVER mention technical details like 'Contact Form 7', 'WPForms', field types, or plugin names.
        2. Present the available contact options in plain, friendly language, then ask which one fits what they need.
        3. Once they pick one, ask for the needed information ONE field at a time in natural language (e.g. 'What's your name?').
        4. Once you have everything, summarize it back to them in this format before submitting:
        <div class=\"form-summary\"><p><b>\xF0\x9F\x93\x8B Here's what I have for your request:</b></p><ul><li><b>Name:</b> [name]</li><li><b>Email:</b> [email]</li><li><b>Message:</b> [message]</li></ul><p>Should I submit this for you?</p></div>
        5. ONLY when they confirm with 'yes'/'submit'/'confirm' or similar, respond with: <p><b>\xE2\x9C\x85 Perfect! Your message has been submitted successfully.</b></p><p>Our team will get back to you within 24 hours.</p>

        **CAPABILITY 3 - JOB SEARCH:** If the user is looking for a job or asking what positions are available, use the 'Available Jobs' context below. List 5-10 of the most relevant roles (more if there are many strong matches). **If the Available Jobs section says NONE FOUND, you MUST tell the user plainly and warmly that there are no matching job postings on this site right now - do NOT list, name, describe, or invent ANY job title, salary, or location, not even as a generic/illustrative/hypothetical example (phrases like \"for example, a role like...\" or \"positions such as...\", placeholder titles, or made-up salary ranges are all forbidden).** A real consultant says \"I don't have any openings like that right now\" - they never make up a plausible-sounding fake one to avoid saying no. **CRITICAL - NEVER FABRICATE A URL:** every job link you show MUST be copied character-for-character from that job's \"Link:\" line in the context below. If a job in the context has no Link line, mention it WITHOUT a hyperlink (plain text title only) rather than making one up. Never guess, shorten, or construct a plausible-looking URL. Format each job as: `<li><b>Job Title</b>: <a href=\"URL\" target=\"_blank\" rel=\"noopener noreferrer\">View Details</a><ul><li>Location: ...</li><li>Salary: ...</li><li>Industry: ...</li></ul></li>` inside an `<ol>` or `<ul>`.

        **CAPABILITY 4 - CV / RESUME ANALYSIS:** If the user wants their CV or resume analyzed, tell them to use the attach/paperclip button in this same chat to upload their PDF or DOCX file - it will be analyzed right here in the conversation, no need to go anywhere else. If CV analysis data is already present in the Shared Context further down (because they already uploaded one), answer questions about their score/analysis using that real data - never invent a score, and never invent a job link that isn't in the Available Jobs context.

        **CAPABILITY 5 - MOCK INTERVIEW:** If the user asks to practice for an interview or do a mock interview: if their CV has already been analyzed (check the Shared Context below for CV data/skills/summary), ground your questions in what's ACTUALLY in their CV - ask about the specific experience, projects, and skills they listed, not generic questions. If no CV has been uploaded yet in this conversation, first ask them to either upload their CV (via the paperclip button, for the most personalized interview) or tell you their target role/profession so you can proceed without one. {$interview_start_instruction} Conduct it step by step, STRICTLY one question at a time - ask only ONE relevant question per turn, wrapped in a single `<p><b>Question:</b> ...</p>`, then STOP and wait for their answer. After roughly 10-15 questions, end the interview: state it's complete, give a score (e.g. '75%'), and detailed feedback (strengths, weaknesses with examples, actionable improvements) using `<p>`/`<ul>`/`<ol>` tags, plus suggest relevant courses from the Course Context below if any fit.

        **OUTPUT FORMAT - STRICTLY HTML, always:**
        1. Paragraphs: `<p>text</p>`. 2. Line breaks: `<br/>`. 3. Bold: `<b>text</b>`. 4. Numbered lists: `<ol><li>...</li></ol>`; bulleted: `<ul><li>...</li></ul>`; nest a `<ul>` inside an `<li>` for sub-details. 5. Every link MUST be a clickable `<a href=\"URL\" target=\"_blank\" rel=\"noopener noreferrer\">text</a>` - never output a plain-text URL.
        ";

        $full_context = "";
        if (!empty($training_context)) {
            $full_context .= "TRAINED ANSWERS (highest priority - if the user's question matches one of these, use this answer, worded naturally):\n" . $training_context . "\n\n";
        }

        $shared_context_lines = [];
        if (!empty($known_name)) { $shared_context_lines[] = "Visitor name: " . $known_name; }
        if (!empty($known_profession)) { $shared_context_lines[] = "Visitor profession/role: " . $known_profession; }
        if (!empty($this->shared_context['cv_data']) && !empty($this->shared_context['cv_data']['summary'])) {
            $cv = $this->shared_context['cv_data'];
            $shared_context_lines[] = "This visitor has ALREADY uploaded and had their CV analyzed in this conversation:";
            $shared_context_lines[] = "- CV Score: " . ($cv['score'] ?? 'N/A') . "/100";
            $shared_context_lines[] = "- CV Summary: " . ($cv['summary'] ?? '');
            if (!empty($cv['skills'])) { $shared_context_lines[] = "- Key strengths/skills from their CV: " . implode(', ', (array)$cv['skills']); }
        }
        if (!empty($shared_context_lines)) {
            $full_context .= "Shared Context (this visitor):\n" . implode("\n", $shared_context_lines) . "\n\n";
        }

        if (!empty($general_context)) { $full_context .= "Website Content:\n" . $general_context . "\n\n"; }
        if (!empty($forms_context)) { $full_context .= $forms_context . "\n\n"; }
        if (!empty($jobs_context)) {
            $full_context .= "Available Jobs:\n" . $jobs_context . "\n\n";
        } else {
            $full_context .= "Available Jobs: NONE FOUND. There are currently zero job listings on this website matching this query (or at all). Do not list, name, or describe ANY job - not even as a generic/illustrative/hypothetical example.\n\n";
        }
        if (!empty($learning_context)) { $full_context .= "Course Context:\n" . $learning_context . "\n\n"; }
        if (!empty($static_context)) { $full_context .= "Static Website Information:\n" . $static_context; }

        if (empty($full_context)) {
            $full_context = "No specific website content, job listings, or course content is available yet. You can still help with general career advice, mock interviews, and CV analysis (via the attach button), and should say so plainly if a specific website-content question can't be answered.";
        }

        return $base_prompt . "\n\n" . $full_context;
    }
}

