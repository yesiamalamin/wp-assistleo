<?php   
class Leorickey_Ajax_Handler {
    private $app_handler;
    public function __construct() {
        // NOTE: Leorickey_Handler is intentionally NOT instantiated here.
        // It loads/saves shared context (chat history, CV data, user
        // info) from a WordPress transient, keyed off the session_id the
        // frontend sends - and this class is built on every front-end
        // page load (not just AJAX requests), so doing that work in the
        // constructor would waste a DB/cache read on every single page
        // view for no reason. It's created lazily, only when an actual
        // AJAX action needs it. See get_app_handler().
        add_action('wp_ajax_leorickey_save_user_data', array($this, 'handle_user_data'));
        add_action('wp_ajax_nopriv_leorickey_save_user_data', array($this, 'handle_user_data'));
        add_action('wp_ajax_leorickey_get_form_status', array($this, 'handle_form_status'));
        add_action('wp_ajax_nopriv_leorickey_get_form_status', array($this, 'handle_form_status'));
        add_action('wp_ajax_leorickey_submit_form', array($this, 'handle_form_submission'));
        add_action('wp_ajax_nopriv_leorickey_submit_form', array($this, 'handle_form_submission'));
        add_action('wp_ajax_leorickey_clear_session', array($this, 'handle_clear_session'));
        add_action('wp_ajax_nopriv_leorickey_clear_session', array($this, 'handle_clear_session'));
        add_action('wp_ajax_leorickey_voice_to_text', array($this, 'handle_voice_to_text'));
        add_action('wp_ajax_nopriv_leorickey_voice_to_text', array($this, 'handle_voice_to_text'));
        add_action('wp_ajax_leorickey_text_to_speech', array($this, 'handle_text_to_speech'));
        add_action('wp_ajax_nopriv_leorickey_text_to_speech', array($this, 'handle_text_to_speech'));
        add_action('wp_ajax_leorickey_feedback', array($this, 'handle_feedback'));
        add_action('wp_ajax_nopriv_leorickey_feedback', array($this, 'handle_feedback'));
        add_action('wp_ajax_leorickey_request_human', array($this, 'handle_human_handoff'));
        add_action('wp_ajax_nopriv_leorickey_request_human', array($this, 'handle_human_handoff'));
    }

    /**
     * Reads the session_id the frontend sends with every request (chat,
     * CV upload, etc - it's the same id for all 4 tabs within one page
     * load). Leorickey_Handler normalizes/generates a safe fallback if this
     * is empty, so it's fine to just pass whatever we got here straight
     * through.
     */
    private function resolve_session_id_from_request() {
        return isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '';
    }

    /**
     * Lazily creates (and caches) the Leorickey_Handler instance.
     * Only called from within actual AJAX action callbacks, so
     * session/context loading only ever runs during an AJAX request -
     * never on a normal front-end page load.
     */
    private function get_app_handler($session_id = null) {
        if (!isset($this->app_handler)) {
            $this->app_handler = new Leorickey_Handler($session_id ?? $this->resolve_session_id_from_request());
        }
        return $this->app_handler;
    }

    public function handle_form_status() {
        if (!$this->security_check()) { return; }
        $status = $this->get_app_handler()->get_form_status();
        $status['session_id'] = $this->get_app_handler()->get_session_id();
        wp_send_json_success($status);
    }

    public function handle_user_data() {
        if (!$this->security_check()) { return; }
        
        $user_data = isset($_POST['user_data']) ? (array) $_POST['user_data'] : [];
        $name = sanitize_text_field($user_data['name'] ?? '');
        $email = sanitize_email($user_data['email'] ?? '');
        $profession = sanitize_text_field($user_data['profession'] ?? '');

        if (empty($name) || empty($email) || empty($profession)) {
            wp_send_json_error(array('message' => 'Name, email, and profession are all required.'));
            return;
        }

        $result = $this->get_app_handler()->save_user_data($name, $email, $profession);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        } else {
            $result['session_id'] = $this->get_app_handler()->get_session_id();
            wp_send_json_success($result);
        }
    }
    private function security_check() {
        if(!check_ajax_referer('leorickey_chat_nonce','nonce',false )){
        wp_send_json_error(array('message'=>'Nonce verification failed.'));
        return false;}
        if(!$this->rate_limit_ok()){
        wp_send_json_error(array('message'=>'You are sending messages too quickly. Please wait a moment and try again.'));
        return false;}
        return true;
    }

    /**
     * Simple sliding-window rate limit: max N requests per IP within a
     * rolling window, backed by a transient (no extra DB table needed).
     * Protects the site owner's OpenAI bill from script/bot abuse.
     * Limits are configurable via 'rate_limit_max' / 'rate_limit_window'
     * options (seconds); sane defaults are used if not set.
     */
    private function rate_limit_ok() {
        $options = get_option('leorickey_options');
        $max_requests = isset($options['rate_limit_max']) && $options['rate_limit_max'] !== '' ? (int)$options['rate_limit_max'] : 20;
        $window = isset($options['rate_limit_window']) && $options['rate_limit_window'] !== '' ? (int)$options['rate_limit_window'] : 60;
        if ($max_requests <= 0) { return true; } // 0 = disabled by admin

        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field($_SERVER['REMOTE_ADDR']) : 'unknown';
        $key = 'leorickey_rl_' . md5($ip);
        $data = get_transient($key);
        $now = time();
        if (!is_array($data) || ($now - ($data['start'] ?? 0)) > $window) {
            $data = array('start' => $now, 'count' => 0);
        }
        $data['count']++;
        set_transient($key, $data, $window);
        return $data['count'] <= $max_requests;
    }
    public function handle_chat() {
        $security_result = $this->security_check();
        
        if (!$security_result) {
            return; // security_check already sent JSON error
        }
        
        if (empty($_POST['message']) || !isset($_POST['mode'])) {
            wp_send_json_error(array('message' => 'Message and mode are required.'));
            return;
        }
        
        $message = sanitize_text_field(wp_unslash($_POST['message']));
        $history = isset($_POST['history']) ? (array) $_POST['history'] : [];
        $mode = sanitize_text_field(wp_unslash($_POST['mode']));
        $allowed_modes = ['chat', 'jobs', 'cv', 'interview_ai'];
        if (!in_array($mode, $allowed_modes, true)) {
            $mode = 'chat';
        }
        
        try {
            $handler = $this->get_app_handler();
            $response = $handler->get_response($message, $history, $mode);
            $debug = $handler->get_last_api_debug();
            
            if (is_wp_error($response)) {
                error_log('LEORICKEY ERROR: ' . $response->get_error_message());
                Leorickey_Error_Logger::log('error', 'Chat', $response->get_error_message(), ['mode' => $mode]);
                wp_send_json_error(array('message' => $response->get_error_message(), 'debug' => $debug));
            } else {
                wp_send_json_success(array('message' => $response, 'session_id' => $handler->get_session_id(), 'debug' => $debug));
            }
        } catch (\Throwable $e) {
            error_log('LEORICKEY EXCEPTION: ' . $e->getMessage());
            Leorickey_Error_Logger::log('error', 'Chat', 'Exception: ' . $e->getMessage(), ['mode' => $mode]);
            $debug = isset($handler) ? $handler->get_last_api_debug() : null;
            wp_send_json_error(array('message' => 'Server error: ' . $e->getMessage(), 'debug' => $debug));
        }
    }
    
    /**
     * Public and static (touches no instance state) so
     * Leorickey_Knowledge_Base can reuse the exact same PDF/DOCX
     * extraction code for training-document uploads - without
     * instantiating a whole Leorickey_Ajax_Handler (which would
     * needlessly re-run its constructor's own wp_ajax_* registrations).
     */
    public static function extract_text(string $file_path, string $ext) {
        if (!file_exists($file_path) || !is_readable($file_path)){return new \WP_Error('file_access_error','File does not exist or is not readable for text extraction.');}
        try {
            switch(strtolower($ext)){
            case 'pdf':
            $parser=new \Smalot\PdfParser\Parser();
            $pdf=$parser->parseFile($file_path);
            $text=$pdf->getText();
            if(empty(trim($text))){return new \WP_Error('pdf_text_extraction_empty','Could not extract text from PDF. It might be a scanned image or corrupted.');}
            return $text;

            case 'docx':
            $phpWord = \PhpOffice\PhpWord\IOFactory::load($file_path);
            $text='';
            foreach($phpWord->getSections() as $section){
            foreach ($section->getElements() as $element) {
            if($element instanceof \PhpOffice\PhpWord\Element\TextRun) {
            foreach($element->getElements() as $textElement) {
            if(method_exists($textElement,'getText')) {
            $text .= $textElement->getText().' ';}}}
            elseif( method_exists($element, 'getText')) {
            $text .= $element->getText().' ';}}}
            if(empty(trim($text))){return new \WP_Error('docx_text_extraction_empty','Could not extract text from DOC/DOCX. The file might be empty or corrupted.');}
            return $text;
            default: return new \WP_Error('unsupported_file_type','The file extension is not supported for text extraction.');}}
            catch (\Exception $e){return new \WP_Error('extraction_failed', 'CV text extraction failed: '.$e->getMessage());}
    }

    public function is_text(string $text) {
        $prompt_messages=[['role'=>'system','content'=>'You are an assistant that classifies documents. Your task is to determine if the provided text is a Curriculum Vitae (CV) or Resume. Respond with "true" if it is a CV/Resume, and "false" otherwise. Be very strict and accurate in your classification. Do not include any other text in your response, just "true" or "false".'],['role'=>'user','content'=>"Is the following text a CV/Resume?\n\n".$text]];
        $api_options=['max_tokens'=>20,'temperature'=>0.0];
        $classification_response_string=$this->get_app_handler()->make_request($prompt_messages, $api_options);
        if(is_wp_error($classification_response_string)){return $classification_response_string;}
        $classification=trim(strtolower($classification_response_string));
        if($classification === 'true'){return true;}
        elseif( $classification === 'false'){return false;}
        else {return new WP_Error('unexpected_classification','Unexpected response from CV classification API: '.$classification_response_string);}
    }
    public function is_val(string $text) {
        $is_val_result = $this->is_text($text);
        if(is_wp_error($is_val_result)){return $is_val_result;}
        if($is_val_result === true){return true;}
        $text_lower=strtolower($text);
        $cv_keywords=['experience','work history','education','certificates','skills','contact','summary','objective','qualifications','professional experience','relevant experience','projects','certifications','awards','references'];
        $keyword_count=0;
        foreach ($cv_keywords as $keyword){
        if (strpos($text_lower, $keyword) !== false){
        $keyword_count++;}}
        if($keyword_count >= 4){return true;}
        return false;
    }
    public function handle_cv_analysis() {
        try {
            check_ajax_referer('leorickey_cv_nonce','nonce');
            if(empty($_FILES['cv_file']['tmp_name'])){wp_send_json_error(['message' => 'No file uploaded.']); return;}
            $file=$_FILES['cv_file'];
            $ext=strtolower(pathinfo($file['name'],PATHINFO_EXTENSION));
            if(!in_array($ext,['pdf','docx'])){wp_send_json_error(['message'=>'Invalid file type. Only PDF & DOCX allowed.']); return;}
            $cv_text=$this->extract_text($file['tmp_name'],$ext);
            if(is_wp_error($cv_text)){wp_send_json_error(['message'=>$cv_text->get_error_message()]); return;}
            if(empty($cv_text)){wp_send_json_error(['message'=>'Could not extract text from CV.']); return;}
            $is_val_result=$this->is_val($cv_text);
            if(is_wp_error($is_val_result)){wp_send_json_error(['message'=>$is_val_result->get_error_message()]); return;}
            if(!$is_val_result){wp_send_json_error(['message' => 'The uploaded file does not appear to be a valid CV or resume. Please upload a proper CV.']);
            return;}
            $handler = $this->get_app_handler();
            $analysis=$handler->get_analysis($cv_text);
            if(is_wp_error($analysis)){wp_send_json_error(['message'=>$analysis->get_error_message()]); return;}
            wp_send_json_success(['message'=>'CV analyzed successfully','data'=>$analysis,'session_id'=>$handler->get_session_id()]);
        } catch (\Throwable $e) {
            error_log('LEORICKEY CV ANALYSIS EXCEPTION: ' . $e->getMessage());
            Leorickey_Error_Logger::log('error', 'CV Analysis', 'Exception: ' . $e->getMessage());
            wp_send_json_error(array('message' => 'Server error while analyzing CV: ' . $e->getMessage()));
        }
    }

    public function handle_form_submission() {
        if (!$this->security_check()) { return; }
        
        // Get form data from POST request
        $form_data = isset($_POST['form_data']) ? $_POST['form_data'] : array();
        $conversation_context = isset($_POST['conversation_context']) ? sanitize_textarea_field($_POST['conversation_context']) : '';
        
        if (empty($form_data)) {
            wp_send_json_error(array('message' => 'No form data provided.'));
            return;
        }
        
        // Sanitize form data
        $sanitized_form_data = array();
        $sanitized_form_data['form_type'] = isset($form_data['form_type']) ? sanitize_text_field($form_data['form_type']) : 'Contact Form';
        $sanitized_form_data['fields'] = array();
        
        if (isset($form_data['fields']) && is_array($form_data['fields'])) {
            foreach ($form_data['fields'] as $field_name => $field_value) {
                $sanitized_field_name = sanitize_text_field($field_name);
                
                if (is_array($field_value)) {
                    $sanitized_form_data['fields'][$sanitized_field_name] = array_map('sanitize_text_field', $field_value);
                } else {
                    $sanitized_form_data['fields'][$sanitized_field_name] = sanitize_textarea_field($field_value);
                }
            }
        }
        
        // Add conversation context if provided
        if (!empty($conversation_context)) {
            $sanitized_form_data['conversation_context'] = $conversation_context;
        }
        
        // Get user context from the shared context (name/email/profession
        // already collected in this session, from any of the 4 tabs)
        $user_context = $this->get_app_handler()->get_user_info();
        
        // Send email using form emailer
        $form_emailer = new Leorickey_Form_Emailer();
        $result = $form_emailer->send_form_submission($sanitized_form_data, $user_context);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        } else {
            wp_send_json_success(array('message' => 'Form submitted successfully! We will get back to you soon.'));
        }
    }

    public function handle_clear_session() {
        // Get the new session ID the frontend is about to switch to (if any)
        $new_session_id = isset($_POST['new_session_id']) ? sanitize_text_field(wp_unslash($_POST['new_session_id'])) : null;
        
        // Clear stored context for the CURRENT session id (from this request)
        $this->get_app_handler()->clear_shared_context();
        
        // If the frontend is also handing us a fresh id to start clean with,
        // make sure nothing stale is sitting there either.
        if (!empty($new_session_id) && $new_session_id !== $this->get_app_handler()->get_session_id()) {
            $fresh_handler = new Leorickey_Handler($new_session_id);
            $fresh_handler->clear_shared_context();
        }
        
        wp_send_json_success(array(
            'message' => 'Session cleared successfully',
            'new_session_id' => $new_session_id,
            'cleared' => true
        ));
    }

    /**
     * Records a 👍/👎 on a specific bot reply. Identified by whatever we
     * know about the visitor this session (email if known, else the
     * session id) - not tied to user identity requirements, so it works
     * for anonymous visitors too.
     */
    public function handle_feedback() {
        if (!$this->security_check()) { return; }
        $rating = isset($_POST['rating']) ? sanitize_text_field(wp_unslash($_POST['rating'])) : '';
        if (!in_array($rating, ['up', 'down'], true)) {
            wp_send_json_error(['message' => 'Invalid rating.']);
            return;
        }
        $message_excerpt = isset($_POST['message_excerpt']) ? sanitize_text_field(wp_unslash($_POST['message_excerpt'])) : '';
        $handler = $this->get_app_handler();
        $info = $handler->get_user_info();
        $identifier = !empty($info['email']) ? $info['email'] : $handler->get_session_id();

        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'leorickey_feedback', array(
            'identifier' => $identifier,
            'message_excerpt' => mb_substr($message_excerpt, 0, 255),
            'rating' => $rating
        ));
        // Lets Leorickey_Conversations attribute this feedback to the
        // right conversation row without leorickey_feedback needing a
        // session_id column of its own.
        do_action('leorickey_feedback_recorded', $identifier, $handler->get_session_id(), $rating);
        wp_send_json_success(['message' => 'Thanks for the feedback!']);
    }

    /**
     * "Talk to a human" - emails the site admin (or the configured
     * handoff address) with whatever we know about this visitor and
     * the last few messages, so a real person can follow up. Uses
     * wp_mail(), which this plugin's own SMTP settings (if configured)
     * already route through automatically via phpmailer_init.
     */
    public function handle_human_handoff() {
        if (!$this->security_check()) { return; }
        $handler = $this->get_app_handler();
        $info = $handler->get_user_info();
        $recent_message = isset($_POST['recent_message']) ? sanitize_textarea_field(wp_unslash($_POST['recent_message'])) : '';

        $options = get_option('leorickey_options');
        $to = !empty($options['human_handoff_email']) ? $options['human_handoff_email'] : get_option('admin_email');

        $name = !empty($info['name']) ? $info['name'] : 'A website visitor';
        $email = !empty($info['email']) ? $info['email'] : 'not provided';

        $subject = sprintf('[%s] %s wants to talk to a human', get_bloginfo('name'), $name);
        $body = "A visitor requested human support from your chatbot.\n\n"
            . "Name: {$name}\n"
            . "Email: {$email}\n"
            . "Last message: " . ($recent_message ?: 'N/A') . "\n\n"
            . "Reply directly to this visitor at their email address above.";

        $sent = wp_mail($to, $subject, $body);

        if ($sent) {
            wp_send_json_success(['message' => "I've let our team know - someone will reach out to you" . (!empty($info['email']) ? " at {$email}" : "") . " shortly."]);
        } else {
            wp_send_json_error(['message' => "I couldn't reach our team right now, but you can contact us directly using the links below."]);
        }
    }

    /**
     * Handle voice-to-text conversion using OpenAI Whisper
     */
    public function handle_voice_to_text() {
        if (!$this->security_check()) { return; }
        
        // Check if audio file was uploaded
        if (empty($_FILES['audio_file']['tmp_name'])) {
            wp_send_json_error(array('message' => 'No audio file uploaded.'));
            return;
        }
        
        $audio_file = $_FILES['audio_file'];
        
        // Validate file type (Whisper supports various formats)
        $allowed_types = array('audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/mp4', 'audio/m4a', 'audio/webm', 'audio/ogg');
        $file_type = $audio_file['type'];
        $file_extension = strtolower(pathinfo($audio_file['name'], PATHINFO_EXTENSION));
        $allowed_extensions = array('mp3', 'mp4', 'm4a', 'wav', 'webm', 'ogg');
        
        if (!in_array($file_extension, $allowed_extensions)) {
            wp_send_json_error(array('message' => 'Invalid audio file format. Supported formats: MP3, MP4, M4A, WAV, WebM, OGG'));
            return;
        }
        
        // Check file size (Whisper has a 25MB limit)
        $max_size = 25 * 1024 * 1024; // 25MB in bytes
        if ($audio_file['size'] > $max_size) {
            wp_send_json_error(array('message' => 'Audio file too large. Maximum size is 25MB.'));
            return;
        }
        
        // Process the audio file with Whisper
        $transcription = $this->transcribe_audio($audio_file);
        
        if (is_wp_error($transcription)) {
            wp_send_json_error(array('message' => $transcription->get_error_message()));
            return;
        }
        
        wp_send_json_success(array(
            'message' => 'Audio transcribed successfully',
            'transcription' => $transcription
        ));
    }
    
    /**
     * Transcribe audio using OpenAI Whisper API
     */
    private function transcribe_audio($audio_file) {
        $options = get_option('leorickey_options');
        $api_key = isset($options['api_key']) ? $options['api_key'] : '';
        
        if (empty($api_key)) {
            return new WP_Error('no_api_key', 'OpenAI API key not configured.');
        }
        
        // Prepare the file for upload
        $file_path = $audio_file['tmp_name'];
        $file_name = $audio_file['name'];
        
        // Create a CURLFile object for the upload
        $curl_file = new CURLFile($file_path, $audio_file['type'], $file_name);
        
        // Prepare the request data
        $post_data = array(
            'file' => $curl_file,
            'model' => 'whisper-1',
            'response_format' => 'json'
        );
        
        // Initialize cURL
        $ch = curl_init();
        
        curl_setopt_array($ch, array(
            CURLOPT_URL => 'https://api.openai.com/v1/audio/transcriptions',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $post_data,
            CURLOPT_HTTPHEADER => array(
                'Authorization: Bearer ' . $api_key,
            ),
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ));
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        
        curl_close($ch);
        
        if ($curl_error) {
            return new WP_Error('curl_error', 'Network error: ' . $curl_error);
        }
        
        if ($http_code !== 200) {
            $error_data = json_decode($response, true);
            $error_message = isset($error_data['error']['message']) ? $error_data['error']['message'] : 'Unknown API error';
            return new WP_Error('api_error', 'OpenAI API error (' . $http_code . '): ' . $error_message);
        }
        
        $data = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return new WP_Error('json_error', 'Invalid JSON response from OpenAI API');
        }
        
        if (!isset($data['text'])) {
            return new WP_Error('no_transcription', 'No transcription text received from OpenAI API');
        }
        
        return trim($data['text']);
    }

    /**
     * Handle text-to-speech conversion using OpenAI TTS
     */
    public function handle_text_to_speech() {
        if (!$this->security_check()) { return; }
        
        // Get the text to convert
        $text = isset($_POST['text']) ? sanitize_textarea_field($_POST['text']) : '';
        
        if (empty($text)) {
            wp_send_json_error(array('message' => 'No text provided for speech synthesis.'));
            return;
        }
        
        // Limit text length for TTS (OpenAI has a 4096 character limit)
        if (strlen($text) > 4000) {
            $text = substr($text, 0, 4000) . '...';
        }
        
        // Convert text to speech
        $audio_data = $this->synthesize_speech($text);
        
        if (is_wp_error($audio_data)) {
            wp_send_json_error(array('message' => $audio_data->get_error_message()));
            return;
        }
        
        // Return base64 encoded audio data
        wp_send_json_success(array(
            'message' => 'Text converted to speech successfully',
            'audio_data' => base64_encode($audio_data),
            'mime_type' => 'audio/mpeg'
        ));
    }
    
    /**
     * Synthesize speech using OpenAI TTS API
     */
    private function synthesize_speech($text) {
        $options = get_option('leorickey_options');
        $api_key = isset($options['api_key']) ? $options['api_key'] : '';
        
        if (empty($api_key)) {
            return new WP_Error('no_api_key', 'OpenAI API key not configured.');
        }
        
        // Strip HTML tags and clean text for speech
        $clean_text = strip_tags($text);
        $clean_text = html_entity_decode($clean_text, ENT_QUOTES, 'UTF-8');
        $clean_text = preg_replace('/\s+/', ' ', trim($clean_text));
        
        if (empty($clean_text)) {
            return new WP_Error('empty_text', 'No readable text found for speech synthesis.');
        }
        
        // Prepare the request data
        $post_data = json_encode(array(
            'model' => 'tts-1',
            'input' => $clean_text,
            'voice' => 'alloy', // You can make this configurable later
            'response_format' => 'mp3'
        ));
        
        // Initialize cURL
        $ch = curl_init();
        
        curl_setopt_array($ch, array(
            CURLOPT_URL => 'https://api.openai.com/v1/audio/speech',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $post_data,
            CURLOPT_HTTPHEADER => array(
                'Authorization: Bearer ' . $api_key,
                'Content-Type: application/json',
            ),
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ));
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        
        curl_close($ch);
        
        if ($curl_error) {
            return new WP_Error('curl_error', 'Network error: ' . $curl_error);
        }
        
        if ($http_code !== 200) {
            $error_data = json_decode($response, true);
            $error_message = isset($error_data['error']['message']) ? $error_data['error']['message'] : 'Unknown API error';
            return new WP_Error('api_error', 'OpenAI API error (' . $http_code . '): ' . $error_message);
        }
        
        // For TTS, the response is binary audio data, not JSON
        if (empty($response)) {
            return new WP_Error('no_audio', 'No audio data received from OpenAI API');
        }
        
        return $response;
    }
}
