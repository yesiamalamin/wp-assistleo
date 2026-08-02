<?php
class Leorickey_Main {
    protected $plugin_name;
    protected $version;
    public function __construct() {
        $this->version=LEORICKEY_VERSION;
        $this->plugin_name=LEORICKEY_PLUGIN_NAME;
    }
    public function run() {
        $this->load_dependencies();
        $this->define_admin_hooks();
        $this->define_public_hooks();
    }
    private function load_dependencies() {
        require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-error-logger.php';
        require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-admin-settings.php';
        require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-load.php';
        require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-ajax-handler.php';
        require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-handler.php';
        require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-smtp-settings.php';
        require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-smtp-mailer.php';
        require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-post-notifier.php';
        require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-user-list.php';
        require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-form-scanner.php';
        require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-form-emailer.php';
        require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-conversations.php';
        require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-knowledge-base.php';
    }
    private function define_admin_hooks() {
        $plugin_admin = new Leorickey_Admin_Settings($this->get_plugin_name(), $this->get_version());
        add_action('admin_enqueue_scripts',array($plugin_admin,'enqueue_styles'));
        add_action('admin_enqueue_scripts',array($plugin_admin,'enqueue_scripts'));
        add_action('admin_menu',array($plugin_admin,'add_plugin_admin_menu'));
        // Deliberately later priority than the default (10) used by
        // Leorickey_User_List/Leorickey_SMTP_Settings below - so Error
        // Logs/Tools always render after Users/SMTP in the admin menu,
        // matching the required navigation order without those classes
        // needing any changes.
        add_action('admin_menu',array($plugin_admin,'add_plugin_admin_menu_late'), 20);
        add_action('admin_init',array($plugin_admin,'register_settings' ));
        require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-activation.php';
        add_action('admin_init', array('Leorickey_Activation', 'maybe_repair_tables'));
        add_action('wp_ajax_leorickey_add_training',array($plugin_admin,'ajax_add_training'));
        add_action('wp_ajax_leorickey_train_from_url',array($plugin_admin,'ajax_train_from_url'));
        add_action('wp_ajax_leorickey_delete_training',array($plugin_admin,'ajax_delete_training'));
        add_action('wp_ajax_leorickey_save_training_roles',array($plugin_admin,'ajax_save_training_roles'));
        add_action('wp_ajax_leorickey_repair_database',array($plugin_admin,'ajax_repair_database'));
        add_action('wp_ajax_leorickey_clear_cache',array($plugin_admin,'ajax_clear_cache'));
        add_action('wp_ajax_leorickey_import_settings',array($plugin_admin,'ajax_import_settings'));
        add_action('wp_ajax_leorickey_export_error_log_csv',array($plugin_admin,'ajax_export_error_log_csv'));
        add_action('wp_ajax_leorickey_delete_error_log_entry',array($plugin_admin,'ajax_delete_error_log_entry'));
        add_action('wp_ajax_leorickey_delete_all_error_logs',array($plugin_admin,'ajax_delete_all_error_logs'));
        
        // Initialize User List
        new Leorickey_User_List();
        
        // Initialize SMTP classes
        new Leorickey_SMTP_Settings();
        new Leorickey_SMTP_Mailer();
        
        // Initialize Form classes
        new Leorickey_Form_Scanner();

        // Initialize Phase 2 classes
        new Leorickey_Conversations();
        new Leorickey_Knowledge_Base();
    }
    private function define_public_hooks() {
        $plugin_public = new Leorickey_load($this->get_plugin_name(),$this->get_version());
        $ajax_handler = new Leorickey_Ajax_Handler();
        new Leorickey_Post_Notifier(); // Initialize post notification system
        add_action('wp_enqueue_scripts',array($plugin_public,'enqueue_styles'));
        add_action('wp_enqueue_scripts',array($plugin_public,'enqueue_scripts'));
        add_action('wp_footer',array($plugin_public,'add_chatbot_html'));
        add_action('wp_ajax_leorickey_handle_chat',array($ajax_handler,'handle_chat'));
        add_action('wp_ajax_nopriv_leorickey_handle_chat',array($ajax_handler,'handle_chat'));
        add_action('wp_ajax_leorickey_cv_analysis',array($ajax_handler,'handle_cv_analysis'));
        add_action('wp_ajax_nopriv_leorickey_cv_analysis',array($ajax_handler,'handle_cv_analysis'));
    }
    public function get_plugin_name() {
        return $this->plugin_name;
    }
    public function get_version() {
        return $this->version;
    }
}
