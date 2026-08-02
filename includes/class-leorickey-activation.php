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
    public static function maybe_repair_tables($force = false) {
        $stored_version = get_option('leorickey_schema_version', '');
        if (!$force && $stored_version === LEORICKEY_VERSION) { return; }

        self::create_users_table();
        self::create_forms_tables();
        self::create_content_gaps_table();
        self::create_chat_history_table();
        self::create_feedback_table();
        self::create_training_table();
        self::create_conversations_table();
        self::create_kb_tables();
        self::create_email_log_table();
        self::create_error_log_table();
        self::add_training_capability();
        self::schedule_phase2_crons();
        self::backfill_conversations_table();

        update_option('leorickey_schema_version', LEORICKEY_VERSION);
    }

    public static function activate() {
        self::create_users_table();
        self::create_forms_tables();
        self::create_content_gaps_table();
        self::create_chat_history_table();
        self::create_feedback_table();
        self::create_training_table();
        self::create_conversations_table();
        self::create_kb_tables();
        self::create_email_log_table();
        self::create_error_log_table();
        self::add_training_capability();
        self::schedule_retention_cleanup();
        self::schedule_phase2_crons();
        self::backfill_conversations_table();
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
            content_hash varchar(32) NOT NULL DEFAULT '',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY content_hash (content_hash)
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
     *
     * feature/token_usage/response_time_ms/message_type (Phase 2): added
     * so each message can report which AI module produced it and what it
     * cost, without duplicating this data into a second table.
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
            feature varchar(30) NOT NULL DEFAULT '',
            token_usage int NOT NULL DEFAULT 0,
            response_time_ms int NOT NULL DEFAULT 0,
            message_type varchar(20) NOT NULL DEFAULT 'text',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY identifier (identifier),
            KEY session_id (session_id),
            KEY created_at (created_at),
            KEY feature (feature)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Phase 2: one row per (identifier, session_id) conversation -
     * enrichment/aggregate data that doesn't belong on every individual
     * chat_history row (visitor snapshot, device/country, running
     * totals, admin-only fields like AI summary/important/notes).
     * Populated incrementally via the 'leorickey_message_persisted'
     * action fired from Leorickey_Handler::persist_message(), not a
     * duplicate of chat_history - chat_history stays the message-level
     * source of truth, this is the conversation-level view of it.
     */
    private static function create_conversations_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_conversations';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            identifier varchar(150) NOT NULL,
            session_id varchar(190) NOT NULL DEFAULT '',
            visitor_name varchar(100) NOT NULL DEFAULT '',
            visitor_email varchar(100) NOT NULL DEFAULT '',
            visitor_phone varchar(50) NOT NULL DEFAULT '',
            feature varchar(30) NOT NULL DEFAULT '',
            country varchar(80) NOT NULL DEFAULT '',
            device varchar(30) NOT NULL DEFAULT '',
            browser varchar(50) NOT NULL DEFAULT '',
            os varchar(50) NOT NULL DEFAULT '',
            started_at datetime DEFAULT CURRENT_TIMESTAMP,
            last_activity datetime DEFAULT CURRENT_TIMESTAMP,
            total_messages int NOT NULL DEFAULT 0,
            token_usage_total int NOT NULL DEFAULT 0,
            duration_seconds int NOT NULL DEFAULT 0,
            feedback_up int NOT NULL DEFAULT 0,
            feedback_down int NOT NULL DEFAULT 0,
            ai_summary text,
            is_important tinyint(1) NOT NULL DEFAULT 0,
            admin_notes text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY identifier (identifier),
            KEY session_id (session_id),
            KEY feature (feature),
            KEY last_activity (last_activity),
            KEY is_important (is_important)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Phase 2: Knowledge Base (Help Center) categories + articles - the
     * "Help Articles" half of the unified Knowledge Base spec calls for.
     * The "AI Training" half continues to use the existing
     * leorickey_training_data table (Manual Q&A / Website / PDF / DOCX /
     * TXT all already funnel into that one table via the training AJAX
     * handlers - no separate storage needed for those).
     */
    private static function create_kb_tables() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $categories_table = $wpdb->prefix . 'leorickey_kb_categories';
        $categories_sql = "CREATE TABLE IF NOT EXISTS $categories_table (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            name varchar(150) NOT NULL,
            slug varchar(160) NOT NULL DEFAULT '',
            sort_order int NOT NULL DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY slug (slug)
        ) $charset_collate;";

        $articles_table = $wpdb->prefix . 'leorickey_kb_articles';
        $articles_sql = "CREATE TABLE IF NOT EXISTS $articles_table (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            category_id bigint(20) NOT NULL DEFAULT 0,
            title varchar(255) NOT NULL,
            content longtext NOT NULL,
            content_hash varchar(32) NOT NULL DEFAULT '',
            status varchar(10) NOT NULL DEFAULT 'enabled',
            views int NOT NULL DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY category_id (category_id),
            KEY status (status),
            KEY content_hash (content_hash)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($categories_sql);
        dbDelta($articles_sql);
    }

    /**
     * Phase 2: SMTP "Failed Emails" / "Email Statistics" - every
     * wp_mail() attempt/failure across the whole site (the SMTP page's
     * config applies globally via phpmailer_init, so this log covers
     * more than just this plugin's own emails, matching that scope).
     */
    private static function create_email_log_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_email_log';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            to_email varchar(150) NOT NULL DEFAULT '',
            subject varchar(255) NOT NULL DEFAULT '',
            status varchar(10) NOT NULL DEFAULT 'sent',
            error_message text,
            sent_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY status (status),
            KEY sent_at (sent_at)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Phase 2: Error Logs page storage. Populated by
     * Leorickey_Error_Logger::log() from existing failure branches
     * (OpenAI request errors, SMTP send failures, form submission
     * failures) - never a new failure path, just visibility into ones
     * that already existed and previously only went to error_log().
     */
    private static function create_error_log_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_error_log';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            severity varchar(10) NOT NULL DEFAULT 'error',
            source varchar(100) NOT NULL DEFAULT '',
            message text NOT NULL,
            context text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY severity (severity),
            KEY created_at (created_at)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * One-time, idempotent backfill: builds leorickey_conversations rows
     * for identifier+session_id pairs that already existed in
     * chat_history before Phase 2 introduced the aggregate table, so
     * pre-upgrade conversations still show up in the new filtered
     * Conversations view instead of appearing to have vanished. Never
     * touches chat_history itself, only reads from it; safe to skip on
     * repeat runs via the guard option.
     */
    private static function backfill_conversations_table() {
        if (get_option('leorickey_conversations_backfilled')) { return; }
        global $wpdb;
        $history = $wpdb->prefix . 'leorickey_chat_history';
        $conversations = $wpdb->prefix . 'leorickey_conversations';
        $users = $wpdb->prefix . 'leorickey_chat_users';

        $wpdb->query(
            "INSERT INTO $conversations (identifier, session_id, visitor_name, visitor_email, feature, started_at, last_activity, total_messages, token_usage_total, duration_seconds)
             SELECT h.identifier, h.session_id, COALESCE(u.name, ''), IF(h.identifier LIKE '%@%', h.identifier, ''), COALESCE(MAX(NULLIF(h.feature, '')), ''), MIN(h.created_at), MAX(h.created_at), COUNT(*), COALESCE(SUM(h.token_usage), 0), TIMESTAMPDIFF(SECOND, MIN(h.created_at), MAX(h.created_at))
             FROM $history h
             LEFT JOIN $users u ON u.email = h.identifier
             LEFT JOIN $conversations c ON c.identifier = h.identifier AND c.session_id = h.session_id
             WHERE c.id IS NULL
             GROUP BY h.identifier, h.session_id"
        );
        update_option('leorickey_conversations_backfilled', 1);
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
     * Phase 2 crons: daily error-log cleanup (mirrors the existing
     * retention-cleanup pattern above) and an hourly, bounded-batch pass
     * that generates an AI summary for conversations that have gone
     * quiet, so "AI Summary" is genuinely automatic rather than
     * manual-only, without generating one on every single message (which
     * would multiply OpenAI API calls for no benefit).
     */
    private static function schedule_phase2_crons() {
        if (!wp_next_scheduled('leorickey_error_log_cleanup')) {
            wp_schedule_event(time(), 'daily', 'leorickey_error_log_cleanup');
        }
        if (!wp_next_scheduled('leorickey_generate_ai_summaries')) {
            wp_schedule_event(time(), 'hourly', 'leorickey_generate_ai_summaries');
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

    /**
     * Country/device/browser/last_visit (Phase 2): best-effort, derived
     * from the request itself (User-Agent, and a CDN-supplied country
     * header if present) - no external geoip API call, so no added
     * network dependency, cost, or extra outbound request per visitor.
     */
    private static function create_users_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_chat_users';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            name varchar(100) NOT NULL,
            email varchar(100) NOT NULL,
            profession varchar(100) NOT NULL,
            country varchar(80) NOT NULL DEFAULT '',
            device varchar(30) NOT NULL DEFAULT '',
            browser varchar(50) NOT NULL DEFAULT '',
            last_visit datetime NULL DEFAULT NULL,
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
        $timestamp = wp_next_scheduled('leorickey_error_log_cleanup');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'leorickey_error_log_cleanup');
        }
        $timestamp = wp_next_scheduled('leorickey_generate_ai_summaries');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'leorickey_generate_ai_summaries');
        }
        flush_rewrite_rules();
    }
}
