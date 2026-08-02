<?php
class Leorickey_Activation {
    /**
     * Self-healing safety net: if this plugin was ever updated by
     * overwriting files directly (FTP/file manager) instead of a proper
     * deactivate/reactivate or delete+reinstall, register_activation_hook
     * never fires - so tables/columns added in a later version (like
     * chat_history.session_id) would silently never get created, and
     * features would fail with no visible error anywhere.
     *
     * This runs on every admin page load, but is nearly free after the
     * first run: it compares a stored schema-version option against the
     * current plugin version and only re-runs table setup when they
     * differ, so it's not doing real work most of the time.
     */
    public static function maybe_repair_tables() {
        $stored_version = get_option('leorickey_schema_version', '');
        if ($stored_version === LEORICKEY_VERSION) { return; }

        self::create_users_table();
        self::create_forms_tables();
        self::create_content_gaps_table();
        self::create_chat_history_table();
        self::create_feedback_table();
        self::create_training_table();
        self::create_error_logs_table();
        self::add_training_capability();

        update_option('leorickey_schema_version', LEORICKEY_VERSION);
    }

    public static function activate() {
        self::create_users_table();
        self::create_forms_tables();
        self::create_content_gaps_table();
        self::create_chat_history_table();
        self::create_feedback_table();
        self::create_training_table();
        self::create_error_logs_table();
        self::add_training_capability();
        self::schedule_retention_cleanup();
        update_option('leorickey_schema_version', LEORICKEY_VERSION);
        flush_rewrite_rules();
    }

    /**
     * Custom Q&A pairs an admin/moderator manually adds to "train" the
     * bot - always included in the AI's context as its highest-priority
     * knowledge source, above general site content.
     */
    private static function create_training_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_training_data';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            question text NOT NULL,
            answer longtext NOT NULL,
            added_by bigint(20) NOT NULL DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Plugin-specific error log (network failures, malformed API
     * responses, DB write failures, unhandled exceptions) - lets an
     * admin review/filter/search/clear/download these from the Error
     * Logs page without needing server error-log access. Written to by
     * Leorickey_Error_Logger::log(); rotated automatically by the same
     * class via the retention cleanup cron below.
     */
    private static function create_error_logs_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_error_logs';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            severity varchar(20) NOT NULL DEFAULT 'error',
            source_file varchar(255) NOT NULL DEFAULT '',
            source_function varchar(255) NOT NULL DEFAULT '',
            message text NOT NULL,
            context longtext,
            PRIMARY KEY  (id),
            KEY severity (severity),
            KEY created_at (created_at)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Administrators always get this by default; the "Additional roles
     * allowed to train the bot" setting (Training tab) grants it to
     * other roles (Editor, Author, etc.) so a moderator can be given
     * access to ONLY the training feature, not full plugin settings.
     */
    private static function add_training_capability() {
        $admin_role = get_role('administrator');
        if ($admin_role && !$admin_role->has_cap('manage_leorickey_training')) {
            $admin_role->add_cap('manage_leorickey_training');
        }
    }

    /**
     * Stores 👍/👎 feedback on individual bot replies, so the Analytics
     * tab can show a real feedback score instead of a placeholder.
     */
    private static function create_feedback_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_feedback';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            identifier varchar(150) NOT NULL,
            message_excerpt varchar(255) NOT NULL,
            rating varchar(10) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY rating (rating)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Long-term message log, keyed by identifier (the user's email, or
     * 'wp_<user_id>' for logged-in WordPress users). Separate from the
     * short-lived per-session transient context used during an active
     * chat - this table is what lets a returning visitor (recognized by
     * email, or automatically via WP login) get their conversation
     * continuity restored even in a brand new browser/session.
     */
    private static function create_chat_history_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_chat_history';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            identifier varchar(150) NOT NULL,
            session_id varchar(190) NOT NULL DEFAULT '',
            role varchar(20) NOT NULL,
            message longtext NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY identifier (identifier),
            KEY session_id (session_id),
            KEY created_at (created_at)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Registers a daily WP-Cron job that deletes chat_history rows older
     * than the configured retention period (default 180 days). Keeping
     * full conversation history forever is a real privacy liability, so
     * this runs automatically without needing any manual admin action.
     */
    private static function schedule_retention_cleanup() {
        if (!wp_next_scheduled('leorickey_retention_cleanup')) {
            wp_schedule_event(time(), 'daily', 'leorickey_retention_cleanup');
        }
    }

    /**
     * Cron callback (hooked in the main plugin file). Deletes chat_history
     * rows older than the admin-configured retention window.
     */
    public static function run_retention_cleanup() {
        global $wpdb;
        $options = get_option('leorickey_options');
        $days = isset($options['history_retention_days']) && $options['history_retention_days'] !== '' ? (int)$options['history_retention_days'] : 180;
        if ($days <= 0) { return; } // 0 = keep forever (admin's explicit choice)
        $table_name = $wpdb->prefix . 'leorickey_chat_history';
        $wpdb->query($wpdb->prepare("DELETE FROM $table_name WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)", $days));
    }

    private static function create_users_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_chat_users';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            name varchar(100) NOT NULL,
            email varchar(100) NOT NULL,
            profession varchar(100) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY email (email)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    private static function create_forms_tables() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        // Table for available forms
        $forms_table = $wpdb->prefix . 'leorickey_available_forms';
        $forms_sql = "CREATE TABLE IF NOT EXISTS $forms_table (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            form_title varchar(255) NOT NULL,
            form_plugin varchar(100) NOT NULL,
            form_id varchar(100) NOT NULL,
            fields text,
            status enum('active','inactive') DEFAULT 'active',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY form_plugin (form_plugin),
            KEY status (status)
        ) $charset_collate;";

        // Table for form submissions log
        $submissions_table = $wpdb->prefix . 'leorickey_form_submissions';
        $submissions_sql = "CREATE TABLE IF NOT EXISTS $submissions_table (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            form_type varchar(255),
            user_name varchar(100),
            user_email varchar(100),
            form_data longtext,
            destination_email varchar(100),
            submission_date datetime DEFAULT CURRENT_TIMESTAMP,
            status enum('sent','failed') DEFAULT 'sent',
            PRIMARY KEY  (id),
            KEY user_email (user_email),
            KEY submission_date (submission_date),
            KEY status (status)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($forms_sql);
        dbDelta($submissions_sql);
    }

    private static function create_content_gaps_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_content_gaps';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            topic varchar(255) NOT NULL,
            request_type varchar(50),
            category varchar(100),
            request_count int DEFAULT 1,
            last_requested datetime DEFAULT CURRENT_TIMESTAMP,
            user_email varchar(100),
            PRIMARY KEY  (id),
            KEY topic (topic),
            KEY request_type (request_type),
            KEY category (category)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }
    
    public static function deactivate() {
        $timestamp = wp_next_scheduled('leorickey_retention_cleanup');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'leorickey_retention_cleanup');
        }
        flush_rewrite_rules();
    }
}
