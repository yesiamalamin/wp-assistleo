<?php
class Leorickey_Admin_Settings {
    private $plugin_name;
    private $version;
    public function __construct( $plugin_name, $version ) {
        $this->plugin_name=$plugin_name;
        $this->version=$version;
    }
    /**
     * This plugin's own admin page hook suffixes - CSS/JS below is only
     * ever enqueued when $hook matches one of these, so nothing about
     * this plugin can affect the look of any other WordPress admin page.
     */
    private function is_own_admin_page($hook) {
        $own_hooks = array(
            'toplevel_page_' . $this->plugin_name,
            $this->plugin_name . '_page_leorickey-ai-settings',
            $this->plugin_name . '_page_leorickey-chat-widget',
            $this->plugin_name . '_page_leorickey-home-screen',
            $this->plugin_name . '_page_leorickey-knowledge-base',
            $this->plugin_name . '_page_leorickey-conversations',
            $this->plugin_name . '_page_leorickey-analytics',
            $this->plugin_name . '_page_leorickey-integrations',
            $this->plugin_name . '_page_leorickey-forms',
            $this->plugin_name . '_page_leorickey-user-list',
            $this->plugin_name . '_page_leorickey-smtp-settings',
            $this->plugin_name . '_page_leorickey-error-logs',
            $this->plugin_name . '_page_leorickey-tools',
        );
        return in_array($hook, $own_hooks, true);
    }
    /**
     * Cache-busting by file modification time, not the plugin's semantic
     * version - relying on remembering to bump LEORICKEY_VERSION every
     * time a CSS/JS file changes is exactly what went wrong across
     * Phase 1/2 (admin-script.js was rewritten - removing the old
     * JS-driven tab click handler - without a version bump), leaving
     * any browser/CDN that had already cached the old file under the
     * unchanged "?ver=" URL with no signal to ever refetch it. Using
     * filemtime() means the cache key changes automatically the instant
     * the file's contents change, with no discipline required.
     */
    private function asset_version($relative_path) {
        $file = LEORICKEY_PLUGIN_DIR . $relative_path;
        return file_exists($file) ? (string) filemtime($file) : $this->version;
    }
    public function enqueue_styles($hook = '') {
        if (!$this->is_own_admin_page($hook)) { return; }
        wp_enqueue_style( $this->plugin_name, LEORICKEY_PLUGIN_URL.'assets/css/admin-style.css',array(), $this->asset_version('assets/css/admin-style.css'),'all');
        wp_enqueue_style('wp-color-picker');
    }
    public function enqueue_scripts($hook = '') {
        if (!$this->is_own_admin_page($hook)) { return; }
        wp_enqueue_script($this->plugin_name,LEORICKEY_PLUGIN_URL.'assets/js/admin-script.js',array( 'jquery','jquery-ui-sortable','wp-color-picker' ),$this->asset_version('assets/js/admin-script.js'),true);
        wp_localize_script($this->plugin_name,'leorickey_admin',array('ajax_url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('leorickey_admin_nonce')));
        wp_add_inline_script($this->plugin_name, "jQuery(function($){ $('.leorickey-color-picker').wpColorPicker(); });");
    }

    /**
     * Shared left-hand navigation rendered on every one of this plugin's
     * admin pages (real WP submenu pages now, not JS tabs) so the
     * navigation stays visually identical no matter which page you're
     * on. Reuses the exact .leorickey-sidebar-nav / .leorickey-side-tab
     * markup and CSS that already existed for the old single-page tab
     * shell - only the anchors now point at real page URLs.
     */
    public static function render_admin_nav($current_slug) {
        $items = array(
            'leorickey-ai'             => array('label' => __('Dashboard', 'leorickey'), 'icon' => 'dashicons-dashboard', 'cap' => 'manage_options'),
            'leorickey-ai-settings'    => array('label' => __('AI Settings', 'leorickey'), 'icon' => 'dashicons-admin-generic', 'cap' => 'manage_options'),
            'leorickey-chat-widget'    => array('label' => __('Chat Widget', 'leorickey'), 'icon' => 'dashicons-format-chat', 'cap' => 'manage_options'),
            'leorickey-home-screen'    => array('label' => __('Home Screen', 'leorickey'), 'icon' => 'dashicons-admin-home', 'cap' => 'manage_options'),
            'leorickey-knowledge-base' => array('label' => __('Knowledge Base', 'leorickey'), 'icon' => 'dashicons-welcome-learn-more', 'cap' => 'manage_leorickey_training'),
            'leorickey-conversations'  => array('label' => __('Conversations', 'leorickey'), 'icon' => 'dashicons-format-status', 'cap' => 'manage_options'),
            'leorickey-analytics'      => array('label' => __('Analytics', 'leorickey'), 'icon' => 'dashicons-chart-bar', 'cap' => 'manage_options'),
            'leorickey-integrations'   => array('label' => __('Integrations', 'leorickey'), 'icon' => 'dashicons-admin-links', 'cap' => 'manage_options'),
            'leorickey-forms'          => array('label' => __('Forms', 'leorickey'), 'icon' => 'dashicons-email-alt', 'cap' => 'manage_options'),
            'leorickey-user-list'      => array('label' => __('Users', 'leorickey'), 'icon' => 'dashicons-groups', 'cap' => 'manage_options'),
            'leorickey-smtp-settings'  => array('label' => __('SMTP', 'leorickey'), 'icon' => 'dashicons-email', 'cap' => 'manage_options'),
            'leorickey-error-logs'     => array('label' => __('Error Logs', 'leorickey'), 'icon' => 'dashicons-warning', 'cap' => 'manage_options'),
            'leorickey-tools'          => array('label' => __('Tools', 'leorickey'), 'icon' => 'dashicons-admin-tools', 'cap' => 'manage_options'),
        );
        echo '<nav class="leorickey-sidebar-nav">';
        foreach ($items as $slug => $item) {
            if (!current_user_can($item['cap'])) { continue; }
            $url = admin_url('admin.php?page=' . $slug);
            $active = ($slug === $current_slug) ? ' active' : '';
            printf(
                '<a href="%s" class="leorickey-side-tab%s"><span class="dashicons %s"></span> %s</a>',
                esc_url($url), esc_attr($active), esc_attr($item['icon']), esc_html($item['label'])
            );
        }
        echo '</nav>';
    }

    /**
     * First batch of top-level submenus, registered at the default
     * admin_menu priority (10). Users (Leorickey_User_List) and SMTP
     * (Leorickey_SMTP_Settings) register their own submenus on the same
     * default priority, right after this one runs - so they land
     * naturally between Forms and Error Logs, matching the required
     * final navigation order without those classes needing any changes.
     */
    public function add_plugin_admin_menu() {
        add_menu_page(__('WP AssistLEO Settings','leorickey'),'WP AssistLEO','manage_options',$this->plugin_name,array( $this,'render_dashboard_page'),'dashicons-format-chat',100);
        add_submenu_page($this->plugin_name, __('Dashboard','leorickey'), __('Dashboard','leorickey'), 'manage_options', $this->plugin_name, array($this, 'render_dashboard_page'));
        add_submenu_page($this->plugin_name, __('AI Settings','leorickey'), __('AI Settings','leorickey'), 'manage_options', 'leorickey-ai-settings', array($this, 'render_ai_settings_page'));
        add_submenu_page($this->plugin_name, __('Chat Widget','leorickey'), __('Chat Widget','leorickey'), 'manage_options', 'leorickey-chat-widget', array($this, 'render_chat_widget_page'));
        add_submenu_page($this->plugin_name, __('Home Screen','leorickey'), __('Home Screen','leorickey'), 'manage_options', 'leorickey-home-screen', array($this, 'render_home_screen_page'));
        add_submenu_page($this->plugin_name, __('Knowledge Base','leorickey'), __('Knowledge Base','leorickey'), 'manage_leorickey_training', 'leorickey-knowledge-base', array($this, 'render_knowledge_base_page'));
        add_submenu_page($this->plugin_name, __('Conversations','leorickey'), __('Conversations','leorickey'), 'manage_options', 'leorickey-conversations', array($this, 'render_conversations_page'));
        add_submenu_page($this->plugin_name, __('Analytics','leorickey'), __('Analytics','leorickey'), 'manage_options', 'leorickey-analytics', array($this, 'render_analytics_page'));
        add_submenu_page($this->plugin_name, __('Integrations','leorickey'), __('Integrations','leorickey'), 'manage_options', 'leorickey-integrations', array($this, 'render_integrations_page'));
        add_submenu_page($this->plugin_name, __('Forms','leorickey'), __('Forms','leorickey'), 'manage_options', 'leorickey-forms', array($this, 'render_forms_page'));
    }

    /**
     * Second batch, registered at a later priority (20) so it always
     * renders after the Users/SMTP submenus added by their own classes
     * at the default priority - completing the required order:
     * ... Forms, Users, SMTP, Error Logs, Tools.
     */
    public function add_plugin_admin_menu_late() {
        add_submenu_page($this->plugin_name, __('Error Logs','leorickey'), __('Error Logs','leorickey'), 'manage_options', 'leorickey-error-logs', array($this, 'render_error_logs_page'));
        add_submenu_page($this->plugin_name, __('Tools','leorickey'), __('Tools','leorickey'), 'manage_options', 'leorickey-tools', array($this, 'render_tools_page'));
    }

    private function page_header($title) {
        printf('<h1>%s <span class="leorickey-version-badge">v%s</span></h1>', esc_html($title), esc_html($this->version));
    }

    public function render_dashboard_page() {
        settings_errors();
        ?>
        <div class="wrap leorickey-plugin-page leorickey-admin-wrapper">
            <?php $this->page_header(__('Dashboard', 'leorickey')); ?>
            <div class="leorickey-dashboard-shell">
                <?php self::render_admin_nav('leorickey-ai'); ?>
                <div class="leorickey-dashboard-content">
                    <?php $this->render_dashboard_tab(); ?>
                </div>
            </div>
        </div>
        <?php
    }

    public function render_ai_settings_page() {
        settings_errors();
        ?>
        <div class="wrap leorickey-plugin-page leorickey-admin-wrapper">
            <?php $this->page_header(__('AI Settings', 'leorickey')); ?>
            <div class="leorickey-dashboard-shell">
                <?php self::render_admin_nav('leorickey-ai-settings'); ?>
                <div class="leorickey-dashboard-content">
                    <form method="post" action="options.php">
                        <?php settings_fields( 'leorickey_option_group' );
                        do_settings_sections( $this->plugin_name . '-api' );
                        do_settings_sections( $this->plugin_name . '-behaviour' );
                        do_settings_sections( $this->plugin_name . '-security' );
                        submit_button(__('Save Changes', 'leorickey'), 'primary', 'submit', true, ['class' => 'leorickey-sticky-save']); ?>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }

    public function render_chat_widget_page() {
        settings_errors();
        ?>
        <div class="wrap leorickey-plugin-page leorickey-admin-wrapper">
            <?php $this->page_header(__('Chat Widget', 'leorickey')); ?>
            <div class="leorickey-dashboard-shell">
                <?php self::render_admin_nav('leorickey-chat-widget'); ?>
                <div class="leorickey-dashboard-content">
                    <form method="post" action="options.php">
                        <?php settings_fields( 'leorickey_option_group' );
                        do_settings_sections( $this->plugin_name . '-chatbox' );
                        do_settings_sections( $this->plugin_name . '-style' );
                        submit_button(__('Save Changes', 'leorickey'), 'primary', 'submit', true, ['class' => 'leorickey-sticky-save']); ?>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }

    public function render_home_screen_page() {
        settings_errors();
        ?>
        <div class="wrap leorickey-plugin-page leorickey-admin-wrapper">
            <?php $this->page_header(__('Home Screen', 'leorickey')); ?>
            <div class="leorickey-dashboard-shell">
                <?php self::render_admin_nav('leorickey-home-screen'); ?>
                <div class="leorickey-dashboard-content">
                    <form method="post" action="options.php">
                        <?php settings_fields( 'leorickey_option_group' );
                        do_settings_sections( $this->plugin_name . '-home' );
                        submit_button(__('Save Changes', 'leorickey'), 'primary', 'submit', true, ['class' => 'leorickey-sticky-save']); ?>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }

    public function render_knowledge_base_page() {
        settings_errors();
        ?>
        <div class="wrap leorickey-plugin-page leorickey-admin-wrapper">
            <?php $this->page_header(__('Knowledge Base', 'leorickey')); ?>
            <div class="leorickey-dashboard-shell">
                <?php self::render_admin_nav('leorickey-knowledge-base'); ?>
                <div class="leorickey-dashboard-content">
                    <?php if (current_user_can('manage_options')): ?>
                    <form method="post" action="options.php">
                        <?php settings_fields( 'leorickey_option_group' );
                        // Hidden sentinel: the Help Center toggle is the
                        // only field on this form, and unchecked checkboxes
                        // are omitted from POST entirely - without this,
                        // sanitize() couldn't tell "this form submitted,
                        // box unchecked" apart from "a different page's
                        // form submitted", and the toggle could never be
                        // turned back off.
                        echo '<input type="hidden" name="leorickey_options[kb_form_marker]" value="1" />';
                        do_settings_sections( $this->plugin_name . '-kb' );
                        submit_button(__('Save Changes', 'leorickey'), 'primary', 'submit', true); ?>
                    </form>
                    <?php endif; ?>
                    <?php
                    Leorickey_Knowledge_Base::render_manager();
                    Leorickey_Knowledge_Base::render_upload_card();
                    $this->render_training_tab();
                    ?>
                </div>
            </div>
        </div>
        <?php
    }

    public function render_conversations_page() {
        ?>
        <div class="wrap leorickey-plugin-page leorickey-admin-wrapper">
            <?php $this->page_header(__('Conversations', 'leorickey')); ?>
            <div class="leorickey-dashboard-shell">
                <?php self::render_admin_nav('leorickey-conversations'); ?>
                <div class="leorickey-dashboard-content">
                    <?php $this->render_conversations_tab(); ?>
                </div>
            </div>
        </div>
        <?php
    }

    public function render_analytics_page() {
        ?>
        <div class="wrap leorickey-plugin-page leorickey-admin-wrapper">
            <?php $this->page_header(__('Analytics', 'leorickey')); ?>
            <div class="leorickey-dashboard-shell">
                <?php self::render_admin_nav('leorickey-analytics'); ?>
                <div class="leorickey-dashboard-content">
                    <?php $this->render_analytics_tab(); ?>
                </div>
            </div>
        </div>
        <?php
    }

    public function render_integrations_page() {
        settings_errors();
        ?>
        <div class="wrap leorickey-plugin-page leorickey-admin-wrapper">
            <?php $this->page_header(__('Integrations', 'leorickey')); ?>
            <div class="leorickey-dashboard-shell">
                <?php self::render_admin_nav('leorickey-integrations'); ?>
                <div class="leorickey-dashboard-content">
                    <form method="post" action="options.php">
                        <?php settings_fields( 'leorickey_option_group' );
                        do_settings_sections( $this->plugin_name . '-contact' );
                        submit_button(__('Save Changes', 'leorickey'), 'primary', 'submit', true, ['class' => 'leorickey-sticky-save']); ?>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }

    public function render_forms_page() {
        settings_errors();
        ?>
        <div class="wrap leorickey-plugin-page leorickey-admin-wrapper">
            <?php $this->page_header(__('Forms', 'leorickey')); ?>
            <div class="leorickey-dashboard-shell">
                <?php self::render_admin_nav('leorickey-forms'); ?>
                <div class="leorickey-dashboard-content">
                    <form method="post" action="options.php">
                        <?php settings_fields( 'leorickey_option_group' );
                        do_settings_sections( $this->plugin_name . '-forms' );
                        submit_button(__('Save Changes', 'leorickey'), 'primary', 'submit', true, ['class' => 'leorickey-sticky-save']); ?>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Error Logs - populated by Leorickey_Error_Logger::log(), called
     * from existing failure branches (OpenAI request errors, SMTP send
     * failures, form submission failures) that previously only wrote to
     * PHP's own error_log(). Auto Cleanup runs daily via the
     * 'leorickey_error_log_cleanup' cron, honoring the retention setting
     * below.
     */
    public function render_error_logs_page() {
        settings_errors();
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_error_log';

        $search = isset($_GET['err_search']) ? sanitize_text_field(wp_unslash($_GET['err_search'])) : '';
        $severity = isset($_GET['err_severity']) ? sanitize_text_field(wp_unslash($_GET['err_severity'])) : '';
        $date_from = isset($_GET['err_date_from']) ? sanitize_text_field(wp_unslash($_GET['err_date_from'])) : '';
        $date_to = isset($_GET['err_date_to']) ? sanitize_text_field(wp_unslash($_GET['err_date_to'])) : '';
        $paged = isset($_GET['err_paged']) ? max(1, (int) $_GET['err_paged']) : 1;
        $per_page = 25;

        $where = array('1=1');
        $params = array();
        if (!empty($search)) {
            $where[] = '(message LIKE %s OR source LIKE %s)';
            $like = '%' . $wpdb->esc_like($search) . '%';
            array_push($params, $like, $like);
        }
        if (!empty($severity)) { $where[] = 'severity = %s'; $params[] = $severity; }
        if (!empty($date_from)) { $where[] = 'created_at >= %s'; $params[] = $date_from . ' 00:00:00'; }
        if (!empty($date_to)) { $where[] = 'created_at <= %s'; $params[] = $date_to . ' 23:59:59'; }
        $where_sql = implode(' AND ', $where);

        $count_sql = "SELECT COUNT(*) FROM $table WHERE $where_sql";
        $total = (int) (empty($params) ? $wpdb->get_var($count_sql) : $wpdb->get_var($wpdb->prepare($count_sql, $params)));

        $list_sql = "SELECT * FROM $table WHERE $where_sql ORDER BY created_at DESC LIMIT %d OFFSET %d";
        $list_params = array_merge($params, array($per_page, ($paged - 1) * $per_page));
        $rows = $wpdb->get_results($wpdb->prepare($list_sql, $list_params));
        ?>
        <div class="wrap leorickey-plugin-page leorickey-admin-wrapper">
            <?php $this->page_header(__('Error Logs', 'leorickey')); ?>
            <div class="leorickey-dashboard-shell">
                <?php self::render_admin_nav('leorickey-error-logs'); ?>
                <div class="leorickey-dashboard-content">
                    <div class="leorickey-card">
                        <h2><?php esc_html_e('Error Log', 'leorickey'); ?></h2>
                        <form method="get" class="leorickey-ai-back-cols" style="flex-wrap:wrap;gap:10px;margin-bottom:14px;">
                            <input type="hidden" name="page" value="leorickey-error-logs" />
                            <input type="search" name="err_search" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search message/source…', 'leorickey'); ?>" />
                            <select name="err_severity">
                                <option value=""><?php esc_html_e('All Severities', 'leorickey'); ?></option>
                                <?php foreach (['error' => 'Error', 'warning' => 'Warning', 'info' => 'Info'] as $val => $label): ?>
                                    <option value="<?php echo esc_attr($val); ?>" <?php selected($severity, $val); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="date" name="err_date_from" value="<?php echo esc_attr($date_from); ?>" />
                            <input type="date" name="err_date_to" value="<?php echo esc_attr($date_to); ?>" />
                            <button type="submit" class="button"><?php esc_html_e('Filter', 'leorickey'); ?></button>
                            <button type="button" class="button" id="leorickey-errlog-export-csv-btn"><?php esc_html_e('Export CSV', 'leorickey'); ?></button>
                            <button type="button" class="button" id="leorickey-errlog-delete-all-btn"><?php esc_html_e('Delete All Matching', 'leorickey'); ?></button>
                        </form>
                        <?php if (empty($rows)): ?>
                            <p class="description"><?php esc_html_e('No errors have been logged.', 'leorickey'); ?></p>
                        <?php else: ?>
                        <table class="wp-list-table widefat fixed striped">
                            <thead><tr><th><?php esc_html_e('Time', 'leorickey'); ?></th><th><?php esc_html_e('Severity', 'leorickey'); ?></th><th><?php esc_html_e('Source', 'leorickey'); ?></th><th><?php esc_html_e('Message', 'leorickey'); ?></th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr data-id="<?php echo esc_attr($r->id); ?>">
                                    <td><?php echo esc_html($r->created_at); ?></td>
                                    <td><span class="leorickey-stat-value <?php echo $r->severity === 'error' ? 'is-bad' : ($r->severity === 'warning' ? 'is-warn' : ''); ?>" style="font-size:12px;padding:2px 8px;"><?php echo esc_html(ucfirst($r->severity)); ?></span></td>
                                    <td><?php echo esc_html($r->source); ?></td>
                                    <td><?php echo esc_html(mb_strimwidth($r->message, 0, 150, '...')); ?></td>
                                    <td><button type="button" class="button button-small leorickey-errlog-delete-btn" data-id="<?php echo esc_attr($r->id); ?>"><?php esc_html_e('Delete', 'leorickey'); ?></button></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php
                        $total_pages = (int) ceil($total / $per_page);
                        if ($total_pages > 1) {
                            echo '<div class="tablenav-pages" style="margin-top:12px;">';
                            echo paginate_links(array('base' => add_query_arg('err_paged', '%#%'), 'format' => '', 'prev_text' => '«', 'next_text' => '»', 'total' => $total_pages, 'current' => $paged));
                            echo '</div>';
                        }
                        endif; ?>
                    </div>
                    <div class="leorickey-card">
                        <h2><?php esc_html_e('Auto Cleanup', 'leorickey'); ?></h2>
                        <form method="post" action="options.php">
                            <?php settings_fields( 'leorickey_option_group' );
                            do_settings_sections( $this->plugin_name . '-errorlogs' );
                            submit_button(__('Save Changes', 'leorickey'), 'primary', 'submit', true); ?>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    public function render_tools_page() {
        ?>
        <div class="wrap leorickey-plugin-page leorickey-admin-wrapper">
            <?php $this->page_header(__('Tools', 'leorickey')); ?>
            <div class="leorickey-dashboard-shell">
                <?php self::render_admin_nav('leorickey-tools'); ?>
                <div class="leorickey-dashboard-content">
                    <?php
                    $this->render_tools_tab();
                    $this->render_maintenance_card();
                    $this->render_backup_import_card();
                    $this->render_system_information();
                    $this->render_debug_info();
                    ?>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Dashboard tab - real numbers pulled from the plugin's own tables,
     * not placeholder/fake stats. Gives an at-a-glance health check.
     */
    private function render_dashboard_tab() {
        global $wpdb;
        $options = get_option('leorickey_options');
        $api_key_set = !empty($options['api_key']);
        $model = isset($options['ai_model']) && !empty($options['ai_model']) ? $options['ai_model'] : 'gpt-4o-mini';

        $users_table = $wpdb->prefix . 'leorickey_chat_users';
        $history_table = $wpdb->prefix . 'leorickey_chat_history';
        $gaps_table = $wpdb->prefix . 'leorickey_content_gaps';
        $feedback_table = $wpdb->prefix . 'leorickey_feedback';
        $training_table = $wpdb->prefix . 'leorickey_training_data';

        $total_visitors = (int) $wpdb->get_var("SELECT COUNT(*) FROM $users_table");
        $total_messages = (int) $wpdb->get_var("SELECT COUNT(*) FROM $history_table");
        $known_conversations = (int) $wpdb->get_var("SELECT COUNT(DISTINCT identifier) FROM $history_table");
        $unanswered_topics = (int) $wpdb->get_var("SELECT COUNT(*) FROM $gaps_table");
        $today_messages = (int) $wpdb->get_var("SELECT COUNT(*) FROM $history_table WHERE DATE(created_at) = CURDATE()");
        $trained_answers = (int) $wpdb->get_var("SELECT COUNT(*) FROM $training_table");
        $ups = (int) $wpdb->get_var("SELECT COUNT(*) FROM $feedback_table WHERE rating = 'up'");
        $downs = (int) $wpdb->get_var("SELECT COUNT(*) FROM $feedback_table WHERE rating = 'down'");
        $feedback_score = ($ups + $downs) > 0 ? round(($ups / ($ups + $downs)) * 100) : null;

        $daily_raw = $wpdb->get_results("SELECT DATE(created_at) as day, COUNT(*) as total FROM $history_table WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) GROUP BY DATE(created_at)");
        $daily_map = [];
        foreach ($daily_raw as $d) { $daily_map[$d->day] = (int) $d->total; }
        $daily_series = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = date('Y-m-d', strtotime("-{$i} days"));
            $daily_series[] = ['label' => date('D', strtotime($day)), 'value' => $daily_map[$day] ?? 0];
        }
        ?>
        <div class="leorickey-card-grid">
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php _e('API Status', 'leorickey'); ?> <?php $this->tooltip(__('Whether an OpenAI API key is currently saved. Without one, the chatbot cannot respond.', 'leorickey')); ?></span>
                <span class="leorickey-stat-value <?php echo $api_key_set ? 'is-good' : 'is-bad'; ?>"><?php echo $api_key_set ? __('Connected', 'leorickey') : __('Not Set', 'leorickey'); ?></span>
            </div>
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php _e('AI Model', 'leorickey'); ?></span>
                <span class="leorickey-stat-value"><?php echo esc_html($model); ?></span>
            </div>
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php _e('Messages Today', 'leorickey'); ?></span>
                <span class="leorickey-stat-value"><?php echo esc_html($today_messages); ?></span>
            </div>
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php _e('Total Visitors', 'leorickey'); ?> <?php $this->tooltip(__('Visitors who have shared their name/email with the chatbot.', 'leorickey')); ?></span>
                <span class="leorickey-stat-value"><?php echo esc_html($total_visitors); ?></span>
            </div>
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php _e('Conversations Logged', 'leorickey'); ?></span>
                <span class="leorickey-stat-value"><?php echo esc_html($known_conversations); ?></span>
            </div>
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php _e('Total Messages', 'leorickey'); ?></span>
                <span class="leorickey-stat-value"><?php echo esc_html($total_messages); ?></span>
            </div>
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php _e('Feedback Score', 'leorickey'); ?></span>
                <span class="leorickey-stat-value <?php echo $feedback_score !== null && $feedback_score < 60 ? 'is-warn' : 'is-good'; ?>"><?php echo $feedback_score !== null ? esc_html($feedback_score) . '%' : '—'; ?></span>
            </div>
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php _e('Trained Answers', 'leorickey'); ?></span>
                <span class="leorickey-stat-value"><?php echo esc_html($trained_answers); ?></span>
            </div>
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php _e('Unanswered Topics', 'leorickey'); ?> <?php $this->tooltip(__('Questions the chatbot could not find an answer for on your site - a good source of content ideas.', 'leorickey')); ?></span>
                <span class="leorickey-stat-value <?php echo $unanswered_topics > 0 ? 'is-warn' : ''; ?>"><?php echo esc_html($unanswered_topics); ?></span>
            </div>
        </div>
        <div class="leorickey-card">
            <h2><?php _e('Activity - Last 7 Days', 'leorickey'); ?></h2>
            <?php $this->render_bar_chart($daily_series); ?>
        </div>
        <?php if (!$api_key_set): ?>
        <div class="notice notice-error"><p><?php _e('Add your OpenAI API key in the AI Settings tab to activate the chatbot.', 'leorickey'); ?></p></div>
        <?php endif; ?>
        <?php $this->render_dashboard_quick_actions(); ?>
        <?php $this->render_dashboard_suggestions($options, $api_key_set, $unanswered_topics, $trained_answers); ?>
        <?php
    }

    /**
     * Quick shortcuts to the pages an admin visits most often. Links
     * only - Dashboard itself stays informational-only per spec.
     */
    private function render_dashboard_quick_actions() {
        $links = [
            ['url' => admin_url('admin.php?page=leorickey-knowledge-base'), 'icon' => 'dashicons-welcome-learn-more', 'label' => __('Train AI', 'leorickey')],
            ['url' => admin_url('admin.php?page=leorickey-conversations'), 'icon' => 'dashicons-format-status', 'label' => __('Conversations', 'leorickey')],
            ['url' => admin_url('admin.php?page=leorickey-user-list'), 'icon' => 'dashicons-groups', 'label' => __('Users', 'leorickey')],
            ['url' => admin_url('admin.php?page=leorickey-error-logs'), 'icon' => 'dashicons-warning', 'label' => __('Error Logs', 'leorickey')],
            ['url' => admin_url('admin.php?page=leorickey-tools'), 'icon' => 'dashicons-download', 'label' => __('Export Settings', 'leorickey')],
        ];
        echo '<div class="leorickey-card"><h2>' . esc_html__('Quick Actions', 'leorickey') . '</h2><div class="leorickey-ai-back-cols" style="flex-wrap:wrap;">';
        foreach ($links as $link) {
            printf('<a class="button" href="%s"><span class="dashicons %s" style="vertical-align:middle;"></span> %s</a>', esc_url($link['url']), esc_attr($link['icon']), esc_html($link['label']));
        }
        echo '</div></div>';
    }

    /**
     * Actionable, data-backed suggestions only - each one is derived
     * from settings/stats already computed above, never fabricated.
     */
    private function render_dashboard_suggestions($options, $api_key_set, $unanswered_topics, $trained_answers) {
        $suggestions = [];
        if (!$api_key_set) {
            $suggestions[] = ['text' => __('No OpenAI API key configured - the chatbot cannot respond until one is added.', 'leorickey'), 'url' => admin_url('admin.php?page=leorickey-ai-settings'), 'cta' => __('Add API Key', 'leorickey')];
        }
        if ($unanswered_topics > 0) {
            $suggestions[] = [
                'text' => sprintf(_n('%d question your visitors asked has no good answer yet.', '%d questions your visitors asked have no good answer yet.', $unanswered_topics, 'leorickey'), $unanswered_topics),
                'url' => admin_url('admin.php?page=leorickey-analytics'), 'cta' => __('Review', 'leorickey'),
            ];
        }
        if ($trained_answers === 0) {
            $suggestions[] = ['text' => __('No trained answers yet - add a few Q&A pairs to improve response accuracy.', 'leorickey'), 'url' => admin_url('admin.php?page=leorickey-knowledge-base'), 'cta' => __('Train Now', 'leorickey')];
        }
        $feature_enabled = function ($opt) { return !isset($opt['enable']) || $opt['enable'] === 'yes'; };
        $disabled_modules = [];
        foreach (['chat_with_ai' => __('Chat with AI', 'leorickey'), 'find_jobs' => __('Find Jobs', 'leorickey'), 'cv_analysis' => __('CV Analysis', 'leorickey'), 'interview_with_ai' => __('Interview with AI', 'leorickey')] as $key => $label) {
            if (!$feature_enabled($options[$key] ?? [])) { $disabled_modules[] = $label; }
        }
        if (!empty($disabled_modules)) {
            $suggestions[] = ['text' => sprintf(__('Disabled modules: %s.', 'leorickey'), implode(', ', $disabled_modules)), 'url' => admin_url('admin.php?page=leorickey-chat-widget'), 'cta' => __('Review', 'leorickey')];
        }
        if (empty($suggestions)) { return; }
        echo '<div class="leorickey-card"><h2>' . esc_html__('AI Suggestions', 'leorickey') . '</h2><ul style="margin:0;">';
        foreach ($suggestions as $s) {
            echo '<li style="padding:8px 0;border-bottom:1px solid #f2f3f5;display:flex;justify-content:space-between;align-items:center;gap:12px;">';
            echo '<span>' . esc_html($s['text']) . '</span>';
            printf('<a class="button button-small" href="%s">%s</a>', esc_url($s['url']), esc_html($s['cta']));
            echo '</li>';
        }
        echo '</ul></div>';
    }

    /**
     * Tools tab - Export Settings lets you copy this site's full
     * configuration (JSON) to quickly set up the plugin on another
     * client site. Read-only/export only for now - no data is written
     * from here, so there's no risk of misconfiguring the site.
     */
    private function render_tools_tab() {
        $options = get_option('leorickey_options');
        $export_json = wp_json_encode($options, JSON_PRETTY_PRINT);
        ?>
        <div class="leorickey-card">
            <h2><?php _e('Diagnostics', 'leorickey'); ?> <?php $this->tooltip(__('Checks whether the plugin\'s database tables exist and are correctly structured - useful if a feature seems broken.', 'leorickey')); ?></h2>
            <?php $this->render_diagnostics(); ?>
        </div>
        <div class="leorickey-card">
            <h2><?php _e('Export Settings', 'leorickey'); ?> <?php $this->tooltip(__('Copy this JSON to quickly apply the same settings on another site running this plugin.', 'leorickey')); ?></h2>
            <p class="description"><?php _e('Select all and copy - paste this into the Import Settings box on the Tools page of another site running this plugin, or keep it as a backup.', 'leorickey'); ?></p>
            <textarea readonly rows="10" class="leorickey-export-box" onclick="this.select();"><?php echo esc_textarea($export_json); ?></textarea>
        </div>
        <?php
    }

    /**
     * Maintenance card - Repair Database reuses the exact same
     * table-creation code that already runs automatically on version
     * changes (Leorickey_Activation::maybe_repair_tables), just forced
     * on demand. Clear Cache flushes WordPress's own object cache -
     * this plugin has no cache of its own to invalidate.
     */
    private function render_maintenance_card() {
        ?>
        <div class="leorickey-card">
            <h2><?php esc_html_e('Maintenance', 'leorickey'); ?></h2>
            <p>
                <button type="button" class="button" id="leorickey-repair-db-btn"><?php esc_html_e('Repair Database', 'leorickey'); ?></button>
                <span id="leorickey-repair-db-status" style="margin-left:10px;"></span>
            </p>
            <p class="description"><?php esc_html_e('Re-checks and recreates any missing plugin database tables/columns. Existing data is never touched.', 'leorickey'); ?></p>
            <p>
                <button type="button" class="button" id="leorickey-clear-cache-btn"><?php esc_html_e('Clear Cache', 'leorickey'); ?></button>
                <span id="leorickey-clear-cache-status" style="margin-left:10px;"></span>
            </p>
            <p class="description"><?php esc_html_e('Clears the WordPress object cache.', 'leorickey'); ?></p>
        </div>
        <?php
    }

    /**
     * Import counterpart to the existing Export Settings box - reuses
     * the same sanitize() pipeline that the normal settings form uses,
     * so imported values go through identical validation.
     */
    private function render_backup_import_card() {
        ?>
        <div class="leorickey-card">
            <h2><?php esc_html_e('Import Settings', 'leorickey'); ?></h2>
            <p class="description"><?php esc_html_e('Paste settings JSON exported from another site running this plugin, then click Import.', 'leorickey'); ?></p>
            <textarea rows="8" class="leorickey-export-box" id="leorickey-import-json" placeholder="{...}"></textarea>
            <p>
                <button type="button" class="button button-primary" id="leorickey-import-settings-btn"><?php esc_html_e('Import Settings', 'leorickey'); ?></button>
                <span id="leorickey-import-settings-status" style="margin-left:10px;"></span>
            </p>
        </div>
        <?php
    }

    /**
     * System Information - plain diagnostic display for support
     * requests, computed directly from WordPress/PHP/MySQL core APIs.
     */
    private function render_system_information() {
        global $wpdb;
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $theme = wp_get_theme();
        $active_plugin_names = array();
        $all_plugins = get_plugins();
        foreach ((array) get_option('active_plugins', array()) as $plugin_file) {
            if (isset($all_plugins[$plugin_file])) {
                $active_plugin_names[] = $all_plugins[$plugin_file]['Name'] . ' ' . $all_plugins[$plugin_file]['Version'];
            }
        }
        $info_lines = array(
            __('Plugin Version', 'leorickey') => LEORICKEY_VERSION,
            __('WordPress Version', 'leorickey') => get_bloginfo('version'),
            __('PHP Version', 'leorickey') => PHP_VERSION,
            __('MySQL Version', 'leorickey') => $wpdb->db_version(),
            __('Active Theme', 'leorickey') => trim($theme->get('Name') . ' ' . $theme->get('Version')),
            __('Active Plugins', 'leorickey') => implode(', ', $active_plugin_names),
        );
        $info_text = '';
        foreach ($info_lines as $label => $value) { $info_text .= $label . ': ' . $value . "\n"; }
        ?>
        <div class="leorickey-card">
            <h2><?php esc_html_e('System Information', 'leorickey'); ?></h2>
            <table class="wp-list-table widefat fixed striped"><tbody>
            <?php foreach ($info_lines as $label => $value): ?>
                <tr><td style="width:200px;"><b><?php echo esc_html($label); ?></b></td><td><?php echo esc_html($value); ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
            <textarea readonly rows="6" class="leorickey-export-box" onclick="this.select();"><?php echo esc_textarea($info_text); ?></textarea>
            <p class="description"><?php esc_html_e('Select all and copy for support requests.', 'leorickey'); ?></p>
        </div>
        <?php
    }

    /**
     * Plain diagnostic display, not a settings form - shows whether
     * WP_DEBUG/this plugin's own Debug Mode are on and basic PHP limits,
     * so an admin/support request doesn't need server access to check.
     * Never shown to visitors; this page already requires manage_options.
     */
    private function render_debug_info() {
        $options = get_option('leorickey_options');
        $debug_mode = isset($options['debug_mode']) && $options['debug_mode'] === 'yes';
        $wp_debug = defined('WP_DEBUG') && WP_DEBUG;
        $rows = [
            __('Plugin Debug Mode', 'leorickey') => $debug_mode ? __('Enabled', 'leorickey') : __('Disabled', 'leorickey'),
            'WP_DEBUG' => $wp_debug ? __('Enabled', 'leorickey') : __('Disabled', 'leorickey'),
            __('PHP Memory Limit', 'leorickey') => ini_get('memory_limit'),
            __('PHP Max Execution Time', 'leorickey') => ini_get('max_execution_time') . 's',
            __('PHP Upload Max Filesize', 'leorickey') => ini_get('upload_max_filesize'),
            __('WP Cron', 'leorickey') => (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) ? __('Disabled', 'leorickey') : __('Enabled', 'leorickey'),
        ];
        ?>
        <div class="leorickey-card">
            <h2><?php esc_html_e('Debug Info', 'leorickey'); ?></h2>
            <table class="wp-list-table widefat fixed striped"><tbody>
            <?php foreach ($rows as $label => $value): ?>
                <tr><td style="width:220px;"><b><?php echo esc_html($label); ?></b></td><td><?php echo esc_html($value); ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        </div>
        <?php
    }

    /**
     * Self-diagnostic checklist: table existence, expected columns, and
     * whether ANY visitor has ever actually been identified (the
     * precondition for chat history to save at all). This turns "chat
     * history isn't working" from an invisible mystery into something
     * an admin can check themselves without server/debug-log access.
     */
    private function render_diagnostics() {
        global $wpdb;
        $checks = [];

        $tables = [
            'leorickey_chat_users' => ['name', 'email', 'profession', 'country', 'device', 'browser', 'last_visit'],
            'leorickey_chat_history' => ['identifier', 'session_id', 'role', 'message', 'feature', 'token_usage', 'response_time_ms', 'created_at'],
            'leorickey_feedback' => ['identifier', 'rating'],
            'leorickey_training_data' => ['question', 'answer', 'content_hash'],
            'leorickey_content_gaps' => ['topic', 'category'],
            'leorickey_conversations' => ['identifier', 'session_id', 'feature', 'ai_summary', 'is_important', 'admin_notes'],
            'leorickey_kb_categories' => ['name', 'slug'],
            'leorickey_kb_articles' => ['title', 'content', 'status', 'content_hash'],
            'leorickey_email_log' => ['to_email', 'status'],
            'leorickey_error_log' => ['severity', 'source', 'message'],
        ];
        foreach ($tables as $table_suffix => $expected_columns) {
            $table = $wpdb->prefix . $table_suffix;
            $exists = $wpdb->get_var("SHOW TABLES LIKE '$table'") === $table;
            if (!$exists) {
                $checks[] = ['label' => "Table: $table_suffix", 'ok' => false, 'detail' => 'Table does not exist.'];
                continue;
            }
            $existing_columns = $wpdb->get_col("DESCRIBE $table", 0);
            $missing = array_diff($expected_columns, $existing_columns ?: []);
            $checks[] = [
                'label' => "Table: $table_suffix",
                'ok' => empty($missing),
                'detail' => empty($missing) ? 'OK (' . count($existing_columns) . ' columns)' : ('Missing column(s): ' . implode(', ', $missing))
            ];
        }

        $identified_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}leorickey_chat_users");
        $checks[] = [
            'label' => 'Identified visitors',
            'ok' => $identified_count > 0,
            'detail' => $identified_count > 0 ? "$identified_count visitor(s) have been identified (name+email captured)." : 'Zero visitors identified yet - this is why chat history is empty: messages are only saved once a visitor is identified (via the intro questions, or WordPress login).'
        ];

        $history_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}leorickey_chat_history");
        $checks[] = [
            'label' => 'Messages saved',
            'ok' => $history_count > 0,
            'detail' => $history_count > 0 ? "$history_count message(s) saved." : 'No messages saved yet.'
        ];

        echo '<table class="wp-list-table widefat fixed striped"><tbody>';
        foreach ($checks as $c) {
            $icon = $c['ok'] ? '<span style="color:#16a34a;">&#10003;</span>' : '<span style="color:#dc2626;">&#10007;</span>';
            echo '<tr><td style="width:24px;">' . $icon . '</td><td><b>' . esc_html($c['label']) . '</b></td><td>' . esc_html($c['detail']) . '</td></tr>';
        }
        echo '</tbody></table>';
    }

    /**
     * Conversations tab - one row per (visitor, session), backed by the
     * leorickey_conversations aggregate table (Leorickey_Conversations),
     * with full search/date/visitor/email/feature/feedback filtering,
     * mark-important, admin notes, AI summary, and export.
     */
    private function render_conversations_tab() {
        $args = array(
            'search' => isset($_GET['conv_search']) ? sanitize_text_field(wp_unslash($_GET['conv_search'])) : '',
            'visitor' => isset($_GET['conv_visitor']) ? sanitize_text_field(wp_unslash($_GET['conv_visitor'])) : '',
            'email' => isset($_GET['conv_email']) ? sanitize_text_field(wp_unslash($_GET['conv_email'])) : '',
            'feature' => isset($_GET['conv_feature']) ? sanitize_text_field(wp_unslash($_GET['conv_feature'])) : '',
            'feedback' => isset($_GET['conv_feedback']) ? sanitize_text_field(wp_unslash($_GET['conv_feedback'])) : '',
            'date_from' => isset($_GET['conv_date_from']) ? sanitize_text_field(wp_unslash($_GET['conv_date_from'])) : '',
            'date_to' => isset($_GET['conv_date_to']) ? sanitize_text_field(wp_unslash($_GET['conv_date_to'])) : '',
        );
        $paged = isset($_GET['conv_paged']) ? max(1, (int) $_GET['conv_paged']) : 1;
        $per_page = 20;
        $query_args = array_merge($args, array('limit' => $per_page, 'offset' => ($paged - 1) * $per_page));

        $total = Leorickey_Conversations::count_conversations($args);
        $rows = Leorickey_Conversations::query_conversations($query_args);

        echo '<div class="leorickey-card">';
        echo '<h2>' . esc_html__('Conversations', 'leorickey') . '</h2>';
        ?>
        <form method="get" class="leorickey-ai-back-cols" style="flex-wrap:wrap;gap:10px;margin-bottom:14px;">
            <input type="hidden" name="page" value="leorickey-conversations" />
            <input type="search" name="conv_search" value="<?php echo esc_attr($args['search']); ?>" placeholder="<?php esc_attr_e('Search…', 'leorickey'); ?>" />
            <input type="text" name="conv_visitor" value="<?php echo esc_attr($args['visitor']); ?>" placeholder="<?php esc_attr_e('Visitor name', 'leorickey'); ?>" />
            <input type="text" name="conv_email" value="<?php echo esc_attr($args['email']); ?>" placeholder="<?php esc_attr_e('Email', 'leorickey'); ?>" />
            <select name="conv_feature">
                <option value=""><?php esc_html_e('All Features', 'leorickey'); ?></option>
                <?php foreach (['chat' => 'Chat', 'jobs' => 'Jobs', 'cv' => 'CV', 'interview_ai' => 'Interview'] as $val => $label): ?>
                    <option value="<?php echo esc_attr($val); ?>" <?php selected($args['feature'], $val); ?>><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="conv_feedback">
                <option value=""><?php esc_html_e('Any Feedback', 'leorickey'); ?></option>
                <option value="up" <?php selected($args['feedback'], 'up'); ?>><?php esc_html_e('👍 Positive', 'leorickey'); ?></option>
                <option value="down" <?php selected($args['feedback'], 'down'); ?>><?php esc_html_e('👎 Negative', 'leorickey'); ?></option>
            </select>
            <input type="date" name="conv_date_from" value="<?php echo esc_attr($args['date_from']); ?>" />
            <input type="date" name="conv_date_to" value="<?php echo esc_attr($args['date_to']); ?>" />
            <button type="submit" class="button"><?php esc_html_e('Filter', 'leorickey'); ?></button>
            <button type="button" class="button" id="leorickey-conv-export-csv-btn"><?php esc_html_e('Export CSV', 'leorickey'); ?></button>
        </form>
        <?php
        if (empty($rows)) {
            echo '<p class="description">' . esc_html__('No conversations match these filters yet.', 'leorickey') . '</p></div>';
            return;
        }
        echo '<table class="wp-list-table widefat fixed striped"><thead><tr>'
            . '<th>' . esc_html__('Visitor', 'leorickey') . '</th><th>' . esc_html__('Feature', 'leorickey') . '</th><th>' . esc_html__('Messages', 'leorickey') . '</th><th>' . esc_html__('Feedback', 'leorickey') . '</th><th>' . esc_html__('Last Activity', 'leorickey') . '</th><th></th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $dom_id = 'leorickey-conv-' . (int) $row->id;
            $pdf_url = wp_nonce_url(admin_url('admin-post.php?action=leorickey_export_conversation_pdf&id=' . (int) $row->id), 'leorickey_export_conversation_pdf');
            echo '<tr' . ($row->is_important ? ' style="background:#fffbeb;"' : '') . '>';
            echo '<td>' . esc_html($row->visitor_name ?: $row->identifier) . ($row->visitor_email ? '<br><small>' . esc_html($row->visitor_email) . '</small>' : '') . '</td>';
            echo '<td>' . esc_html($row->feature ?: '—') . '</td>';
            echo '<td>' . esc_html($row->total_messages) . '</td>';
            echo '<td>👍 ' . esc_html($row->feedback_up) . ' &nbsp; 👎 ' . esc_html($row->feedback_down) . '</td>';
            echo '<td>' . esc_html($row->last_activity) . '</td>';
            echo '<td><button type="button" class="button button-small leorickey-view-thread-btn" data-target="' . esc_attr($dom_id) . '">' . esc_html__('View', 'leorickey') . '</button></td>';
            echo '</tr>';
            echo '<tr id="' . esc_attr($dom_id) . '" class="leorickey-thread-row" style="display:none;"><td colspan="6">';
            $this->render_conversation_details($row, $pdf_url);
            echo '</td></tr>';
        }
        echo '</tbody></table>';

        $total_pages = (int) ceil($total / $per_page);
        if ($total_pages > 1) {
            echo '<div class="tablenav-pages" style="margin-top:12px;">';
            echo paginate_links(array(
                'base' => add_query_arg('conv_paged', '%#%'),
                'format' => '', 'prev_text' => '«', 'next_text' => '»',
                'total' => $total_pages, 'current' => $paged,
            ));
            echo '</div>';
        }
        echo '</div>';
    }

    /**
     * Expandable detail row: full transcript, AI summary (with a manual
     * generate button), admin notes, mark-important, export PDF, delete.
     */
    private function render_conversation_details($row, $pdf_url) {
        global $wpdb;
        $messages = $wpdb->get_results($wpdb->prepare(
            "SELECT role, message, created_at, token_usage, response_time_ms FROM {$wpdb->prefix}leorickey_chat_history WHERE identifier = %s AND session_id = %s ORDER BY id ASC LIMIT 200",
            $row->identifier, $row->session_id
        ));
        ?>
        <div class="leorickey-conv-detail" data-id="<?php echo esc_attr($row->id); ?>">
            <p>
                <label><input type="checkbox" class="leorickey-toggle leorickey-conv-important-cb" <?php checked($row->is_important, 1); ?> /> <?php esc_html_e('Mark Important', 'leorickey'); ?></label>
                &nbsp;
                <a class="button button-small" href="<?php echo esc_url($pdf_url); ?>" target="_blank"><?php esc_html_e('Export PDF', 'leorickey'); ?></a>
                &nbsp;
                <button type="button" class="button button-small leorickey-conv-delete-btn"><?php esc_html_e('Delete', 'leorickey'); ?></button>
                <span class="leorickey-conv-action-status" style="margin-left:8px;"></span>
            </p>
            <div class="leorickey-thread-view">
                <?php foreach ($messages as $m):
                    $is_bot = ($m->role === 'assistant');
                    $body = $is_bot ? wp_kses_post($m->message) : esc_html(mb_strimwidth($m->message, 0, 500, '...'));
                    $meta = $is_bot && ($m->token_usage || $m->response_time_ms) ? sprintf(' &middot; %d tokens &middot; %dms', $m->token_usage, $m->response_time_ms) : ''; ?>
                    <div class="leorickey-thread-msg leorickey-thread-<?php echo esc_attr($m->role); ?>">
                        <b><?php echo esc_html($is_bot ? 'Assistant' : 'Visitor'); ?> &middot; <?php echo esc_html($m->created_at) . esc_html($meta); ?></b>
                        <div class="leorickey-thread-msg-body"><?php echo $body; ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <p><b><?php esc_html_e('AI Summary', 'leorickey'); ?></b>
                <button type="button" class="button button-small leorickey-conv-summary-btn"><?php esc_html_e('Generate Summary', 'leorickey'); ?></button>
            </p>
            <p class="leorickey-conv-summary-text description"><?php echo esc_html($row->ai_summary ?: __('No summary yet.', 'leorickey')); ?></p>
            <p><b><?php esc_html_e('Admin Notes', 'leorickey'); ?></b></p>
            <textarea rows="2" class="large-text leorickey-conv-notes"><?php echo esc_textarea($row->admin_notes); ?></textarea>
            <button type="button" class="button button-small leorickey-conv-save-notes-btn" style="margin-top:6px;"><?php esc_html_e('Save Notes', 'leorickey'); ?></button>
        </div>
        <?php
    }

    /**
     * Analytics tab - surfaces the content_gaps data that was already
     * being collected (every question the chatbot couldn't answer from
     * site content) but previously had no page to view it on.
     */
    private function render_analytics_tab() {
        global $wpdb;
        $gaps_table = $wpdb->prefix . 'leorickey_content_gaps';
        $history_table = $wpdb->prefix . 'leorickey_chat_history';
        $conversations_table = $wpdb->prefix . 'leorickey_conversations';

        $total_gaps = (int) $wpdb->get_var("SELECT COUNT(*) FROM $gaps_table");
        $top_category = $wpdb->get_var("SELECT category FROM $gaps_table GROUP BY category ORDER BY SUM(request_count) DESC LIMIT 1");
        $rows = $wpdb->get_results("SELECT topic, category, request_type, request_count, last_requested FROM $gaps_table ORDER BY request_count DESC, last_requested DESC LIMIT 50");
        $top_categories = $wpdb->get_results("SELECT category, SUM(request_count) as total FROM $gaps_table WHERE category != '' GROUP BY category ORDER BY total DESC LIMIT 10");

        // Overview - real per-conversation stats, now that leorickey_conversations exists.
        $total_conversations = (int) $wpdb->get_var("SELECT COUNT(*) FROM $conversations_table");
        $total_visitors = (int) $wpdb->get_var("SELECT COUNT(DISTINCT identifier) FROM $conversations_table");
        $returning_visitors = (int) $wpdb->get_var("SELECT COUNT(*) FROM (SELECT identifier FROM $conversations_table GROUP BY identifier HAVING COUNT(*) > 1) t");
        $avg_conversation_length = (float) $wpdb->get_var("SELECT AVG(total_messages) FROM $conversations_table");
        $avg_response_time = (float) $wpdb->get_var("SELECT AVG(response_time_ms) FROM $history_table WHERE role = 'assistant' AND response_time_ms > 0");
        $most_used_features = $wpdb->get_results("SELECT feature, COUNT(*) as total FROM $conversations_table WHERE feature != '' GROUP BY feature ORDER BY total DESC");

        // Daily/Weekly/Monthly conversation activity, switchable via GET param.
        $period = isset($_GET['analytics_period']) && in_array($_GET['analytics_period'], ['daily', 'weekly', 'monthly'], true) ? $_GET['analytics_period'] : 'daily';
        $activity_series = $this->build_activity_series($period);

        $feedback_table = $wpdb->prefix . 'leorickey_feedback';
        $ups = (int) $wpdb->get_var("SELECT COUNT(*) FROM $feedback_table WHERE rating = 'up'");
        $downs = (int) $wpdb->get_var("SELECT COUNT(*) FROM $feedback_table WHERE rating = 'down'");
        $total_feedback = $ups + $downs;
        $feedback_score = $total_feedback > 0 ? round(($ups / $total_feedback) * 100) : null;
        ?>
        <div class="leorickey-card-grid">
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php esc_html_e('Total Conversations', 'leorickey'); ?></span>
                <span class="leorickey-stat-value"><?php echo esc_html($total_conversations); ?></span>
            </div>
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php esc_html_e('Total Visitors', 'leorickey'); ?></span>
                <span class="leorickey-stat-value"><?php echo esc_html($total_visitors); ?></span>
            </div>
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php esc_html_e('Returning Visitors', 'leorickey'); ?></span>
                <span class="leorickey-stat-value"><?php echo esc_html($returning_visitors); ?></span>
            </div>
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php esc_html_e('Avg. Conversation Length', 'leorickey'); ?></span>
                <span class="leorickey-stat-value"><?php echo esc_html(round($avg_conversation_length, 1)); ?></span>
            </div>
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php esc_html_e('Avg. Response Time', 'leorickey'); ?></span>
                <span class="leorickey-stat-value"><?php echo $avg_response_time > 0 ? esc_html(round($avg_response_time)) . 'ms' : '—'; ?></span>
            </div>
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php _e('Unanswered Topics', 'leorickey'); ?></span>
                <span class="leorickey-stat-value <?php echo $total_gaps > 0 ? 'is-warn' : 'is-good'; ?>"><?php echo esc_html($total_gaps); ?></span>
            </div>
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php _e('Top Gap Category', 'leorickey'); ?></span>
                <span class="leorickey-stat-value"><?php echo esc_html($top_category ?: '—'); ?></span>
            </div>
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php _e('Feedback Score', 'leorickey'); ?> <?php $this->tooltip(__('Share of 👍 vs 👎 clicks on bot replies.', 'leorickey')); ?></span>
                <span class="leorickey-stat-value <?php echo $feedback_score !== null && $feedback_score < 60 ? 'is-warn' : 'is-good'; ?>"><?php echo $feedback_score !== null ? esc_html($feedback_score) . '%' : '—'; ?></span>
            </div>
        </div>
        <div class="leorickey-card">
            <h2>
                <?php esc_html_e('Conversation Activity', 'leorickey'); ?>
                <span style="float:right;font-weight:400;font-size:12px;">
                    <?php foreach (['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'] as $val => $label): ?>
                        <a href="<?php echo esc_url(add_query_arg('analytics_period', $val)); ?>" style="margin-left:8px;<?php echo $period === $val ? 'font-weight:700;color:#4f46e5;' : ''; ?>"><?php echo esc_html($label); ?></a>
                    <?php endforeach; ?>
                </span>
            </h2>
            <?php $this->render_bar_chart($activity_series); ?>
        </div>
        <div class="leorickey-card">
            <h2><?php esc_html_e('Popular Content', 'leorickey'); ?></h2>
            <?php if (empty($top_categories)): ?>
                <p class="description"><?php esc_html_e('No category data yet.', 'leorickey'); ?></p>
            <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th><?php esc_html_e('Top Categories', 'leorickey'); ?></th><th><?php esc_html_e('Times Asked', 'leorickey'); ?></th></tr></thead>
                <tbody>
                <?php foreach ($top_categories as $c): ?>
                    <tr><td><?php echo esc_html($c->category); ?></td><td><?php echo esc_html($c->total); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            <h3 style="margin-top:16px;"><?php esc_html_e('Most Used Features', 'leorickey'); ?></h3>
            <?php if (empty($most_used_features)): ?>
                <p class="description"><?php esc_html_e('No feature usage recorded yet.', 'leorickey'); ?></p>
            <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th><?php esc_html_e('Feature', 'leorickey'); ?></th><th><?php esc_html_e('Conversations', 'leorickey'); ?></th></tr></thead>
                <tbody>
                <?php foreach ($most_used_features as $f): ?>
                    <tr><td><?php echo esc_html($f->feature); ?></td><td><?php echo esc_html($f->total); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <div class="leorickey-card">
            <h2><?php _e('What Visitors Ask That Your Site Can\'t Answer', 'leorickey'); ?> <?php $this->tooltip(__('Use this list as content ideas - the higher the count, the more visitors wanted this. Turn any of these into a trained answer.', 'leorickey')); ?></h2>
            <?php if (empty($rows)): ?>
                <p class="description"><?php _e('No content gaps recorded yet - great sign, or the chatbot hasn\'t had many visitors yet.', 'leorickey'); ?></p>
            <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th><?php _e('Topic', 'leorickey'); ?></th><th><?php _e('Category', 'leorickey'); ?></th><th><?php _e('Type', 'leorickey'); ?></th><th><?php _e('Times Asked', 'leorickey'); ?></th><th><?php _e('Last Asked', 'leorickey'); ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?php echo esc_html($r->topic); ?></td>
                        <td><?php echo esc_html($r->category); ?></td>
                        <td><?php echo esc_html($r->request_type); ?></td>
                        <td><?php echo esc_html($r->request_count); ?></td>
                        <td><?php echo esc_html($r->last_requested); ?></td>
                        <td><a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=leorickey-knowledge-base')); ?>"><?php esc_html_e('Train This', 'leorickey'); ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Builds the conversation-activity series behind the Analytics
     * Daily/Weekly/Monthly chart toggle, counting conversations
     * (leorickey_conversations.started_at) rather than raw messages.
     */
    private function build_activity_series($period) {
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_conversations';
        $series = [];
        if ($period === 'monthly') {
            $raw = $wpdb->get_results("SELECT DATE_FORMAT(started_at, '%Y-%m') as bucket, COUNT(*) as total FROM $table WHERE started_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH) GROUP BY bucket");
            $map = [];
            foreach ($raw as $r) { $map[$r->bucket] = (int) $r->total; }
            for ($i = 11; $i >= 0; $i--) {
                $bucket = date('Y-m', strtotime("-{$i} months"));
                $series[] = ['label' => date('M', strtotime($bucket . '-01')), 'value' => $map[$bucket] ?? 0];
            }
        } elseif ($period === 'weekly') {
            $raw = $wpdb->get_results("SELECT YEARWEEK(started_at, 1) as bucket, COUNT(*) as total FROM $table WHERE started_at >= DATE_SUB(NOW(), INTERVAL 12 WEEK) GROUP BY bucket");
            $map = [];
            foreach ($raw as $r) { $map[$r->bucket] = (int) $r->total; }
            for ($i = 11; $i >= 0; $i--) {
                $timestamp = strtotime("-{$i} weeks");
                $bucket = (int) date('o', $timestamp) . str_pad((string) date('W', $timestamp), 2, '0', STR_PAD_LEFT);
                $series[] = ['label' => 'W' . date('W', $timestamp), 'value' => $map[$bucket] ?? 0];
            }
        } else {
            $raw = $wpdb->get_results("SELECT DATE(started_at) as bucket, COUNT(*) as total FROM $table WHERE started_at >= DATE_SUB(NOW(), INTERVAL 14 DAY) GROUP BY bucket");
            $map = [];
            foreach ($raw as $r) { $map[$r->bucket] = (int) $r->total; }
            for ($i = 13; $i >= 0; $i--) {
                $day = date('Y-m-d', strtotime("-{$i} days"));
                $series[] = ['label' => date('M j', strtotime($day)), 'value' => $map[$day] ?? 0];
            }
        }
        return $series;
    }

    /**
     * Training tab - lets an admin (or a role granted the
     * manage_leorickey_training capability) add custom Q&A pairs that
     * the AI treats as its highest-priority, always-trusted knowledge -
     * a lightweight, no-code way to "train" the bot on facts that aren't
     * naturally covered by existing site content.
     */
    private function render_training_tab() {
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_training_data';

        if (current_user_can('manage_options')) {
            $this->render_training_role_permissions();
        }

        echo '<div class="leorickey-card"><h2>' . esc_html__('Train from a Web Page', 'leorickey') . ' ';
        $this->tooltip(__('Paste a URL (FAQ page, policy page, etc.) and the bot will read and remember its content.', 'leorickey'));
        echo '</h2>';
        echo '<p><label>' . esc_html__('Page URL', 'leorickey') . '<br><input type="url" id="leorickey-training-url" class="large-text" placeholder="https://yoursite.com/faq" /></label></p>';
        echo '<button type="button" class="button button-primary" id="leorickey-train-url-btn">' . esc_html__('Fetch & Train', 'leorickey') . '</button>';
        echo '<span id="leorickey-training-url-status" style="margin-left:10px;"></span>';
        echo '</div>';

        echo '<div class="leorickey-card"><h2>' . esc_html__('Add Trained Answer', 'leorickey') . ' ';
        $this->tooltip(__('Give the bot an exact answer for a specific question - this is checked before general site content, so it always wins for that question.', 'leorickey'));
        echo '</h2>';
        echo '<p><label>' . esc_html__('Question / Topic', 'leorickey') . '<br><input type="text" id="leorickey-training-question" class="large-text" placeholder="' . esc_attr__('e.g. What are your refund terms?', 'leorickey') . '" /></label></p>';
        echo '<p><label>' . esc_html__('Answer', 'leorickey') . '<br><textarea id="leorickey-training-answer" rows="3" class="large-text" placeholder="' . esc_attr__('The exact answer the bot should give.', 'leorickey') . '"></textarea></label></p>';
        echo '<button type="button" class="button button-primary" id="leorickey-add-training-btn">' . esc_html__('Add to Training Data', 'leorickey') . '</button>';
        echo '<span id="leorickey-training-status" style="margin-left:10px;"></span>';
        echo '</div>';

        $entries = $wpdb->get_results("SELECT id, question, answer, created_at FROM $table ORDER BY id DESC LIMIT 100");
        echo '<div class="leorickey-card"><h2>' . esc_html__('Trained Q&A', 'leorickey') . ' (' . count($entries) . ')</h2>';
        if (empty($entries)) {
            echo '<p class="description">' . esc_html__('Nothing trained yet - anything you add above appears here.', 'leorickey') . '</p></div>';
            return;
        }
        echo '<table class="wp-list-table widefat fixed striped"><thead><tr><th>' . esc_html__('Question', 'leorickey') . '</th><th>' . esc_html__('Answer', 'leorickey') . '</th><th>' . esc_html__('Added', 'leorickey') . '</th><th></th></tr></thead><tbody>';
        foreach ($entries as $e) {
            echo '<tr data-id="' . esc_attr($e->id) . '">';
            echo '<td>' . esc_html($e->question) . '</td>';
            echo '<td>' . esc_html(mb_strimwidth($e->answer, 0, 150, '...')) . '</td>';
            echo '<td>' . esc_html($e->created_at) . '</td>';
            echo '<td><button type="button" class="button button-small leorickey-delete-training-btn" data-id="' . esc_attr($e->id) . '">' . esc_html__('Delete', 'leorickey') . '</button></td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }

    private function render_training_role_permissions() {
        $options = get_option('leorickey_options');
        $allowed_roles = isset($options['training_allowed_roles']) && is_array($options['training_allowed_roles']) ? $options['training_allowed_roles'] : [];
        $roles = ['editor' => 'Editor', 'author' => 'Author', 'contributor' => 'Contributor'];
        echo '<div class="leorickey-card"><h2>' . esc_html__('Who Can Train the Bot', 'leorickey') . ' ';
        $this->tooltip(__('Administrators always have access. Check any additional roles you want to allow.', 'leorickey'));
        echo '</h2><div id="leorickey-training-roles-form">';
        foreach ($roles as $slug => $label) {
            $checked = in_array($slug, $allowed_roles, true) ? 'checked="checked"' : '';
            printf('<label style="margin-right:14px;"><input type="checkbox" class="leorickey-toggle leorickey-training-role-cb" value="%s" %s /> %s</label>', esc_attr($slug), $checked, esc_html($label));
        }
        echo '<div style="margin-top:10px;"><button type="button" class="button button-secondary" id="leorickey-save-training-roles-btn">' . esc_html__('Save Role Access', 'leorickey') . '</button> <span id="leorickey-training-roles-status"></span></div>';
        echo '</div></div>';
    }

    /**
     * Fetches a page the admin trusts (e.g. their own FAQ/policy page),
     * strips it down to clean readable text, and stores it as a
     * training entry - a lightweight, on-demand alternative to a full
     * site crawler for the specific pages an admin actually wants
     * the bot to know.
     */
    public function ajax_train_from_url() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!current_user_can('manage_leorickey_training')) {
            wp_send_json_error(['message' => 'Permission denied.']);
            return;
        }
        $url = isset($_POST['url']) ? esc_url_raw(wp_unslash($_POST['url'])) : '';
        if (empty($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            wp_send_json_error(['message' => 'Please enter a valid URL.']);
            return;
        }

        $response = wp_remote_get($url, ['timeout' => 15]);
        if (is_wp_error($response)) {
            wp_send_json_error(['message' => 'Could not fetch that page: ' . $response->get_error_message()]);
            return;
        }
        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            wp_send_json_error(['message' => "That page returned an error (HTTP {$code})."]);
            return;
        }
        $html = wp_remote_retrieve_body($response);
        if (empty($html)) {
            wp_send_json_error(['message' => 'That page appears to be empty.']);
            return;
        }

        $title = $url;
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $tm)) {
            $title = trim(wp_strip_all_tags($tm[1]));
        }

        // Strip script/style blocks entirely before stripping tags, so
        // their contents don't leak into the "clean text" we train on.
        $html = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $html);
        $text = wp_strip_all_tags($html);
        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);
        $text = mb_substr($text, 0, 6000);

        if (empty($text)) {
            wp_send_json_error(['message' => 'Could not extract any readable text from that page.']);
            return;
        }

        global $wpdb;
        $hash = Leorickey_Knowledge_Base::hash_text($text);
        $duplicate = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}leorickey_training_data WHERE content_hash = %s", $hash));
        if ($duplicate) {
            wp_send_json_error(['message' => 'This page\'s content has already been trained (duplicate detected).']);
            return;
        }
        $wpdb->insert($wpdb->prefix . 'leorickey_training_data', [
            'question' => 'Content from: ' . $title,
            'answer' => $text,
            'added_by' => get_current_user_id(),
            'content_hash' => $hash,
        ]);
        wp_send_json_success(['message' => 'Trained on "' . $title . '" successfully.']);
    }

    public function ajax_add_training() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!current_user_can('manage_leorickey_training')) {
            wp_send_json_error(['message' => 'Permission denied.']);
            return;
        }
        $question = isset($_POST['question']) ? sanitize_text_field(wp_unslash($_POST['question'])) : '';
        $answer = isset($_POST['answer']) ? sanitize_textarea_field(wp_unslash($_POST['answer'])) : '';
        if (empty($question) || empty($answer)) {
            wp_send_json_error(['message' => 'Both a question and an answer are required.']);
            return;
        }
        global $wpdb;
        $hash = Leorickey_Knowledge_Base::hash_text($question . ' ' . $answer);
        $duplicate = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}leorickey_training_data WHERE content_hash = %s", $hash));
        if ($duplicate) {
            wp_send_json_error(['message' => 'An identical question/answer has already been trained (duplicate detected).']);
            return;
        }
        $wpdb->insert($wpdb->prefix . 'leorickey_training_data', [
            'question' => $question,
            'answer' => $answer,
            'added_by' => get_current_user_id(),
            'content_hash' => $hash,
        ]);
        wp_send_json_success(['message' => 'Added to training data.', 'id' => $wpdb->insert_id]);
    }

    public function ajax_delete_training() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!current_user_can('manage_leorickey_training')) {
            wp_send_json_error(['message' => 'Permission denied.']);
            return;
        }
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        if ($id <= 0) {
            wp_send_json_error(['message' => 'Invalid entry.']);
            return;
        }
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'leorickey_training_data', ['id' => $id]);
        wp_send_json_success(['message' => 'Deleted.']);
    }

    /**
     * Only full Administrators may change who else can train the bot -
     * a moderator granted training access must not be able to grant it
     * to others.
     */
    public function ajax_save_training_roles() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied.']);
            return;
        }
        $allowed = isset($_POST['roles']) && is_array($_POST['roles']) ? array_map('sanitize_text_field', wp_unslash($_POST['roles'])) : [];
        $allowed = array_values(array_intersect($allowed, ['editor', 'author', 'contributor']));

        $options = get_option('leorickey_options');
        $options['training_allowed_roles'] = $allowed;
        update_option('leorickey_options', $options);

        foreach (['editor', 'author', 'contributor'] as $role_slug) {
            $role = get_role($role_slug);
            if (!$role) { continue; }
            if (in_array($role_slug, $allowed, true)) {
                $role->add_cap('manage_leorickey_training');
            } else {
                $role->remove_cap('manage_leorickey_training');
            }
        }
        wp_send_json_success(['message' => 'Role access updated.']);
    }

    /**
     * Repair Database (Tools) - reuses the exact same table-creation
     * routine that already runs automatically on version bumps, just
     * forced regardless of the stored schema version.
     */
    public function ajax_repair_database() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied.']);
            return;
        }
        require_once LEORICKEY_PLUGIN_DIR . 'includes/class-leorickey-activation.php';
        Leorickey_Activation::maybe_repair_tables(true);
        wp_send_json_success(['message' => 'Database tables checked and repaired.']);
    }

    /**
     * Clear Cache (Tools) - this plugin maintains no cache of its own;
     * this flushes WordPress's own object cache.
     */
    public function ajax_clear_cache() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied.']);
            return;
        }
        wp_cache_flush();
        wp_send_json_success(['message' => 'Cache cleared.']);
    }

    /**
     * Import Settings (Tools) - runs the pasted JSON through the exact
     * same sanitize() callback the normal settings form uses, so
     * imported values are validated identically either way.
     */
    public function ajax_import_settings() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied.']);
            return;
        }
        $raw = isset($_POST['settings_json']) ? wp_unslash($_POST['settings_json']) : '';
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            wp_send_json_error(['message' => 'That is not valid settings JSON.']);
            return;
        }
        $sanitized = $this->sanitize($decoded);
        update_option('leorickey_options', $sanitized);
        wp_send_json_success(['message' => 'Settings imported successfully.']);
    }

    public function ajax_export_error_log_csv() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) { wp_send_json_error(['message' => 'Permission denied.']); return; }
        global $wpdb;
        $rows = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}leorickey_error_log ORDER BY created_at DESC LIMIT 2000");
        $output = fopen('php://temp', 'r+');
        fputcsv($output, ['ID', 'Time', 'Severity', 'Source', 'Message', 'Context']);
        foreach ($rows as $r) {
            fputcsv($output, [$r->id, $r->created_at, $r->severity, $r->source, $r->message, $r->context]);
        }
        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);
        wp_send_json_success($csv);
    }

    public function ajax_delete_error_log_entry() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) { wp_send_json_error(['message' => 'Permission denied.']); return; }
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        if ($id <= 0) { wp_send_json_error(['message' => 'Invalid entry.']); return; }
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'leorickey_error_log', ['id' => $id]);
        wp_send_json_success(['message' => 'Deleted.']);
    }

    /**
     * Deletes every log entry matching the filters currently applied on
     * the page (same fields as the GET-based filter form) - always
     * requires an explicit confirmation click client-side first.
     */
    public function ajax_delete_all_error_logs() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) { wp_send_json_error(['message' => 'Permission denied.']); return; }
        global $wpdb;
        $where = ['1=1'];
        $params = [];
        $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';
        $severity = isset($_POST['severity']) ? sanitize_text_field(wp_unslash($_POST['severity'])) : '';
        $date_from = isset($_POST['date_from']) ? sanitize_text_field(wp_unslash($_POST['date_from'])) : '';
        $date_to = isset($_POST['date_to']) ? sanitize_text_field(wp_unslash($_POST['date_to'])) : '';
        if (!empty($search)) { $where[] = '(message LIKE %s OR source LIKE %s)'; $like = '%' . $wpdb->esc_like($search) . '%'; array_push($params, $like, $like); }
        if (!empty($severity)) { $where[] = 'severity = %s'; $params[] = $severity; }
        if (!empty($date_from)) { $where[] = 'created_at >= %s'; $params[] = $date_from . ' 00:00:00'; }
        if (!empty($date_to)) { $where[] = 'created_at <= %s'; $params[] = $date_to . ' 23:59:59'; }
        $sql = "DELETE FROM {$wpdb->prefix}leorickey_error_log WHERE " . implode(' AND ', $where);
        if (empty($params)) { $wpdb->query($sql); } else { $wpdb->query($wpdb->prepare($sql, $params)); }
        wp_send_json_success(['message' => 'Matching log entries deleted.']);
    }

    /**
     * Renders a simple, dependency-free SVG bar chart. Deliberately not
     * using Chart.js/a CDN here - one less external request, one less
     * thing that can silently fail to load on a slow or restricted host.
     */
    private function render_bar_chart($series) {
        if (empty($series)) { echo '<p class="description">' . esc_html__('No data yet.', 'leorickey') . '</p>'; return; }
        $max = max(1, max(array_column($series, 'value')));
        $bar_width = 32;
        $gap = 10;
        $chart_height = 140;
        $width = count($series) * ($bar_width + $gap);

        echo '<div style="overflow-x:auto;"><svg width="' . esc_attr($width) . '" height="' . ($chart_height + 30) . '" style="font-family:inherit;">';
        foreach ($series as $i => $point) {
            $x = $i * ($bar_width + $gap);
            $bar_height = $max > 0 ? round(($point['value'] / $max) * $chart_height) : 0;
            $y = $chart_height - $bar_height;
            printf(
                '<rect x="%d" y="%d" width="%d" height="%d" rx="4" fill="var(--leorickey-chart-bar,#4f46e5)" opacity="%s"><title>%s: %d</title></rect>',
                $x, $y, $bar_width, max(2, $bar_height), $point['value'] > 0 ? '0.85' : '0.15',
                esc_attr($point['label']), $point['value']
            );
            if ($point['value'] > 0) {
                printf('<text x="%d" y="%d" font-size="10" text-anchor="middle" fill="#374151">%d</text>', $x + $bar_width / 2, $y - 4, $point['value']);
            }
            printf('<text x="%d" y="%d" font-size="9" text-anchor="middle" fill="#9ca3af">%s</text>', $x + $bar_width / 2, $chart_height + 16, esc_html($point['label']));
        }
        echo '</svg></div>';
    }

    private function tooltip($text) {
        printf('<span class="leorickey-tooltip" tabindex="0"><span class="dashicons dashicons-info-outline"></span><span class="leorickey-tooltip-text">%s</span></span>', esc_html($text));
    }
    private function label_with_tip($label, $tip) {
        return $label . sprintf(' <span class="leorickey-tooltip" tabindex="0"><span class="dashicons dashicons-info-outline"></span><span class="leorickey-tooltip-text">%s</span></span>', esc_html($tip));
    }
    public function register_settings() {
        register_setting('leorickey_option_group','leorickey_options',array($this,'sanitize'));

        // ===== AI Settings page: API credentials =====
        add_settings_section('leorickey_api_section', __('OpenAI API Credentials','leorickey'),null,$this->plugin_name.'-api');
        add_settings_field('api_key',$this->label_with_tip(__('API Key','leorickey'), __('Your OpenAI secret key (starts with sk-). Required for the chatbot to respond at all.', 'leorickey')),array($this,'api_key_callback'),$this->plugin_name.'-api','leorickey_api_section');
        add_settings_field('ai_model',$this->label_with_tip(__('AI Model','leorickey'), __('Which OpenAI model answers chats. If OpenAI retires a model, change it here - no code edit needed.', 'leorickey')),array($this,'ai_model_callback'),$this->plugin_name.'-api','leorickey_api_section');

        // ===== AI Settings page: AI Behaviour =====
        add_settings_section('leorickey_behaviour_section', __('AI Behaviour','leorickey'),null,$this->plugin_name.'-behaviour');
        add_settings_field('api_temperature',$this->label_with_tip(__('Temperature','leorickey'), __('Controls response randomness, from 0 (focused/deterministic) to 2 (more creative/varied).', 'leorickey')),array($this,'api_temperature_callback'),$this->plugin_name.'-behaviour','leorickey_behaviour_section');
        add_settings_field('api_max_tokens',$this->label_with_tip(__('Max Tokens','leorickey'), __('Upper limit on how long a single AI reply can be.', 'leorickey')),array($this,'api_max_tokens_callback'),$this->plugin_name.'-behaviour','leorickey_behaviour_section');
        add_settings_field('conversation_memory_enabled',$this->label_with_tip(__('Conversation Memory','leorickey'), __('When on, the AI can recall a returning visitor\'s earlier messages. Affects AI responses only - separate from the Conversations page, which is reporting/history.', 'leorickey')),array($this,'conversation_memory_enabled_callback'),$this->plugin_name.'-behaviour','leorickey_behaviour_section');
        add_settings_field('history_retention',$this->label_with_tip(__('Memory Duration','leorickey'), __('How many days a returning visitor\'s conversation is remembered before being auto-deleted.', 'leorickey')),array($this,'history_retention_callback'),$this->plugin_name.'-behaviour','leorickey_behaviour_section');
        add_settings_field('streaming_enabled',$this->label_with_tip(__('Streaming','leorickey'), __('Stream AI replies token-by-token as they\'re generated, instead of waiting for the full response.', 'leorickey')),array($this,'streaming_enabled_callback'),$this->plugin_name.'-behaviour','leorickey_behaviour_section');
        add_settings_field('typing_animation_enabled',$this->label_with_tip(__('Typing Animation','leorickey'), __('Show a "typing..." indicator while the AI is preparing a reply.', 'leorickey')),array($this,'typing_animation_enabled_callback'),$this->plugin_name.'-behaviour','leorickey_behaviour_section');

        // ===== AI Settings page: Security =====
        add_settings_section('leorickey_security_section', __('Security','leorickey'),null,$this->plugin_name.'-security');
        add_settings_field('rate_limit',$this->label_with_tip(__('Rate Limit','leorickey'), __('Caps how many messages one visitor can send in a short time, protecting your OpenAI bill from abuse.', 'leorickey')),array($this,'rate_limit_callback'),$this->plugin_name.'-security','leorickey_security_section');
        add_settings_field('api_timeout',$this->label_with_tip(__('Timeout','leorickey'), __('How many seconds to wait for an OpenAI response before giving up.', 'leorickey')),array($this,'api_timeout_callback'),$this->plugin_name.'-security','leorickey_security_section');
        add_settings_field('api_retry_count',$this->label_with_tip(__('Retry Count','leorickey'), __('How many times to retry a failed OpenAI request before showing an error.', 'leorickey')),array($this,'api_retry_count_callback'),$this->plugin_name.'-security','leorickey_security_section');
        add_settings_field('debug_mode',$this->label_with_tip(__('Debug Mode','leorickey'), __('Logs extra technical detail for administrators only. Never exposes sensitive information to visitors.', 'leorickey')),array($this,'debug_mode_callback'),$this->plugin_name.'-security','leorickey_security_section');

        // ===== Chat Widget page: Branding & content =====
        add_settings_section('leorickey_chatbox_section',__('Chat Widget','leorickey'),null,$this->plugin_name.'-chatbox');
        add_settings_field('online_status_text',$this->label_with_tip(__('Online Status','leorickey'), __('Small text shown under the bot name in the chat header (e.g. "Online", "Usually replies in minutes").', 'leorickey')),array($this,'online_status_callback'),$this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('agent_image',__('Agent image','leorickey'),array($this,'chatbox_agent_picture_callback'),$this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('chatbot_image',$this->label_with_tip(__('Chatbot Icon (Logo / Floating Icon)','leorickey'), __('Used as both the header logo and the floating launcher icon.', 'leorickey')),array($this,'chatbox_chatbot_picture_callback'),$this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('use_demo_chatbot_icon',$this->label_with_tip(__('Use Demo Chatbot Icon','leorickey'), __('Use the built-in placeholder icon instead of a custom image URL.', 'leorickey')),array($this,'use_demo_chatbot_icon_callback'),$this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('chatbox_main_header_title',__('Chatbot Name','leorickey'),array($this,'chatbox_main_header_title_callback'), $this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('welcome_message',$this->label_with_tip(__('Welcome Message','leorickey'), __('The first thing the bot says when a visitor opens the chat.', 'leorickey')),array($this,'welcome_message_callback'), $this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('welcome_message_below',$this->label_with_tip(__('Short Description','leorickey'), __('Short line shown above the quick-action buttons, e.g. "Choose what you need help with:".', 'leorickey')),array($this,'welcome_message_below_callback'), $this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('chat_with_ai',__('Chat With AI','leorickey'),array($this,'chatbox_chat_with_ai_callback'),$this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('chat_welcome_message',__('Chat With AI Welcome Message','leorickey'),array($this,'chatbox_chat_welcome_message_callback'), $this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('find_jobs',__('Find Jobs','leorickey' ),array($this,'chatbox_find_jobs_callback' ),$this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('jobs_welcome_message', __( 'Find Jobs Welcome Message', 'leorickey' ),array($this,'jobs_welcome_message_callback' ),$this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('cv_analysis',__( 'CV Analysis','leorickey'),array($this,'chatbox_cv_callback'),$this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('cv_welcome_message',__('CV Analysis Welcome Message','leorickey' ),array($this,'cv_welcome_message_callback'),$this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('interview_with_ai',__('Interview with AI','leorickey'),array($this,'chatbox_interview_with_ai_callback' ),$this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('interview_welcome_message',__( 'Interview With AI Welcome Message','leorickey'),array($this,'interview_welcome_message_callback'),$this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('extra_fields',__('Extra Fields','leorickey'),array($this,'chatbox_extra_fields_callback'),$this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('chat_expire', $this->label_with_tip(__('Expire chat','leorickey'), __('Minutes of inactivity before a visitor\'s open chat session resets.', 'leorickey')),array($this,'chatbox_chat_expire_callback'),$this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('suggested_questions',$this->label_with_tip(__('Suggested Questions','leorickey'), __('One per line - shown as quick-tap chips when the chat first opens, so visitors have something to click right away.', 'leorickey')),array($this,'suggested_questions_callback'),$this->plugin_name.'-chatbox','leorickey_chatbox_section');

        // ===== Chat Widget page: Appearance =====
        add_settings_section('leorickey_style_section',__('Widget Appearance','leorickey'),null,$this->plugin_name.'-style');
        add_settings_field('primary_color',$this->label_with_tip(__('Primary Color','leorickey'), __('Main accent color: launcher button, your chat bubble, and links.', 'leorickey')),array($this,'primary_color_callback'),$this->plugin_name.'-style','leorickey_style_section');
        add_settings_field('widget_position',$this->label_with_tip(__('Widget Position','leorickey'), __('Which corner of the screen the chat widget appears in.', 'leorickey')),array($this,'widget_position_callback'),$this->plugin_name.'-style','leorickey_style_section');
        add_settings_field('user_bubble_text_color',__('User Bubble Text Color','leorickey'),array($this,'user_bubble_text_color_callback'),$this->plugin_name.'-style','leorickey_style_section');
        add_settings_field('header_bg_color',__('Header Background Color','leorickey'),array($this,'header_bg_color_callback'),$this->plugin_name.'-style','leorickey_style_section');
        add_settings_field('bot_bubble_bg_color',__('Bot Bubble Background Color','leorickey'),array($this,'bot_bubble_bg_color_callback'),$this->plugin_name.'-style','leorickey_style_section');
        add_settings_field('widget_corner_radius',$this->label_with_tip(__('Widget Corner Style','leorickey'), __('How rounded the chat window and message bubbles look.', 'leorickey')),array($this,'widget_corner_radius_callback'),$this->plugin_name.'-style','leorickey_style_section');
        add_settings_field('widget_shadow',$this->label_with_tip(__('Widget Shadow','leorickey'), __('Show a soft drop shadow behind the chat window.', 'leorickey')),array($this,'widget_shadow_callback'),$this->plugin_name.'-style','leorickey_style_section');
        add_settings_field('theme_mode',$this->label_with_tip(__('Theme Mode','leorickey'), __('Light, Dark, or match the visitor\'s device setting automatically.', 'leorickey')),array($this,'theme_mode_callback'),$this->plugin_name.'-style','leorickey_style_section');
        add_settings_field('live_preview',__('Live Preview','leorickey'),array($this,'live_preview_callback'),$this->plugin_name.'-style','leorickey_style_section');

        // ===== Home Screen page =====
        add_settings_section('leorickey_home_banner_section', __('Banner','leorickey'),null,$this->plugin_name.'-home');
        add_settings_field('home_banner_bg_image',__('Background Image','leorickey'),array($this,'home_banner_bg_image_callback'),$this->plugin_name.'-home','leorickey_home_banner_section');
        add_settings_field('home_banner_overlay',$this->label_with_tip(__('Overlay','leorickey'), __('Darken the background image slightly so the title text stays readable.', 'leorickey')),array($this,'home_banner_overlay_callback'),$this->plugin_name.'-home','leorickey_home_banner_section');
        add_settings_field('home_banner_title',__('Title','leorickey'),array($this,'home_banner_title_callback'),$this->plugin_name.'-home','leorickey_home_banner_section');
        add_settings_field('home_banner_description',__('Description','leorickey'),array($this,'home_banner_description_callback'),$this->plugin_name.'-home','leorickey_home_banner_section');
        add_settings_field('home_banner_text_color',__('Text Color','leorickey'),array($this,'home_banner_text_color_callback'),$this->plugin_name.'-home','leorickey_home_banner_section');
        add_settings_field('home_banner_bg_color',__('Background Color','leorickey'),array($this,'home_banner_bg_color_callback'),$this->plugin_name.'-home','leorickey_home_banner_section');

        add_settings_section('leorickey_home_cards_section', __('Home Cards','leorickey'),null,$this->plugin_name.'-home');
        add_settings_field('home_card_chat',__('Chat with AI Card','leorickey'),array($this,'home_card_chat_callback'),$this->plugin_name.'-home','leorickey_home_cards_section');
        add_settings_field('home_card_help_center',__('Help Center Card','leorickey'),array($this,'home_card_help_center_callback'),$this->plugin_name.'-home','leorickey_home_cards_section');
        add_settings_field('home_card_live_chat',__('Live Chat Card','leorickey'),array($this,'home_card_live_chat_callback'),$this->plugin_name.'-home','leorickey_home_cards_section');

        // ===== Knowledge Base page =====
        add_settings_section('leorickey_kb_section', __('Help Center','leorickey'),null,$this->plugin_name.'-kb');
        add_settings_field('kb_help_center_enabled',$this->label_with_tip(__('Enable Help Center','leorickey'), __('Turns on the Help Center article browser inside the chat widget.', 'leorickey')),array($this,'kb_help_center_enabled_callback'),$this->plugin_name.'-kb','leorickey_kb_section');

        // ===== Integrations page: Contact & Social =====
        add_settings_section('leorickey_contact_section',__('Contact & Social Media','leorickey'),null,$this->plugin_name.'-contact');
        add_settings_field('phone_number',__( 'Phone Number','leorickey' ),array($this,'phone_number_callback'),$this->plugin_name.'-contact','leorickey_contact_section');
        add_settings_field('email_address',__('Email Address','leorickey'),array($this,'email_address_callback'),$this->plugin_name.'-contact', 'leorickey_contact_section');
        add_settings_field('whatsapp_number',__('WhatsApp Number','leorickey'),array($this,'whatsapp_number_callback'),$this->plugin_name.'-contact','leorickey_contact_section' );
        add_settings_field('social_links',__('Social Media Links','leorickey'),array($this,'social_links_callback'),$this->plugin_name.'-contact','leorickey_contact_section');

        // ===== Integrations page: Human Chat =====
        add_settings_section('leorickey_humanchat_section', __('Human Chat','leorickey'),null,$this->plugin_name.'-contact');
        add_settings_field('human_chat_provider',$this->label_with_tip(__('Primary Provider','leorickey'), __('Only one human-chat provider is active at a time.', 'leorickey')),array($this,'human_chat_provider_callback'),$this->plugin_name.'-contact','leorickey_humanchat_section');
        add_settings_field('human_chat_custom_url',__('Custom URL','leorickey'),array($this,'human_chat_custom_url_callback'),$this->plugin_name.'-contact','leorickey_humanchat_section');

        // ===== Integrations page: Automation / Business Hours =====
        add_settings_section('leorickey_automation_section',__('Business Hours','leorickey'),null,$this->plugin_name.'-contact');
        add_settings_field('business_hours_enabled',$this->label_with_tip(__('Enable Business Hours','leorickey'), __('When on, visitors chatting outside these hours see your Offline Message and the "Talk to a human" option is hidden until you\'re back.', 'leorickey')),array($this,'business_hours_enabled_callback'),$this->plugin_name.'-contact','leorickey_automation_section');
        add_settings_field('business_hours_range',__('Working Hours','leorickey'),array($this,'business_hours_range_callback'),$this->plugin_name.'-contact','leorickey_automation_section');
        add_settings_field('business_hours_days',__('Working Days','leorickey'),array($this,'business_hours_days_callback'),$this->plugin_name.'-contact','leorickey_automation_section');
        add_settings_field('offline_message',$this->label_with_tip(__('Offline Message','leorickey'), __('Shown to visitors when they open the chat outside business hours.', 'leorickey')),array($this,'offline_message_callback'),$this->plugin_name.'-contact','leorickey_automation_section');
        add_settings_field('human_handoff_email',$this->label_with_tip(__('Human Handoff Email','leorickey'), __('Where "Talk to a human" requests get sent. Leave blank to use your site\'s admin email.', 'leorickey')),array($this,'human_handoff_email_callback'),$this->plugin_name.'-contact','leorickey_automation_section');

        // ===== Forms page =====
        add_settings_section('leorickey_forms_section',__('Form Integration','leorickey'),array($this,'forms_section_callback'),$this->plugin_name.'-forms');
        add_settings_field('form_destination_email',__('Form Destination Email','leorickey'),array($this,'form_destination_email_callback'),$this->plugin_name.'-forms','leorickey_forms_section');
        add_settings_field('forms_list',__('Available Forms','leorickey'),array($this,'forms_list_callback'),$this->plugin_name.'-forms','leorickey_forms_section');
        add_settings_field('form_submission_history',__('Submission History','leorickey'),array($this,'form_submission_history_callback'),$this->plugin_name.'-forms','leorickey_forms_section');

        // ===== Error Logs page =====
        add_settings_section('leorickey_errorlogs_section', '',null,$this->plugin_name.'-errorlogs');
        add_settings_field('error_log_retention_days',$this->label_with_tip(__('Retention Period','leorickey'), __('How many days to keep error log entries before automatic cleanup.', 'leorickey')),array($this,'error_log_retention_callback'),$this->plugin_name.'-errorlogs','leorickey_errorlogs_section');
    }
    public function api_key_callback() {
        $options=get_option('leorickey_options');
        $api_key = isset($options['api_key']) ? $options['api_key'] : '';
        printf('<input type="text" id="api_key" name="leorickey_options[api_key]" value="%s" class="regular-text" />',$api_key);
        echo '<p class="description">'.esc_html__('Enter your ChatGPT API Key.','leorickey').'</p>';
    }
    public function ai_model_callback() {
        $options=get_option('leorickey_options');
        $model = isset($options['ai_model']) && !empty($options['ai_model']) ? $options['ai_model'] : 'gpt-4o-mini';
        printf('<input type="text" id="ai_model" name="leorickey_options[ai_model]" value="%s" class="regular-text" />',esc_attr($model));
        echo '<p class="description">'.esc_html__('OpenAI model name (default: gpt-4o-mini). If OpenAI ever retires this model, change it here — no code edit needed.','leorickey').'</p>';
    }
    public function api_temperature_callback() {
        $options=get_option('leorickey_options');
        $value = isset($options['api_temperature']) && $options['api_temperature'] !== '' ? (float)$options['api_temperature'] : 0.7;
        printf('<input type="number" step="0.1" min="0" max="2" name="leorickey_options[api_temperature]" value="%s" class="small-text" />', esc_attr($value));
    }
    public function api_max_tokens_callback() {
        $options=get_option('leorickey_options');
        $value = isset($options['api_max_tokens']) && $options['api_max_tokens'] !== '' ? (int)$options['api_max_tokens'] : 1500;
        printf('<input type="number" step="1" min="1" name="leorickey_options[api_max_tokens]" value="%s" class="small-text" />', esc_attr($value));
    }
    public function conversation_memory_enabled_callback() {
        $options=get_option('leorickey_options');
        $enabled = !isset($options['conversation_memory_enabled']) || $options['conversation_memory_enabled'] === 'yes' ? 'checked="checked"' : '';
        printf('<input type="checkbox" class="leorickey-toggle" name="leorickey_options[conversation_memory_enabled]" value="yes" %s />', $enabled);
    }
    public function streaming_enabled_callback() {
        $options=get_option('leorickey_options');
        $enabled = isset($options['streaming_enabled']) && $options['streaming_enabled'] === 'yes' ? 'checked="checked"' : '';
        printf('<input type="checkbox" class="leorickey-toggle" name="leorickey_options[streaming_enabled]" value="yes" %s />', $enabled);
    }
    public function typing_animation_enabled_callback() {
        $options=get_option('leorickey_options');
        $enabled = !isset($options['typing_animation_enabled']) || $options['typing_animation_enabled'] === 'yes' ? 'checked="checked"' : '';
        printf('<input type="checkbox" class="leorickey-toggle" name="leorickey_options[typing_animation_enabled]" value="yes" %s />', $enabled);
    }
    public function api_timeout_callback() {
        $options=get_option('leorickey_options');
        $value = isset($options['api_timeout']) && $options['api_timeout'] !== '' ? (int)$options['api_timeout'] : 30;
        printf('<input type="number" min="1" name="leorickey_options[api_timeout]" value="%s" class="small-text" /> seconds', esc_attr($value));
    }
    public function api_retry_count_callback() {
        $options=get_option('leorickey_options');
        $value = isset($options['api_retry_count']) && $options['api_retry_count'] !== '' ? (int)$options['api_retry_count'] : 1;
        printf('<input type="number" min="0" max="5" name="leorickey_options[api_retry_count]" value="%s" class="small-text" />', esc_attr($value));
    }
    public function debug_mode_callback() {
        $options=get_option('leorickey_options');
        $enabled = isset($options['debug_mode']) && $options['debug_mode'] === 'yes' ? 'checked="checked"' : '';
        printf('<input type="checkbox" class="leorickey-toggle" name="leorickey_options[debug_mode]" value="yes" %s />', $enabled);
        echo '<p class="description">'.esc_html__('Only visible to administrators - never shown to visitors.', 'leorickey').'</p>';
    }
    public function rate_limit_callback() {
        $options=get_option('leorickey_options');
        $max = isset($options['rate_limit_max']) && $options['rate_limit_max'] !== '' ? (int)$options['rate_limit_max'] : 20;
        $window = isset($options['rate_limit_window']) && $options['rate_limit_window'] !== '' ? (int)$options['rate_limit_window'] : 60;
        printf('<input type="number" min="0" name="leorickey_options[rate_limit_max]" value="%s" class="small-text" /> requests per ',esc_attr($max));
        printf('<input type="number" min="1" name="leorickey_options[rate_limit_window]" value="%s" class="small-text" /> seconds, per visitor.',esc_attr($window));
        echo '<p class="description">'.esc_html__('Blocks a single visitor/IP from sending too many messages too fast (protects your OpenAI bill). Set requests to 0 to disable.','leorickey').'</p>';
    }
    public function online_status_callback() {
        $options=get_option('leorickey_options');
        $text = isset($options['online_status_text']) && !empty($options['online_status_text']) ? $options['online_status_text'] : 'Online';
        printf('<input type="text" name="leorickey_options[online_status_text]" value="%s" class="regular-text" />',esc_attr($text));
        echo '<p class="description">'.esc_html__('Small text shown under the bot name in the chat header (e.g. "Online", "Usually replies in minutes").','leorickey').'</p>';
    }
    public function primary_color_callback() {
        $options=get_option('leorickey_options');
        $color = isset($options['primary_color']) && !empty($options['primary_color']) ? $options['primary_color'] : '#2563eb';
        printf('<input type="text" name="leorickey_options[primary_color]" value="%s" class="leorickey-color-picker" data-default-color="#2563eb" data-preview="primary_color" />',esc_attr($color));
        echo '<p class="description">'.esc_html__('Main color used for the launcher button, your bubble, and links (hex code, e.g. #2563eb).','leorickey').'</p>';
    }
    public function widget_position_callback() {
        $options=get_option('leorickey_options');
        $position = isset($options['widget_position']) && !empty($options['widget_position']) ? $options['widget_position'] : 'right';
        echo '<select name="leorickey_options[widget_position]">';
        printf('<option value="right"%s>%s</option>', selected($position,'right',false), esc_html__('Bottom right','leorickey'));
        printf('<option value="left"%s>%s</option>', selected($position,'left',false), esc_html__('Bottom left','leorickey'));
        echo '</select>';
    }
    public function user_bubble_text_color_callback() {
        $options=get_option('leorickey_options');
        $color = isset($options['user_bubble_text_color']) && !empty($options['user_bubble_text_color']) ? $options['user_bubble_text_color'] : '#ffffff';
        printf('<input type="text" name="leorickey_options[user_bubble_text_color]" value="%s" class="leorickey-color-picker" data-default-color="#ffffff" />',esc_attr($color));
        echo '<p class="description">'.esc_html__('Text color inside your (the visitor\'s) chat bubble - use a dark color if you pick a light Primary Color.','leorickey').'</p>';
    }
    public function header_bg_color_callback() {
        $options=get_option('leorickey_options');
        $color = isset($options['header_bg_color']) && !empty($options['header_bg_color']) ? $options['header_bg_color'] : '#ffffff';
        printf('<input type="text" name="leorickey_options[header_bg_color]" value="%s" class="leorickey-color-picker" data-default-color="#ffffff" data-preview="header_bg_color" />',esc_attr($color));
        echo '<p class="description">'.esc_html__('Background color of the chat header bar (default: white).','leorickey').'</p>';
    }
    public function bot_bubble_bg_color_callback() {
        $options=get_option('leorickey_options');
        $color = isset($options['bot_bubble_bg_color']) && !empty($options['bot_bubble_bg_color']) ? $options['bot_bubble_bg_color'] : '#ffffff';
        printf('<input type="text" name="leorickey_options[bot_bubble_bg_color]" value="%s" class="leorickey-color-picker" data-default-color="#ffffff" data-preview="bot_bubble_bg_color" />',esc_attr($color));
        echo '<p class="description">'.esc_html__('Background color of the bot\'s message bubbles (default: white).','leorickey').'</p>';
    }
    public function widget_corner_radius_callback() {
        $options=get_option('leorickey_options');
        $style = isset($options['widget_corner_radius']) && !empty($options['widget_corner_radius']) ? $options['widget_corner_radius'] : 'rounded';
        echo '<select name="leorickey_options[widget_corner_radius]">';
        printf('<option value="sharp"%s>%s</option>', selected($style,'sharp',false), esc_html__('Sharp corners','leorickey'));
        printf('<option value="rounded"%s>%s</option>', selected($style,'rounded',false), esc_html__('Rounded (default)','leorickey'));
        printf('<option value="very_rounded"%s>%s</option>', selected($style,'very_rounded',false), esc_html__('Very rounded','leorickey'));
        echo '</select>';
    }
    public function widget_shadow_callback() {
        $options=get_option('leorickey_options');
        $enabled = !isset($options['widget_shadow']) || $options['widget_shadow'] === 'yes' ? 'checked="checked"' : '';
        printf('<input type="checkbox" class="leorickey-toggle" name="leorickey_options[widget_shadow]" value="yes" %s />', $enabled);
    }
    public function theme_mode_callback() {
        $options = get_option('leorickey_options');
        $mode = isset($options['theme_mode']) && !empty($options['theme_mode']) ? $options['theme_mode'] : 'light';
        echo '<select name="leorickey_options[theme_mode]" class="leorickey-live-preview-input" data-preview="theme_mode">';
        printf('<option value="light"%s>%s</option>', selected($mode,'light',false), esc_html__('Light','leorickey'));
        printf('<option value="dark"%s>%s</option>', selected($mode,'dark',false), esc_html__('Dark','leorickey'));
        printf('<option value="auto"%s>%s</option>', selected($mode,'auto',false), esc_html__('Auto (match visitor\'s device)','leorickey'));
        echo '</select>';
    }
    public function live_preview_callback() {
        ?>
        <div class="leorickey-live-preview">
            <div class="leorickey-preview-window">
                <div class="leorickey-preview-header">
                    <span class="leorickey-preview-avatar"></span>
                    <div><b class="leorickey-preview-title"><?php _e('Bot Name', 'leorickey'); ?></b><br><small><?php _e('Online', 'leorickey'); ?></small></div>
                </div>
                <div class="leorickey-preview-body">
                    <div class="leorickey-preview-bubble leorickey-preview-bot"><?php _e('Hi! How can I help?', 'leorickey'); ?></div>
                    <div class="leorickey-preview-bubble leorickey-preview-user"><?php _e('Show me open jobs', 'leorickey'); ?></div>
                </div>
            </div>
            <p class="description"><?php _e('Updates live as you change colors above - no need to save first.', 'leorickey'); ?></p>
        </div>
        <?php
    }
    public function history_retention_callback() {
        $options=get_option('leorickey_options');
        $days = isset($options['history_retention_days']) && $options['history_retention_days'] !== '' ? (int)$options['history_retention_days'] : 180;
        printf('<input type="number" min="0" name="leorickey_options[history_retention_days]" value="%s" class="small-text" /> days',esc_attr($days));
        echo '<p class="description">'.esc_html__('How long to keep a returning user\'s conversation history so the chatbot can recognize them and continue where they left off. Set to 0 to keep forever (not recommended for privacy).','leorickey').'</p>';
    }

    public function phone_number_callback(){
        $options=get_option('leorickey_options');
        printf('<input type="text" id="phone_number" name="leorickey_options[phone_number]" value="%s" class="regular-text" />',isset($options['phone_number']) ? esc_attr($options['phone_number']) : '');
    }
    public function email_address_callback(){
        $options=get_option('leorickey_options');
        printf('<input type="email" id="email_address" name="leorickey_options[email_address]" value="%s" class="regular-text" />',isset($options['email_address']) ? esc_attr($options['email_address']) : '');
    }
    public function whatsapp_number_callback(){
        $options=get_option('leorickey_options');
        printf('<input type="text" id="whatsapp_number" name="leorickey_options[whatsapp_number]" value="%s" class="regular-text" />',isset($options['whatsapp_number']) ? esc_attr($options['whatsapp_number']) : '');
    }
    public function human_chat_provider_callback() {
        $options=get_option('leorickey_options');
        $provider = isset($options['human_chat_provider']) && !empty($options['human_chat_provider']) ? $options['human_chat_provider'] : 'whatsapp';
        echo '<select name="leorickey_options[human_chat_provider]">';
        foreach (['whatsapp' => 'WhatsApp', 'messenger' => 'Messenger', 'tawkto' => 'Tawk.to', 'custom' => __('Custom URL', 'leorickey')] as $val => $label) {
            printf('<option value="%s"%s>%s</option>', esc_attr($val), selected($provider, $val, false), esc_html($label));
        }
        echo '</select>';
    }
    public function human_chat_custom_url_callback() {
        $options=get_option('leorickey_options');
        printf('<input type="url" name="leorickey_options[human_chat_custom_url]" value="%s" class="regular-text" placeholder="https://..." />',isset($options['human_chat_custom_url']) ? esc_attr($options['human_chat_custom_url']) : '');
        echo '<p class="description">'.esc_html__('Only used when Primary Provider above is set to "Custom URL".', 'leorickey').'</p>';
    }
    public function social_links_callback(){
        $options=get_option('leorickey_options');
		$arr_name='social_links';
		$socialFields=isset($options[$arr_name]) ? $options[$arr_name] : [];
		$fields=range(0,4);
		echo '<div id="social-links-repeater"><div class="repeater-items">';
		foreach ($fields as $index) {
			$field_name=isset($socialFields[$index]['name']) ? esc_attr($socialFields[$index]['name']) : '';
			$icon=isset($socialFields[$index]['icon_class']) ? esc_attr($socialFields[$index]['icon_class']) : '';
			$url=isset($socialFields[$index]['url']) ? esc_url($socialFields[$index]['url']) : '';
			printf('<div class="repeater-item">
			<input type="text"name="leorickey_options[%2$s][%1$d][name]"placeholder="%6$s"value="%3$s"class="regular-text" />
			<input type="text"name="leorickey_options[%2$s][%1$d][icon_class]"placeholder="%7$s"value="%4$s"class="regular-text" />
			<input type="url"name="leorickey_options[%2$s][%1$d][url]"placeholder="%8$s"value="%5$s"class="regular-text" /></div>',
			$index,esc_attr($arr_name),$field_name,$icon,$url,__('Social network name...','leorickey'),__('Place icon class...','leorickey'),__('https://...','leorickey'));
		}
		echo '</div></div>';
    }
    public function chatbox_agent_picture_callback() {
        $options=get_option('leorickey_options');
        printf('<input type="url" id="agent_image" name="leorickey_options[agent_image]" value="%s" class="regular-text" />',isset($options['agent_image']) ? esc_attr($options['agent_image']) : '');
    }

    public function chatbox_chatbot_picture_callback() {
        $options = get_option('leorickey_options');
        $use_demo_icon = isset($options['use_demo_chatbot_icon']) && $options['use_demo_chatbot_icon'] === 'yes';

        if (!$use_demo_icon) {
            printf('<input type="url" id="chatbot_image" name="leorickey_options[chatbot_image]" value="%s" class="regular-text" />',isset($options['chatbot_image']) ? esc_attr($options['chatbot_image']) : '');
            echo '<p class="description">'.esc_html__('Enter the URL for your custom chatbot image.','leorickey').'</p>';
        } else {
            echo '<p class="description">'.esc_html__('Demo icon is in use. Uncheck "Use Demo Chatbot Icon" to enable custom image URL.','leorickey').'</p>';
        }
    }

    public function use_demo_chatbot_icon_callback() {
        $options = get_option('leorickey_options');
        $use_demo_icon = isset($options['use_demo_chatbot_icon']) && $options['use_demo_chatbot_icon'] === 'yes' ? 'checked="checked"' : '';
        printf('<input type="checkbox" class="leorickey-toggle" id="use_demo_chatbot_icon" name="leorickey_options[use_demo_chatbot_icon]" value="yes" %s />', $use_demo_icon);
        echo '<p class="description">'.esc_html__('Check this box to use a predefined demo icon as the chatbot image. If checked, the custom image URL above will be ignored.','leorickey').'</p>';
    }

    public function chatbox_main_header_title_callback(){
        $options=get_option('leorickey_options');
        printf('<input type="text" id="chatbox_main_header_title" name="leorickey_options[chatbox_main_header_title]" value="%s" class="regular-text" />',isset($options['chatbox_main_header_title']) ? esc_attr($options['chatbox_main_header_title']) : '');
    }
    public function welcome_message_callback(){
        $options=get_option('leorickey_options');
        $value = isset($options['welcome_message']) ? $options['welcome_message'] : '';
        printf('<textarea name="leorickey_options[welcome_message]" rows="2" class="large-text" placeholder="%s">%s</textarea>', esc_attr__("Hi! I'm your AI assistant. How can I help you today?", 'leorickey'), esc_textarea($value));
    }
    public function welcome_message_below_callback(){
        $options=get_option('leorickey_options');
        $value = isset($options['welcome_message_below']) ? $options['welcome_message_below'] : '';
        printf('<input type="text" name="leorickey_options[welcome_message_below]" value="%s" class="regular-text" placeholder="%s" />', esc_attr($value), esc_attr__('Choose what you need help with:', 'leorickey'));
    }
    public function chatbox_chat_apper($arr_name){
        $options=get_option('leorickey_options');
        $chat_ai=isset($options[$arr_name]) ? $options[$arr_name] : array();
        $txt='text';
        $enb='enable';
        $btnValue=isset($chat_ai[$txt]) ? esc_attr($chat_ai[$txt]) : '';
        $enable =isset($chat_ai[$enb]) && $chat_ai[$enb] === 'yes' ? 'checked="checked"' : '';
        printf('<div class="leorickey-ai-back-cols"><div class="has-col col-1"><input type="text" id="chat_action_%1$s"name="leorickey_options[%2$s][%1$s]" value="%3$s" class="regular-text" /></div><div class="has-col col-2"><input type="checkbox" class="leorickey-toggle" id="chat_with_ai_enable" name="leorickey_options[%2$s][%4$s]" value="yes" %5$s /><label>%6$s</label></div></div>',esc_attr($txt),esc_attr($arr_name),$btnValue,esc_attr($enb),$enable,__('Enable ?', 'leorickey') );
    }
    public function chatbox_chat_with_ai_callback(){
        $this->chatbox_chat_apper('chat_with_ai');
    }
    public function chatbox_find_jobs_callback(){
        $this->chatbox_chat_apper('find_jobs');
    }
    public function chatbox_cv_callback(){
        $this->chatbox_chat_apper('cv_analysis');
    }
    public function chatbox_interview_with_ai_callback(){
        $this->chatbox_chat_apper('interview_with_ai');
    }
    public function chatbox_chat_welcome_message_callback(){
        $options=get_option('leorickey_options');
        printf('<input type="text" id="chat_welcome_message" name="leorickey_options[chat_welcome_message]" value="%s" class="regular-text" />',isset($options['chat_welcome_message']) ? esc_attr($options['chat_welcome_message']) : '');
    }
    public function jobs_welcome_message_callback(){
        $options=get_option('leorickey_options');
        printf('<input type="text" id="jobs_welcome_message" name="leorickey_options[jobs_welcome_message]" value="%s" class="regular-text" />',isset($options['jobs_welcome_message']) ? esc_attr($options['jobs_welcome_message']) : '');
    }

    public function cv_welcome_message_callback(){
         $options=get_option('leorickey_options');
        printf('<input type="text" id="cv_welcome_message" name="leorickey_options[cv_welcome_message]" value="%s" class="regular-text" />',isset($options['cv_welcome_message']) ? esc_attr($options['cv_welcome_message']) : '');
    }
    public function interview_welcome_message_callback(){
        $options=get_option('leorickey_options');
        printf('<input type="text" id="interview_welcome_message" name="leorickey_options[interview_welcome_message]" value="%s" class="regular-text" />',isset($options['interview_welcome_message']) ? esc_attr( $options['interview_welcome_message']) : '');
    }

    public function chatbox_extra_fields_callback() {
        $options=get_option('leorickey_options');
        $arr_name='extra_fields';
        $extraFields=isset($options[$arr_name]) ? $options[$arr_name] : array();
        $all_keys = ['ef_1','ef_2','ef_3','ef_4','ef_5'];

        // Show only rows that already have content, plus exactly one
        // empty row at the end for adding a new link - not five blank
        // rows every time, which made this setting feel cluttered.
        $keys_to_show = [];
        foreach ($all_keys as $key) {
            if (!empty($extraFields[$key]['text']) || !empty($extraFields[$key]['url'])) { $keys_to_show[] = $key; }
        }
        foreach ($all_keys as $key) {
            if (!in_array($key, $keys_to_show, true)) { $keys_to_show[] = $key; break; }
        }

        echo '<div class="leorickey-extra-fields-list">';
        foreach ($keys_to_show as $key) {
            $field_value=isset($extraFields[$key]['text']) ? esc_attr($extraFields[$key]['text']) : '';
            $url_value=isset($extraFields[$key]['url']) ? esc_url($extraFields[$key]['url']) : '';
            $enable=isset($extraFields[$key]['enable']) && $extraFields[$key]['enable'] === 'yes' ? 'checked="checked"' : '';
            printf('<div class="leorickey-ai-back-cols"><div class="has-col col-1"><input type="text" placeholder="%3$s" name="leorickey_options[%1$s][%2$s][text]" value="%4$s" class="regular-text" /></div><div class="has-col col-2"><input type="url" placeholder="%6$s" name="leorickey_options[%1$s][%2$s][url]" value="%5$s" class="regular-text" /></div><div class="has-col col-3"><input type="checkbox" class="leorickey-toggle" name="leorickey_options[%1$s][%2$s][enable]" value="yes" %7$s /><label>%8$s</label></div></div>',
                esc_attr($arr_name), esc_attr($key), __('Link text (e.g. Book a Call)','leorickey'), $field_value, $url_value, __('https://...','leorickey'), $enable, __('Enable?','leorickey'));
        }
        echo '</div>';
        echo '<p class="description">' . esc_html__('Extra clickable links shown in the chat - e.g. a booking page or brochure. Fill one in and Save to get another empty slot.', 'leorickey') . '</p>';
    }
    public function chatbox_chat_expire_callback(){
        $options=get_option('leorickey_options');
        printf('<input type="number" id="chat_expire" name="leorickey_options[chat_expire]" value="%s" class="regular-text" />',isset($options['chat_expire']) ? esc_attr($options['chat_expire']) : '');
    }
    public function suggested_questions_callback() {
        $options = get_option('leorickey_options');
        $value = isset($options['suggested_questions']) ? $options['suggested_questions'] : '';
        printf('<textarea name="leorickey_options[suggested_questions]" rows="4" class="large-text" placeholder="%s">%s</textarea>',
            esc_attr__("What jobs are available?\nHow do I get my CV reviewed?", 'leorickey'),
            esc_textarea($value)
        );
    }
    public function business_hours_enabled_callback() {
        $options = get_option('leorickey_options');
        $enabled = isset($options['business_hours_enabled']) && $options['business_hours_enabled'] === 'yes' ? 'checked="checked"' : '';
        printf('<input type="checkbox" class="leorickey-toggle" id="business_hours_enabled" name="leorickey_options[business_hours_enabled]" value="yes" %s />', $enabled);
    }
    public function business_hours_range_callback() {
        $options = get_option('leorickey_options');
        $start = isset($options['business_hours_start']) && !empty($options['business_hours_start']) ? $options['business_hours_start'] : '09:00';
        $end = isset($options['business_hours_end']) && !empty($options['business_hours_end']) ? $options['business_hours_end'] : '17:00';
        printf('<input type="time" name="leorickey_options[business_hours_start]" value="%s" /> to <input type="time" name="leorickey_options[business_hours_end]" value="%s" />', esc_attr($start), esc_attr($end));
        echo '<p class="description">' . sprintf(esc_html__('Uses your site\'s timezone setting (currently %s).', 'leorickey'), esc_html(wp_timezone_string())) . '</p>';
    }
    public function business_hours_days_callback() {
        $options = get_option('leorickey_options');
        $active_days = isset($options['business_hours_days']) && is_array($options['business_hours_days']) ? $options['business_hours_days'] : ['1','2','3','4','5'];
        $days = ['1' => 'Mon', '2' => 'Tue', '3' => 'Wed', '4' => 'Thu', '5' => 'Fri', '6' => 'Sat', '0' => 'Sun'];
        foreach ($days as $val => $label) {
            $checked = in_array($val, $active_days, true) ? 'checked="checked"' : '';
            printf('<label style="margin-right:10px;"><input type="checkbox" name="leorickey_options[business_hours_days][]" value="%s" %s /> %s</label>', esc_attr($val), $checked, esc_html__($label, 'leorickey'));
        }
    }
    public function offline_message_callback() {
        $options = get_option('leorickey_options');
        $value = isset($options['offline_message']) && !empty($options['offline_message']) ? $options['offline_message'] : "We're currently offline, but I can still help answer questions! For anything urgent, leave your details and we'll get back to you as soon as we're back.";
        printf('<textarea name="leorickey_options[offline_message]" rows="2" class="large-text">%s</textarea>', esc_textarea($value));
    }
    public function human_handoff_email_callback() {
        $options = get_option('leorickey_options');
        $value = isset($options['human_handoff_email']) ? $options['human_handoff_email'] : '';
        printf('<input type="email" name="leorickey_options[human_handoff_email]" value="%s" class="regular-text" placeholder="%s" />', esc_attr($value), esc_attr(get_option('admin_email')));
    }

    // ===== Home Screen callbacks =====
    public function home_banner_bg_image_callback() {
        $options=get_option('leorickey_options');
        printf('<input type="url" name="leorickey_options[home_banner_bg_image]" value="%s" class="regular-text" placeholder="https://..." />', isset($options['home_banner_bg_image']) ? esc_attr($options['home_banner_bg_image']) : '');
    }
    public function home_banner_overlay_callback() {
        $options=get_option('leorickey_options');
        $enabled = !isset($options['home_banner_overlay']) || $options['home_banner_overlay'] === 'yes' ? 'checked="checked"' : '';
        printf('<input type="checkbox" class="leorickey-toggle" name="leorickey_options[home_banner_overlay]" value="yes" %s />', $enabled);
    }
    public function home_banner_title_callback() {
        $options=get_option('leorickey_options');
        printf('<input type="text" name="leorickey_options[home_banner_title]" value="%s" class="regular-text" placeholder="%s" />', isset($options['home_banner_title']) ? esc_attr($options['home_banner_title']) : '', esc_attr__('How can we help you today?', 'leorickey'));
    }
    public function home_banner_description_callback() {
        $options=get_option('leorickey_options');
        printf('<input type="text" name="leorickey_options[home_banner_description]" value="%s" class="regular-text" />', isset($options['home_banner_description']) ? esc_attr($options['home_banner_description']) : '');
    }
    public function home_banner_text_color_callback() {
        $options=get_option('leorickey_options');
        $color = isset($options['home_banner_text_color']) && !empty($options['home_banner_text_color']) ? $options['home_banner_text_color'] : '#ffffff';
        printf('<input type="text" name="leorickey_options[home_banner_text_color]" value="%s" class="leorickey-color-picker" data-default-color="#ffffff" />', esc_attr($color));
    }
    public function home_banner_bg_color_callback() {
        $options=get_option('leorickey_options');
        $color = isset($options['home_banner_bg_color']) && !empty($options['home_banner_bg_color']) ? $options['home_banner_bg_color'] : '#4f46e5';
        printf('<input type="text" name="leorickey_options[home_banner_bg_color]" value="%s" class="leorickey-color-picker" data-default-color="#4f46e5" />', esc_attr($color));
    }
    /**
     * One generic renderer shared by all three Home Screen cards -
     * matches the existing chatbox_chat_apper() pattern of one helper
     * feeding several near-identical fields, so the markup/behavior for
     * "enable + title + description + icon" only exists in one place.
     */
    private function home_card_field($key, $default_title) {
        $options=get_option('leorickey_options');
        $card = isset($options[$key]) && is_array($options[$key]) ? $options[$key] : array();
        $enable = isset($card['enable']) && $card['enable'] === 'yes' ? 'checked="checked"' : (isset($card['enable']) ? '' : 'checked="checked"');
        $title = isset($card['title']) ? esc_attr($card['title']) : '';
        $description = isset($card['description']) ? esc_attr($card['description']) : '';
        $icon = isset($card['icon']) ? esc_attr($card['icon']) : '';
        printf('<div class="leorickey-ai-back-cols" style="flex-wrap:wrap;">');
        printf('<div class="has-col col-2"><input type="checkbox" class="leorickey-toggle" name="leorickey_options[%1$s][enable]" value="yes" %2$s /><label>%3$s</label></div>', esc_attr($key), $enable, esc_html__('Enable?', 'leorickey'));
        printf('<div class="has-col col-1"><input type="text" name="leorickey_options[%1$s][title]" value="%2$s" placeholder="%3$s" class="regular-text" /></div>', esc_attr($key), $title, esc_attr($default_title));
        echo '</div>';
        printf('<input type="text" name="leorickey_options[%1$s][description]" value="%2$s" placeholder="%3$s" class="regular-text" style="margin-top:8px;" />', esc_attr($key), $description, esc_attr__('Short description...', 'leorickey'));
        printf('<input type="text" name="leorickey_options[%1$s][icon]" value="%2$s" placeholder="%3$s" class="regular-text" style="margin-top:8px;" />', esc_attr($key), $icon, esc_attr__('Dashicon class, e.g. dashicons-format-chat', 'leorickey'));
    }
    public function home_card_chat_callback() { $this->home_card_field('home_card_chat', __('Chat with AI', 'leorickey')); }
    public function home_card_help_center_callback() { $this->home_card_field('home_card_help_center', __('Help Center', 'leorickey')); }
    public function home_card_live_chat_callback() { $this->home_card_field('home_card_live_chat', __('Live Chat', 'leorickey')); }

    // ===== Knowledge Base callback =====
    public function kb_help_center_enabled_callback() {
        $options=get_option('leorickey_options');
        $enabled = isset($options['kb_help_center_enabled']) && $options['kb_help_center_enabled'] === 'yes' ? 'checked="checked"' : '';
        printf('<input type="checkbox" class="leorickey-toggle" name="leorickey_options[kb_help_center_enabled]" value="yes" %s />', $enabled);
        echo '<p class="description">'.esc_html__('Article management is not yet available in this version - this only reserves the setting for when it is.', 'leorickey').'</p>';
    }

    // ===== Error Logs callback =====
    public function error_log_retention_callback() {
        $options=get_option('leorickey_options');
        $days = isset($options['error_log_retention_days']) && $options['error_log_retention_days'] !== '' ? (int)$options['error_log_retention_days'] : 30;
        printf('<input type="number" min="0" name="leorickey_options[error_log_retention_days]" value="%s" class="small-text" /> days', esc_attr($days));
    }

    public function sanitize($input){
        $existing=get_option('leorickey_options');
        if(!is_array($existing)){$existing=array();}
        $new_input=$existing;
        if(!is_array($input)){$input=array();}

        // Every field below only overwrites its stored value when that
        // field is actually present in $input - required now that each
        // admin page posts its own separate form (previously all fields
        // from every tab were posted together in one giant form, so this
        // distinction never mattered). Without this guard, saving one
        // page (e.g. Chat Widget) would silently wipe out every other
        // page's settings (e.g. the API key) because they'd be absent
        // from that particular POST.
        $has = function($key) use ($input) { return array_key_exists($key, $input); };

        $new_input['api_key']=$has('api_key') ? sanitize_text_field($input['api_key']) : ($existing['api_key'] ?? '');
        $new_input['ai_model']=$has('ai_model') && !empty(trim($input['ai_model'])) ? sanitize_text_field($input['ai_model']) : ($existing['ai_model'] ?? 'gpt-4o-mini');
        $new_input['api_temperature']=$has('api_temperature') && $input['api_temperature'] !== '' ? max(0,min(2,(float)$input['api_temperature'])) : ($existing['api_temperature'] ?? 0.7);
        $new_input['api_max_tokens']=$has('api_max_tokens') && $input['api_max_tokens'] !== '' ? max(1,(int)$input['api_max_tokens']) : ($existing['api_max_tokens'] ?? 1500);
        $new_input['conversation_memory_enabled']=$has('conversation_memory_enabled') ? 'yes' : ($has('history_retention_days') || $has('api_temperature') ? 'no' : ($existing['conversation_memory_enabled'] ?? 'yes'));
        $new_input['streaming_enabled']=$has('streaming_enabled') ? 'yes' : ($has('api_temperature') ? 'no' : ($existing['streaming_enabled'] ?? 'no'));
        $new_input['typing_animation_enabled']=$has('typing_animation_enabled') ? 'yes' : ($has('api_temperature') ? 'no' : ($existing['typing_animation_enabled'] ?? 'yes'));
        $new_input['api_timeout']=$has('api_timeout') && $input['api_timeout'] !== '' ? max(1,(int)$input['api_timeout']) : ($existing['api_timeout'] ?? 30);
        $new_input['api_retry_count']=$has('api_retry_count') && $input['api_retry_count'] !== '' ? max(0,(int)$input['api_retry_count']) : ($existing['api_retry_count'] ?? 1);
        $new_input['debug_mode']=$has('debug_mode') ? 'yes' : ($has('rate_limit_max') ? 'no' : ($existing['debug_mode'] ?? 'no'));
        $new_input['rate_limit_max']=$has('rate_limit_max') && $input['rate_limit_max'] !== '' ? max(0,(int)$input['rate_limit_max']) : ($existing['rate_limit_max'] ?? 20);
        $new_input['rate_limit_window']=$has('rate_limit_window') && $input['rate_limit_window'] !== '' ? max(1,(int)$input['rate_limit_window']) : ($existing['rate_limit_window'] ?? 60);
        $new_input['history_retention_days']=$has('history_retention_days') && $input['history_retention_days'] !== '' ? max(0,(int)$input['history_retention_days']) : ($existing['history_retention_days'] ?? 180);
        $new_input['online_status_text']=$has('online_status_text') && !empty(trim($input['online_status_text'])) ? sanitize_text_field($input['online_status_text']) : ($existing['online_status_text'] ?? 'Online');
        $new_input['primary_color']=$has('primary_color') && preg_match('/^#[0-9a-fA-F]{6}$/',$input['primary_color']) ? sanitize_text_field($input['primary_color']) : ($existing['primary_color'] ?? '#2563eb');
        $new_input['widget_position']=$has('widget_position') ? ($input['widget_position']==='left' ? 'left' : 'right') : ($existing['widget_position'] ?? 'right');
        $new_input['user_bubble_text_color']=$has('user_bubble_text_color') && preg_match('/^#[0-9a-fA-F]{6}$/',$input['user_bubble_text_color']) ? sanitize_text_field($input['user_bubble_text_color']) : ($existing['user_bubble_text_color'] ?? '#ffffff');
        $new_input['header_bg_color']=$has('header_bg_color') && preg_match('/^#[0-9a-fA-F]{6}$/',$input['header_bg_color']) ? sanitize_text_field($input['header_bg_color']) : ($existing['header_bg_color'] ?? '#ffffff');
        $new_input['bot_bubble_bg_color']=$has('bot_bubble_bg_color') && preg_match('/^#[0-9a-fA-F]{6}$/',$input['bot_bubble_bg_color']) ? sanitize_text_field($input['bot_bubble_bg_color']) : ($existing['bot_bubble_bg_color'] ?? '#ffffff');
        $new_input['widget_corner_radius']=$has('widget_corner_radius') && in_array($input['widget_corner_radius'],['sharp','rounded','very_rounded'],true) ? $input['widget_corner_radius'] : ($existing['widget_corner_radius'] ?? 'rounded');
        $new_input['widget_shadow']=$has('widget_shadow') ? 'yes' : ($has('widget_corner_radius') ? 'no' : ($existing['widget_shadow'] ?? 'yes'));
        $new_input['suggested_questions']=$has('suggested_questions') ? sanitize_textarea_field($input['suggested_questions']) : ($existing['suggested_questions'] ?? '');
        $new_input['business_hours_enabled']=$has('business_hours_enabled') ? ($input['business_hours_enabled']==='yes' ? 'yes' : 'no') : ($has('offline_message') ? 'no' : ($existing['business_hours_enabled'] ?? 'no'));
        $new_input['business_hours_start']=$has('business_hours_start') && preg_match('/^\d{2}:\d{2}$/',$input['business_hours_start']) ? $input['business_hours_start'] : ($existing['business_hours_start'] ?? '09:00');
        $new_input['business_hours_end']=$has('business_hours_end') && preg_match('/^\d{2}:\d{2}$/',$input['business_hours_end']) ? $input['business_hours_end'] : ($existing['business_hours_end'] ?? '17:00');
        $new_input['business_hours_days']=$has('business_hours_days') && is_array($input['business_hours_days']) ? array_map('sanitize_text_field', $input['business_hours_days']) : ($has('offline_message') ? [] : ($existing['business_hours_days'] ?? ['1','2','3','4','5']));
        $new_input['offline_message']=$has('offline_message') ? sanitize_textarea_field($input['offline_message']) : ($existing['offline_message'] ?? '');
        $new_input['human_handoff_email']=$has('human_handoff_email') ? (is_email($input['human_handoff_email']) ? sanitize_email($input['human_handoff_email']) : '') : ($existing['human_handoff_email'] ?? '');
        $new_input['human_chat_provider']=$has('human_chat_provider') && in_array($input['human_chat_provider'],['whatsapp','messenger','tawkto','custom'],true) ? $input['human_chat_provider'] : ($existing['human_chat_provider'] ?? 'whatsapp');
        $new_input['human_chat_custom_url']=$has('human_chat_custom_url') ? esc_url_raw($input['human_chat_custom_url']) : ($existing['human_chat_custom_url'] ?? '');
        $new_input['theme_mode']=$has('theme_mode') && in_array($input['theme_mode'],['light','dark','auto'],true) ? $input['theme_mode'] : ($existing['theme_mode'] ?? 'light');
        $new_input['phone_number']=$has('phone_number') ? sanitize_text_field($input['phone_number']) : ($existing['phone_number'] ?? '');
        $new_input['email_address']=$has('email_address') ? sanitize_email($input['email_address']) : ($existing['email_address'] ?? '');
        $new_input['whatsapp_number']=$has('whatsapp_number') ? sanitize_text_field($input['whatsapp_number']) : ($existing['whatsapp_number'] ?? '');
        $new_input['social_links']=$has('social_links') ? $this->process_social_links($input) : ($existing['social_links'] ?? []);
        $new_input['agent_image']=$has('agent_image') ? esc_url_raw($input['agent_image']) : ($existing['agent_image'] ?? '');
        $new_input['chatbot_image']=$has('chatbot_image') ? esc_url_raw($input['chatbot_image']) : ($existing['chatbot_image'] ?? '');
        $new_input['use_demo_chatbot_icon']=$has('use_demo_chatbot_icon') ? sanitize_text_field($input['use_demo_chatbot_icon']) : ($has('chatbox_main_header_title') ? '' : ($existing['use_demo_chatbot_icon'] ?? ''));
        $new_input['chatbox_main_header_title']=$has('chatbox_main_header_title') ? sanitize_text_field($input['chatbox_main_header_title']) : ($existing['chatbox_main_header_title'] ?? '');
        $new_input['welcome_message']=$has('welcome_message') ? sanitize_textarea_field($input['welcome_message']) : ($existing['welcome_message'] ?? '');
        $new_input['welcome_message_below']=$has('welcome_message_below') ? sanitize_text_field($input['welcome_message_below']) : ($existing['welcome_message_below'] ?? '');
        $new_input['chat_with_ai']=$has('chat_with_ai') ? $this->process_chatbox_apper_field($input,'chat_with_ai') : ($existing['chat_with_ai'] ?? []);
        $new_input['find_jobs']=$has('find_jobs') ? $this->process_chatbox_apper_field($input,'find_jobs') : ($existing['find_jobs'] ?? []);
        $new_input['cv_analysis']=$has('cv_analysis') ? $this->process_chatbox_apper_field($input,'cv_analysis') : ($existing['cv_analysis'] ?? []);
        $new_input['interview_with_ai']=$has('interview_with_ai') ? $this->process_chatbox_apper_field($input,'interview_with_ai') : ($existing['interview_with_ai'] ?? []);
        $new_input['chat_welcome_message']=$has('chat_welcome_message') ? sanitize_text_field($input['chat_welcome_message']) : ($existing['chat_welcome_message'] ?? '');
        $new_input['jobs_welcome_message']=$has('jobs_welcome_message') ? sanitize_text_field($input['jobs_welcome_message']) : ($existing['jobs_welcome_message'] ?? '');
        $new_input['cv_welcome_message']=$has('cv_welcome_message') ? sanitize_text_field($input['cv_welcome_message']) : ($existing['cv_welcome_message'] ?? '');
        $new_input['interview_welcome_message']=$has('interview_welcome_message') ? sanitize_text_field($input['interview_welcome_message']) : ($existing['interview_welcome_message'] ?? '');
        $new_input['extra_fields']=$has('extra_fields') ? $this->process_chatbox_extra_fields($input) : ($existing['extra_fields'] ?? []);
        $new_input['chat_expire']=$has('chat_expire') ? absint($input['chat_expire']) : ($existing['chat_expire'] ?? '');

        $new_input['home_banner_bg_image']=$has('home_banner_bg_image') ? esc_url_raw($input['home_banner_bg_image']) : ($existing['home_banner_bg_image'] ?? '');
        $new_input['home_banner_overlay']=$has('home_banner_overlay') ? 'yes' : ($has('home_banner_title') ? 'no' : ($existing['home_banner_overlay'] ?? 'yes'));
        $new_input['home_banner_title']=$has('home_banner_title') ? sanitize_text_field($input['home_banner_title']) : ($existing['home_banner_title'] ?? '');
        $new_input['home_banner_description']=$has('home_banner_description') ? sanitize_text_field($input['home_banner_description']) : ($existing['home_banner_description'] ?? '');
        $new_input['home_banner_text_color']=$has('home_banner_text_color') && preg_match('/^#[0-9a-fA-F]{6}$/',$input['home_banner_text_color']) ? sanitize_text_field($input['home_banner_text_color']) : ($existing['home_banner_text_color'] ?? '#ffffff');
        $new_input['home_banner_bg_color']=$has('home_banner_bg_color') && preg_match('/^#[0-9a-fA-F]{6}$/',$input['home_banner_bg_color']) ? sanitize_text_field($input['home_banner_bg_color']) : ($existing['home_banner_bg_color'] ?? '#4f46e5');
        $new_input['home_card_chat']=$has('home_card_chat') ? $this->process_home_card($input,'home_card_chat') : ($existing['home_card_chat'] ?? []);
        $new_input['home_card_help_center']=$has('home_card_help_center') ? $this->process_home_card($input,'home_card_help_center') : ($existing['home_card_help_center'] ?? []);
        $new_input['home_card_live_chat']=$has('home_card_live_chat') ? $this->process_home_card($input,'home_card_live_chat') : ($existing['home_card_live_chat'] ?? []);

        $new_input['kb_help_center_enabled']=$has('kb_form_marker') ? ($has('kb_help_center_enabled') ? 'yes' : 'no') : ($existing['kb_help_center_enabled'] ?? 'no');
        $new_input['error_log_retention_days']=$has('error_log_retention_days') && $input['error_log_retention_days'] !== '' ? max(0,(int)$input['error_log_retention_days']) : ($existing['error_log_retention_days'] ?? 30);

        // Form destination email
        if ($has('form_destination_email') && !empty($input['form_destination_email'])) {
            $email = sanitize_email($input['form_destination_email']);
            if (is_email($email)) {
                $new_input['form_destination_email'] = $email;
            } else {
                add_settings_error('leorickey_options', 'invalid_form_email', __('Invalid form destination email address. Please enter a valid email.', 'leorickey'), 'error');
                $new_input['form_destination_email'] = $existing['form_destination_email'] ?? '';
            }
        } elseif ($has('form_destination_email')) {
            $new_input['form_destination_email'] = '';
        } else {
            $new_input['form_destination_email'] = $existing['form_destination_email'] ?? '';
        }

        if(!get_settings_errors()){add_settings_error('leorickey_options','settings_updated',__( 'Settings saved successfully.','leorickey'),'updated');}
        return $new_input;
    }
    private function process_social_links($input){
        $sanitized_links=[];
        if(isset($input['social_links']) && is_array($input['social_links'])){
        foreach($input['social_links'] as $link){
        $sanitized_link=[];
        if(isset($link['name'])){$sanitized_link['name']=sanitize_text_field( $link['name'] );}
        if(isset($link['icon_class'])){$sanitized_link['icon_class']=sanitize_text_field( $link['icon_class']);}
        if(isset( $link['url'])){$sanitized_link['url'] =esc_url_raw($link['url']);}
        $sanitized_links[]=$sanitized_link;}}
        return $sanitized_links;
    }
    private function process_chatbox_apper_field($input,$field_name){
        $processed_field=[];
        if(isset($input[$field_name]) && is_array($input[$field_name])){
        if(isset( $input[$field_name]['text'] )){$processed_field['text']=sanitize_text_field($input[$field_name]['text']);}
        if(isset( $input[$field_name]['enable'])){$processed_field['enable']=sanitize_text_field($input[$field_name]['enable']);}}
        return $processed_field;
    }
    private function process_chatbox_extra_fields($input){
        $sanitized_extra_fields=[];
        if(isset($input['extra_fields']) && is_array($input['extra_fields'])){
        foreach($input['extra_fields'] as $key => $field){
        $sanitized_field = [];
        if(isset($field['text'])){$sanitized_field['text']=sanitize_text_field($field['text']);}
        if(isset($field['url'])){$sanitized_field['url']=esc_url_raw($field['url']);}
        if(isset($field['enable'])){$sanitized_field['enable']=sanitize_text_field( $field['enable']);}
        $sanitized_extra_fields[$key] = $sanitized_field;}}
        return $sanitized_extra_fields;
    }
    private function process_home_card($input, $field_name) {
        $processed = [];
        if (isset($input[$field_name]) && is_array($input[$field_name])) {
            $processed['enable'] = isset($input[$field_name]['enable']) ? sanitize_text_field($input[$field_name]['enable']) : 'no';
            if (isset($input[$field_name]['title'])) { $processed['title'] = sanitize_text_field($input[$field_name]['title']); }
            if (isset($input[$field_name]['description'])) { $processed['description'] = sanitize_text_field($input[$field_name]['description']); }
            if (isset($input[$field_name]['icon'])) { $processed['icon'] = sanitize_text_field($input[$field_name]['icon']); }
        }
        return $processed;
    }

    // Form Integration Callbacks
    public function forms_section_callback() {
        echo '<p>' . __('Configure form integration settings. The chatbot will be able to help users fill out forms on your website.', 'leorickey') . '</p>';
    }

    public function form_destination_email_callback() {
        $options = get_option('leorickey_options');
        $email = isset($options['form_destination_email']) ? esc_attr($options['form_destination_email']) : '';
        printf('<input type="email" id="form_destination_email" name="leorickey_options[form_destination_email]" value="%s" class="regular-text" required />', $email);
        echo '<p class="description">' . __('All form submissions through the chatbot will be sent to this email address. Make sure this is a valid email address.', 'leorickey') . '</p>';

        // Show current status
        if (!empty($email)) {
            echo '<p class="description" style="color: green;"><strong>✅ Email configured:</strong> ' . esc_html($email) . '</p>';
        } else {
            echo '<p class="description" style="color: red;"><strong>⚠️ Email not configured.</strong> Form submissions will not work until you set this.</p>';
        }
    }

    public function forms_list_callback() {
        echo '<div id="forms-list-container">';
        echo '<p>' . __('Detected forms on your website - toggle which ones the chatbot should treat as active for assisted submission:', 'leorickey') . '</p>';

        // Get forms from scanner
        $form_scanner = new Leorickey_Form_Scanner();
        $forms = $form_scanner->get_all_forms();

        if (empty($forms)) {
            echo '<p><em>' . __('No forms detected. Click "Scan Forms" to search for forms on your website.', 'leorickey') . '</em></p>';
        } else {
            echo '<table class="widefat fixed striped">';
            echo '<thead><tr><th>' . __('Form Title', 'leorickey') . '</th><th>' . __('Plugin', 'leorickey') . '</th><th>' . __('Fields', 'leorickey') . '</th><th>' . __('Active', 'leorickey') . '</th></tr></thead>';
            echo '<tbody>';

            foreach ($forms as $form) {
                $status_class = $form->status === 'active' ? 'active' : 'inactive';
                echo '<tr class="form-row-' . $status_class . '" data-id="' . esc_attr($form->id) . '">';
                echo '<td><strong>' . esc_html($form->form_title) . '</strong></td>';
                echo '<td>' . esc_html($form->form_plugin) . '</td>';
                echo '<td>' . esc_html($form->fields) . '</td>';
                echo '<td><input type="checkbox" class="leorickey-toggle leorickey-form-mapping-toggle" data-id="' . esc_attr($form->id) . '" ' . checked($form->status, 'active', false) . ' /></td>';
                echo '</tr>';
            }

            echo '</tbody></table>';
        }

        echo '<p><button type="button" id="scan-forms-btn" class="button button-secondary">' . __('Scan Forms', 'leorickey') . '</button></p>';
        echo '<div id="scan-forms-result"></div>';
        echo '</div>';

        // Add JavaScript for form scanning
        ?>
        <script>
        jQuery(document).ready(function($) {
            $('#scan-forms-btn').on('click', function() {
                var button = $(this);
                var resultDiv = $('#scan-forms-result');

                button.prop('disabled', true).text('<?php _e('Scanning...', 'leorickey'); ?>');
                resultDiv.empty();

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'leorickey_rescan_forms',
                        nonce: '<?php echo wp_create_nonce('leorickey_rescan_forms'); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            resultDiv.html('<div class="notice notice-success"><p>' + response.data + '</p></div>');
                            // Reload the page to show updated forms list
                            setTimeout(function() {
                                location.reload();
                            }, 2000);
                        } else {
                            resultDiv.html('<div class="notice notice-error"><p>' + response.data + '</p></div>');
                        }
                    },
                    error: function() {
                        resultDiv.html('<div class="notice notice-error"><p><?php _e('Error scanning forms.', 'leorickey'); ?></p></div>');
                    },
                    complete: function() {
                        button.prop('disabled', false).text('<?php _e('Scan Forms', 'leorickey'); ?>');
                    }
                });
            });

            $(document).on('change', '.leorickey-form-mapping-toggle', function() {
                var $cb = $(this);
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'leorickey_toggle_form_status',
                        nonce: '<?php echo wp_create_nonce('leorickey_rescan_forms'); ?>',
                        id: $cb.data('id'),
                        status: $cb.is(':checked') ? 'active' : 'inactive'
                    }
                });
            });
        });
        </script>
        <style>
        .form-row-active { background-color: #f0f8ff; }
        .form-row-inactive { background-color: #fff5f5; }
        .status-active { color: #46b450; font-weight: bold; }
        .status-inactive { color: #dc3232; font-weight: bold; }
        </style>
        <?php
    }

    /**
     * Submission History - reuses the leorickey_form_submissions table
     * that Leorickey_Form_Emailer already writes to on every form
     * submission; this simply gives it a viewer, same pattern already
     * used for Conversations (which reuses leorickey_chat_history).
     */
    public function form_submission_history_callback() {
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_form_submissions';
        $rows = $wpdb->get_results("SELECT form_type, user_name, user_email, submission_date, status FROM $table ORDER BY submission_date DESC LIMIT 50");
        if (empty($rows)) {
            echo '<p class="description">' . esc_html__('No form submissions yet.', 'leorickey') . '</p>';
            return;
        }
        echo '<table class="wp-list-table widefat fixed striped"><thead><tr><th>' . esc_html__('Form', 'leorickey') . '</th><th>' . esc_html__('Visitor', 'leorickey') . '</th><th>' . esc_html__('Submitted', 'leorickey') . '</th><th>' . esc_html__('Status', 'leorickey') . '</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            echo '<tr>';
            echo '<td>' . esc_html($r->form_type) . '</td>';
            echo '<td>' . esc_html($r->user_name) . ' (' . esc_html($r->user_email) . ')</td>';
            echo '<td>' . esc_html($r->submission_date) . '</td>';
            echo '<td>' . esc_html(ucfirst($r->status)) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }
}
