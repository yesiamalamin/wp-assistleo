<?php
class Leorickey_load {
    private $plugin_name;
    private $version;
    public function __construct( $plugin_name, $version ) {
    $this->plugin_name=$plugin_name;
    $this->version=$version;}
    /**
     * Cache-busting by file modification time rather than the plugin's
     * semantic version - see the identical helper/comment in
     * Leorickey_Admin_Settings for why (a version bump was missed for
     * an admin-JS rewrite in Phase 1, leaving stale cached JS running
     * indefinitely for returning visitors). Only applied to this
     * plugin's own files below; external CDN URLs keep $this->version
     * since their cache-busting isn't ours to control anyway.
     */
    private function asset_version($relative_path) {
        $file = LEORICKEY_PLUGIN_DIR . $relative_path;
        return file_exists($file) ? (string) filemtime($file) : $this->version;
    }
    public function enqueue_styles(){
        wp_enqueue_style($this->plugin_name.'-fontawesome','//cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css',array(),$this->version,'all');
        wp_enqueue_style($this->plugin_name.'-gofonts','//fonts.googleapis.com/css2?family=Poppins:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&display=swap',array(),$this->version,'all');
        wp_enqueue_style($this->plugin_name,LEORICKEY_PLUGIN_URL.'assets/css/frontend-style.css',array(),$this->asset_version('assets/css/frontend-style.css'),'all');

        // Widget Style tab settings, applied as CSS variables + a position
        // override so no core CSS file needs editing when the admin
        // changes color/position.
        $options = get_option('leorickey_options');
        $primary_color = isset($options['primary_color']) && !empty($options['primary_color']) ? $options['primary_color'] : '#2563eb';
        $user_bubble_text_color = isset($options['user_bubble_text_color']) && !empty($options['user_bubble_text_color']) ? $options['user_bubble_text_color'] : '#ffffff';
        $header_bg_color = isset($options['header_bg_color']) && !empty($options['header_bg_color']) ? $options['header_bg_color'] : '#ffffff';
        $bot_bubble_bg_color = isset($options['bot_bubble_bg_color']) && !empty($options['bot_bubble_bg_color']) ? $options['bot_bubble_bg_color'] : '#ffffff';
        $corner_style = isset($options['widget_corner_radius']) && !empty($options['widget_corner_radius']) ? $options['widget_corner_radius'] : 'rounded';
        $position = isset($options['widget_position']) && $options['widget_position'] === 'left' ? 'left' : 'right';

        $radius_map = ['sharp' => ['window' => '4px', 'bubble' => '4px'], 'rounded' => ['window' => '16px', 'bubble' => '16px'], 'very_rounded' => ['window' => '28px', 'bubble' => '22px']];
        $radius = $radius_map[$corner_style] ?? $radius_map['rounded'];

        $custom_css = ':root{--leorickey-primary:'.esc_attr($primary_color).';--leorickey-user-text:'.esc_attr($user_bubble_text_color).';--leorickey-header-bg:'.esc_attr($header_bg_color).';--leorickey-bot-bubble-bg:'.esc_attr($bot_bubble_bg_color).';--leorickey-window-radius:'.esc_attr($radius['window']).';--leorickey-bubble-radius:'.esc_attr($radius['bubble']).';}';
        if ($position === 'left') {
            $custom_css .= '#leorickey-chatbot-container{right:auto;left:20px;}';
            $custom_css .= '.leorickey-chat-window{right:auto;left:20px;}';
            $custom_css .= '@media (max-width:480px){#leorickey-chatbot-container{left:0;}.leorickey-chat-window{left:0;}}';
        }
        wp_add_inline_style($this->plugin_name, $custom_css);
    }
    public function enqueue_scripts() {
        wp_enqueue_script($this->plugin_name.'-session-unifier',LEORICKEY_PLUGIN_URL.'assets/js/session-unifier.js',array('jquery'),$this->asset_version('assets/js/session-unifier.js'),true);
        wp_enqueue_script($this->plugin_name,LEORICKEY_PLUGIN_URL.'assets/js/voice-enhanced-frontend.js',array('jquery', $this->plugin_name.'-session-unifier'),$this->asset_version('assets/js/voice-enhanced-frontend.js'),true);
        wp_enqueue_script($this->plugin_name.'-forms',LEORICKEY_PLUGIN_URL.'assets/js/form-integration.js',array('jquery', $this->plugin_name),$this->asset_version('assets/js/form-integration.js'),true);
        wp_enqueue_script($this->plugin_name.'-enhancement',LEORICKEY_PLUGIN_URL.'assets/js/chat-enhancement.js',array('jquery', $this->plugin_name),$this->asset_version('assets/js/chat-enhancement.js'),true);
        
        // Localize the enhancement script with AJAX parameters
        wp_localize_script($this->plugin_name.'-enhancement','leorickey_ajax_obj',array(
            'ajax_url'=>admin_url('admin-ajax.php'),
            'nonce'=>wp_create_nonce('leorickey_chat_nonce')
        ));
        $options=get_option('leorickey_options');
        $contact_info=['phone'=>$options['phone_number'] ?? '','email'=>$options['email_address'] ?? '','whatsapp'=>$options['whatsapp_number'] ?? '','social'=>$options['social_links'] ?? []];
        $options=get_option('leorickey_options');
        $agent_image=isset($options['agent_image']) ? $options['agent_image'] : '';
        $chatbot_image=isset($options['chatbot_image']) ? $options['chatbot_image'] : '';
        $chatbox_main_header_title=isset($options['chatbox_main_header_title']) ? $options['chatbox_main_header_title'] : '';
        $welcome_message=isset($options['welcome_message']) && !empty($options['welcome_message']) ? $options['welcome_message'] : "Hi! I'm your AI assistant. How can I help you today?";
        $welcome_message_below=isset($options['welcome_message_below']) ? $options['welcome_message_below'] : '';
        $feature_enabled = function($opt) { return !isset($opt['enable']) || $opt['enable'] === 'yes'; }; // default ON if never explicitly configured
        $chat_with_ai_enabled = $feature_enabled($options['chat_with_ai'] ?? []);
        $find_jobs_enabled = $feature_enabled($options['find_jobs'] ?? []);
        $cv_analysis_enabled = $feature_enabled($options['cv_analysis'] ?? []);
        $interview_enabled = $feature_enabled($options['interview_with_ai'] ?? []);
        $chat_with_ai=!empty($options['chat_with_ai']['text']) ? $options['chat_with_ai']['text'] : 'Chat with AI';
        $find_jobs=!empty($options['find_jobs']['text']) ? $options['find_jobs']['text'] : 'Find Jobs';
        $cv_analysis=!empty($options['cv_analysis']['text']) ? $options['cv_analysis']['text'] : 'CV Analysis';
        $interview_with_ai=!empty($options['interview_with_ai']['text']) ? $options['interview_with_ai']['text'] : 'Mock Interview';
        $chat_welcome_message=isset($options['chat_welcome_message']) && !empty($options['chat_welcome_message']) ? $options['chat_welcome_message'] : 'I am your AI assistant. How can I help you with information from this site?';
        $jobs_welcome_message=isset($options['jobs_welcome_message']) && !empty($options['jobs_welcome_message']) ? $options['jobs_welcome_message'] : 'Please tell me what kind of job you are looking for.';
        $cv_welcome_message=isset($options['cv_welcome_message']) && !empty($options['cv_welcome_message']) ? $options['cv_welcome_message'] : 'Please upload your CV in PDF or DOCX format for analysis.';
        $interview_welcome_message=isset($options['interview_welcome_message']) && !empty($options['interview_welcome_message']) ? $options['interview_welcome_message'] : 'Welcome to the interview simulation. I will be your interviewer. Are you ready to begin?';
        $expire=isset($options['chat_expire']) ? $options['chat_expire'] : '';
        $online_status=isset($options['online_status_text']) && !empty($options['online_status_text']) ? $options['online_status_text'] : 'Online';
        $suggested_questions_raw = isset($options['suggested_questions']) ? $options['suggested_questions'] : '';
        $suggested_questions = array_values(array_filter(array_map('trim', explode("\n", $suggested_questions_raw))));
        $theme_mode = isset($options['theme_mode']) && !empty($options['theme_mode']) ? $options['theme_mode'] : 'light';
        $is_within_business_hours = $this->is_within_business_hours($options);
        $offline_message = isset($options['offline_message']) && !empty($options['offline_message']) ? $options['offline_message'] : "We're currently offline, but I can still help answer questions! For anything urgent, leave your details and we'll get back to you as soon as we're back.";
        $extra_fields=isset($options['extra_fields']) ? $options['extra_fields'] : array();
        $filtered_extra_fields=array();
        foreach($extra_fields as $key => $field){
        if(!empty($field['text']) && !empty($field['url']) && isset($field['enable']) && $field['enable'] === 'yes'){
        $filtered_extra_fields[]=array('text'=>sanitize_text_field($field['text']),'url'=>esc_url($field['url']));}}
        $logged_in_user = null;
        if (function_exists('is_user_logged_in') && is_user_logged_in()) {
            $wp_user = wp_get_current_user();
            if (!empty($wp_user->user_email)) {
                $logged_in_user = ['name' => $wp_user->display_name, 'email' => $wp_user->user_email];
            }
        }
        wp_localize_script($this->plugin_name,'leorickey_chatbot_params',array(
        'ajax_url'=>admin_url('admin-ajax.php'),
        'nonce'=>wp_create_nonce('leorickey_chat_nonce'),
        'nonce_cv'=>wp_create_nonce('leorickey_cv_nonce'),
        'bot_icon_url'=>$chatbot_image,
        'agent_avatar_url'=>$agent_image,
        'contact_info'=>$contact_info,
        'welcome_message'=>$welcome_message,
        'welcome_description'=>$welcome_message_below,
        'logged_in_user'=>$logged_in_user,
        'suggested_questions'=>$suggested_questions,
        'theme_mode'=>$theme_mode,
        'is_within_business_hours'=>$is_within_business_hours,
        'business_hours_enabled'=>(isset($options['business_hours_enabled']) && $options['business_hours_enabled']==='yes'),
        'offline_message'=>$offline_message,
        'feature_flags'=>['chat'=>$chat_with_ai_enabled,'jobs'=>$find_jobs_enabled,'cv'=>$cv_analysis_enabled,'interview'=>$interview_enabled],
        'i18n'=>['chatbox_default_title'=>$chatbox_main_header_title,'online_status'=>$online_status,'chat_with_ai'=>$chat_with_ai,'find_jobs'=>$find_jobs,'cv_analysis'=>$cv_analysis,'interview_with_ai'=>$interview_with_ai,'chat_welcome_message'=>$chat_welcome_message,'jobs_welcome_message'=>$jobs_welcome_message,'cv_welcome_message'=>$cv_welcome_message,'interview_welcome_message'=>$interview_welcome_message,'type_a_message'=>__('Type a message...','leorickey'),'job_search_placeholder'=>__('Type your desired profession...','leorickey'),'upload_cv'=>__('Upload your CV ( PDF or DOCX )','leorickey'),'extra_fields'=>$filtered_extra_fields,'chat_expire'=>$expire]));
    }
    public function add_chatbot_html(){
        echo '<div id="leorickey-chatbot-container"></div>';
    }

    /**
     * Checks whether right now falls inside the admin's configured
     * business hours, using the site's own WordPress timezone setting
     * (not the server's) so it matches what the site owner actually
     * sees on their clock.
     */
    private function is_within_business_hours($options) {
        if (empty($options['business_hours_enabled']) || $options['business_hours_enabled'] !== 'yes') {
            return true; // feature not enabled - always "open"
        }
        $timezone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $now = new DateTime('now', $timezone);
        $active_days = isset($options['business_hours_days']) && is_array($options['business_hours_days']) ? $options['business_hours_days'] : ['1','2','3','4','5'];
        if (!in_array($now->format('w'), $active_days, true)) {
            return false;
        }
        $start = isset($options['business_hours_start']) && !empty($options['business_hours_start']) ? $options['business_hours_start'] : '09:00';
        $end = isset($options['business_hours_end']) && !empty($options['business_hours_end']) ? $options['business_hours_end'] : '17:00';
        $current_minutes = ((int)$now->format('H')) * 60 + (int)$now->format('i');
        list($sh, $sm) = array_map('intval', explode(':', $start));
        list($eh, $em) = array_map('intval', explode(':', $end));
        $start_minutes = $sh * 60 + $sm;
        $end_minutes = $eh * 60 + $em;
        return $current_minutes >= $start_minutes && $current_minutes <= $end_minutes;
    }
}
