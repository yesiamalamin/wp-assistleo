<?php
class Leorickey_load {
    private $plugin_name;
    private $version;
    public function __construct( $plugin_name, $version ) {
    $this->plugin_name=$plugin_name;
    $this->version=$version;}
    public function enqueue_styles(){
        wp_enqueue_style($this->plugin_name.'-fontawesome','//cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css',array(),$this->version,'all');
        wp_enqueue_style($this->plugin_name.'-gofonts','//fonts.googleapis.com/css2?family=Poppins:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&display=swap',array(),$this->version,'all');
        wp_enqueue_style($this->plugin_name,LEORICKEY_PLUGIN_URL.'assets/css/frontend-style.css',array(),$this->version,'all');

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
        wp_enqueue_script($this->plugin_name.'-session-unifier',LEORICKEY_PLUGIN_URL.'assets/js/session-unifier.js',array('jquery'),$this->version,true);
        wp_enqueue_script($this->plugin_name,LEORICKEY_PLUGIN_URL.'assets/js/voice-enhanced-frontend.js',array('jquery', $this->plugin_name.'-session-unifier'),$this->version,true);
        wp_enqueue_script($this->plugin_name.'-forms',LEORICKEY_PLUGIN_URL.'assets/js/form-integration.js',array('jquery', $this->plugin_name),$this->version,true);
        wp_enqueue_script($this->plugin_name.'-enhancement',LEORICKEY_PLUGIN_URL.'assets/js/chat-enhancement.js',array('jquery', $this->plugin_name),$this->version,true);
        
        // Localize the enhancement script with AJAX parameters
        wp_localize_script($this->plugin_name.'-enhancement','leorickey_ajax_obj',array(
            'ajax_url'=>admin_url('admin-ajax.php'),
            'nonce'=>wp_create_nonce('leorickey_chat_nonce')
        ));
        $options=get_option('leorickey_options');
        $contact_info=['phone'=>$options['phone_number'] ?? '','email'=>$options['email_address'] ?? '','whatsapp'=>$options['whatsapp_number'] ?? '','social'=>$options['social_links'] ?? []];
        $options=get_option('leorickey_options');
        $agent_image=isset($options['agent_image']) ? $options['agent_image'] : '';
        $chatbot_image=$this->resolve_chatbot_icon_url($options);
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
        $home_screen = array(
            'banner_image'       => isset($options['banner_image']) ? $options['banner_image'] : '',
            'banner_title'       => isset($options['banner_title']) && !empty($options['banner_title']) ? $options['banner_title'] : sprintf(__('Hi there! I\'m %s', 'leorickey'), $chatbox_main_header_title ?: __('your assistant', 'leorickey')),
            'banner_description' => isset($options['banner_description']) ? $options['banner_description'] : '',
            'banner_bg_color'    => isset($options['banner_bg_color']) && !empty($options['banner_bg_color']) ? $options['banner_bg_color'] : '#2563eb',
            'banner_text_color'  => isset($options['banner_text_color']) && !empty($options['banner_text_color']) ? $options['banner_text_color'] : '#ffffff',
        );
        $help_center_enabled = !isset($options['help_center_enabled']) || $options['help_center_enabled'] === 'yes';
        $help_center_menu_label = isset($options['help_center_menu_label']) && !empty($options['help_center_menu_label']) ? $options['help_center_menu_label'] : __('Help Center', 'leorickey');
        $live_chat_menu_label = isset($options['live_chat_menu_label']) && !empty($options['live_chat_menu_label']) ? $options['live_chat_menu_label'] : __('Live Chat with Human', 'leorickey');
        $chat_menu_label = sprintf(__('Chat with %s', 'leorickey'), $chatbox_main_header_title ?: __('AI', 'leorickey'));
        $live_chat_url = $this->resolve_live_chat_url($options);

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
        'home_screen'=>$home_screen,
        'help_center_enabled'=>$help_center_enabled,
        'live_chat_enabled'=>(isset($options['live_chat_enabled']) && $options['live_chat_enabled']==='yes'),
        'live_chat_url'=>$live_chat_url,
        'i18n'=>['chatbox_default_title'=>$chatbox_main_header_title,'online_status'=>$online_status,'chat_with_ai'=>$chat_with_ai,'find_jobs'=>$find_jobs,'cv_analysis'=>$cv_analysis,'interview_with_ai'=>$interview_with_ai,'chat_welcome_message'=>$chat_welcome_message,'jobs_welcome_message'=>$jobs_welcome_message,'cv_welcome_message'=>$cv_welcome_message,'interview_welcome_message'=>$interview_welcome_message,'type_a_message'=>__('Type a message...','leorickey'),'job_search_placeholder'=>__('Type your desired profession...','leorickey'),'upload_cv'=>__('Upload your CV ( PDF or DOCX )','leorickey'),'extra_fields'=>$filtered_extra_fields,'chat_expire'=>$expire,'chat_menu_label'=>$chat_menu_label,'help_center_menu_label'=>$help_center_menu_label,'live_chat_menu_label'=>$live_chat_menu_label,'help_search_placeholder'=>__('Search articles...','leorickey'),'help_no_results'=>__('No articles found.','leorickey'),'help_no_articles'=>__('No help articles have been published yet.','leorickey'),'back'=>__('Back','leorickey'),'home_nav'=>__('Home','leorickey'),'chat_nav'=>__('Chat','leorickey')]));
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

    /**
     * Resolves the "Live Chat with Human" destination URL from the admin's
     * chosen method, or '' if disabled/misconfigured (frontend hides the
     * menu item in that case). WhatsApp reuses the existing WhatsApp
     * Number contact field instead of a duplicate one. Tawk.to and
     * Messenger resolve to a plain link (not an embedded script), so a
     * click always just opens a trusted external page - no third-party
     * JS is ever injected into the site.
     */
    private function resolve_live_chat_url($options) {
        if (empty($options['live_chat_enabled']) || $options['live_chat_enabled'] !== 'yes') {
            return '';
        }
        $method = isset($options['live_chat_method']) ? $options['live_chat_method'] : 'whatsapp';
        switch ($method) {
            case 'whatsapp':
                $number = isset($options['whatsapp_number']) ? preg_replace('/[^0-9]/', '', $options['whatsapp_number']) : '';
                return $number ? 'https://wa.me/' . $number : '';
            case 'messenger':
                $username = isset($options['messenger_username']) ? sanitize_text_field($options['messenger_username']) : '';
                return $username ? 'https://m.me/' . rawurlencode($username) : '';
            case 'tawkto':
                return !empty($options['tawkto_url']) ? esc_url_raw($options['tawkto_url']) : '';
            case 'custom':
                return !empty($options['live_chat_custom_url']) ? esc_url_raw($options['live_chat_custom_url']) : '';
        }
        return '';
    }

    /**
     * Resolves the effective chat-bubble icon URL: one of the plugin's
     * built-in icons, or the admin's uploaded custom image. Falls back to
     * inferring from the pre-redesign settings (use_demo_chatbot_icon /
     * chatbot_image) whenever chatbot_icon_choice has never been saved,
     * so sites that configured an icon before this redesign keep seeing
     * what they had instead of it silently changing or breaking.
     */
    private function resolve_chatbot_icon_url($options) {
        $builtins = array(
            'robot'     => 'robot.svg',
            'bubble'    => 'bubble.svg',
            'assistant' => 'assistant.svg',
            'spark'     => 'spark.svg',
        );
        $choice = (isset($options['chatbot_icon_choice']) && (isset($builtins[$options['chatbot_icon_choice']]) || $options['chatbot_icon_choice'] === 'custom'))
            ? $options['chatbot_icon_choice']
            : '';
        if ('' === $choice) {
            $had_demo_icon = isset($options['use_demo_chatbot_icon']) && $options['use_demo_chatbot_icon'] === 'yes';
            $choice = (!$had_demo_icon && !empty($options['chatbot_image'])) ? 'custom' : 'robot';
        }
        if ('custom' === $choice && !empty($options['chatbot_image'])) {
            return $options['chatbot_image'];
        }
        $file = isset($builtins[$choice]) ? $builtins[$choice] : $builtins['robot'];
        return LEORICKEY_PLUGIN_URL . 'assets/icons/' . $file;
    }
}
