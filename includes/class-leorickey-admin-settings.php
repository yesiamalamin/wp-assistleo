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
            $this->plugin_name . '_page_leorickey-user-list',
            $this->plugin_name . '_page_leorickey-smtp-settings',
            $this->plugin_name . '_page_leorickey-error-logs',
        );
        return in_array($hook, $own_hooks, true);
    }
    public function enqueue_styles($hook = '') {
        if (!$this->is_own_admin_page($hook)) { return; }
        wp_enqueue_style( $this->plugin_name, LEORICKEY_PLUGIN_URL.'assets/css/admin-style.css',array(), $this->version,'all');
        wp_enqueue_style('wp-color-picker');
    }
    public function enqueue_scripts($hook = '') {
        if (!$this->is_own_admin_page($hook)) { return; }
        wp_enqueue_media();
        wp_enqueue_script($this->plugin_name,LEORICKEY_PLUGIN_URL.'assets/js/admin-script.js',array( 'jquery','jquery-ui-sortable','wp-color-picker' ),$this->version,true);
        wp_localize_script($this->plugin_name,'leorickey_admin',array('ajax_url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('leorickey_admin_nonce')));
        wp_add_inline_script($this->plugin_name, "jQuery(function($){ $('.leorickey-color-picker').wpColorPicker(); });");
    }
    public function add_plugin_admin_menu() {
        add_menu_page(__('WP AssistLEO Settings','leorickey'),'WP AssistLEO','manage_options',$this->plugin_name,array( $this,'create_admin_page'),'dashicons-format-chat',100);
    }
    public function create_admin_page() {
        settings_errors(); ?>
        <div class="wrap leorickey-plugin-page leorickey-admin-wrapper">
            <h1><?php echo esc_html( get_admin_page_title() ); ?> <span class="leorickey-version-badge">v<?php echo esc_html($this->version); ?></span></h1>
            <div class="leorickey-dashboard-shell">
                <nav class="leorickey-sidebar-nav">
                    <a href="#tab-dashboard" class="leorickey-side-tab active" data-tab="tab-dashboard"><span class="dashicons dashicons-dashboard"></span> <?php _e('Dashboard', 'leorickey'); ?></a>
                    <a href="#tab-1" class="leorickey-side-tab" data-tab="tab-1"><span class="dashicons dashicons-admin-generic"></span> <?php _e('AI Settings', 'leorickey'); ?></a>
                    <a href="#tab-3" class="leorickey-side-tab" data-tab="tab-3"><span class="dashicons dashicons-format-chat"></span> <?php _e('Chat Widget & Appearance', 'leorickey'); ?></a>
                    <a href="#tab-home" class="leorickey-side-tab" data-tab="tab-home"><span class="dashicons dashicons-admin-home"></span> <?php _e('Home Screen', 'leorickey'); ?></a>
                    <a href="#tab-conversations" class="leorickey-side-tab" data-tab="tab-conversations"><span class="dashicons dashicons-format-status"></span> <?php _e('Conversations', 'leorickey'); ?></a>
                    <a href="#tab-analytics" class="leorickey-side-tab" data-tab="tab-analytics"><span class="dashicons dashicons-chart-bar"></span> <?php _e('Analytics', 'leorickey'); ?></a>
                    <?php if (current_user_can('manage_leorickey_training')): ?>
                    <a href="#tab-training" class="leorickey-side-tab" data-tab="tab-training"><span class="dashicons dashicons-welcome-learn-more"></span> <?php _e('Training', 'leorickey'); ?></a>
                    <?php endif; ?>
                    <a href="#tab-2" class="leorickey-side-tab" data-tab="tab-2"><span class="dashicons dashicons-admin-links"></span> <?php _e('Integrations', 'leorickey'); ?></a>
                    <a href="#tab-4" class="leorickey-side-tab" data-tab="tab-4"><span class="dashicons dashicons-email-alt"></span> <?php _e('Forms', 'leorickey'); ?></a>
                    <a href="#tab-tools" class="leorickey-side-tab" data-tab="tab-tools"><span class="dashicons dashicons-admin-tools"></span> <?php _e('Tools', 'leorickey'); ?></a>
                </nav>
                <div class="leorickey-dashboard-content">
                    <div id="tab-dashboard" class="tab-content active"><?php $this->render_dashboard_tab(); ?></div>
                    <div id="tab-conversations" class="tab-content"><?php $this->render_conversations_tab(); ?></div>
                    <div id="tab-analytics" class="tab-content"><?php $this->render_analytics_tab(); ?></div>
                    <?php if (current_user_can('manage_leorickey_training')): ?>
                    <div id="tab-training" class="tab-content"><?php $this->render_training_tab(); ?></div>
                    <?php endif; ?>
                    <form method="post" action="options.php">
                    <?php settings_fields( 'leorickey_option_group' );?>
                    <div id="tab-1" class="tab-content"><?php do_settings_sections( $this->plugin_name . '-api' ); ?></div>
                    <div id="tab-2" class="tab-content"><?php do_settings_sections( $this->plugin_name . '-contact' ); ?></div>
                    <div id="tab-3" class="tab-content"><?php do_settings_sections( $this->plugin_name . '-chatbox' ); ?></div>
                    <div id="tab-home" class="tab-content"><?php do_settings_sections( $this->plugin_name . '-home' ); ?></div>
                    <div id="tab-4" class="tab-content"><?php do_settings_sections( $this->plugin_name . '-forms' ); ?></div>
                    <?php submit_button(__('Save Changes', 'leorickey'), 'primary', 'submit', true, ['class' => 'leorickey-sticky-save']); ?>
                    </form>
                    <div id="tab-tools" class="tab-content"><?php $this->render_tools_tab(); ?></div>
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
        <?php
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
            <p class="description"><?php _e('Select all and copy - paste this into another site\'s Import box (coming soon) or keep it as a backup.', 'leorickey'); ?></p>
            <textarea readonly rows="10" class="leorickey-export-box" onclick="this.select();"><?php echo esc_textarea($export_json); ?></textarea>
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
            'leorickey_chat_users' => ['name', 'email', 'profession'],
            'leorickey_chat_history' => ['identifier', 'session_id', 'role', 'message', 'created_at'],
            'leorickey_feedback' => ['identifier', 'rating'],
            'leorickey_training_data' => ['question', 'answer'],
            'leorickey_content_gaps' => ['topic', 'category'],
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
     * Small (?) tooltip icon with hover text, used next to field labels
     * throughout the settings pages so every setting is self-explanatory.
     */
    /**
     * Conversations tab - shows every visitor who has a persistent
     * message history, with a quick way to read the actual thread. Uses
     * the leorickey_chat_history + leorickey_chat_users tables that were
     * already being written to, just never had a viewer before.
     */
    private function render_conversations_tab() {
        global $wpdb;
        $history_table = $wpdb->prefix . 'leorickey_chat_history';
        $users_table = $wpdb->prefix . 'leorickey_chat_users';

        $rows = $wpdb->get_results(
            "SELECT h.identifier, COUNT(*) as message_count, COUNT(DISTINCT h.session_id) as session_count, MAX(h.created_at) as last_activity, MAX(u.name) as name
             FROM $history_table h
             LEFT JOIN $users_table u ON u.email = h.identifier
             GROUP BY h.identifier
             ORDER BY last_activity DESC
             LIMIT 50"
        );

        echo '<div class="leorickey-card"><h2>' . esc_html__('Recent Conversations', 'leorickey') . '</h2>';
        if (empty($rows)) {
            echo '<p class="description">' . esc_html__('No conversations have been logged yet. This fills in once a logged-in or identified visitor starts chatting.', 'leorickey') . '</p></div>';
            return;
        }
        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr><th>' . esc_html__('Visitor', 'leorickey') . '</th><th>' . esc_html__('Identifier', 'leorickey') . '</th><th>' . esc_html__('Sessions', 'leorickey') . '</th><th>' . esc_html__('Messages', 'leorickey') . '</th><th>' . esc_html__('Last Activity', 'leorickey') . '</th><th></th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $visitor_id = 'leorickey-sessions-' . md5($row->identifier);
            echo '<tr>';
            echo '<td>' . esc_html($row->name ?: '—') . '</td>';
            echo '<td>' . esc_html($row->identifier) . '</td>';
            echo '<td>' . esc_html($row->session_count) . '</td>';
            echo '<td>' . esc_html($row->message_count) . '</td>';
            echo '<td>' . esc_html($row->last_activity) . '</td>';
            echo '<td><button type="button" class="button leorickey-view-thread-btn" data-target="' . esc_attr($visitor_id) . '">' . esc_html__('View Sessions', 'leorickey') . '</button></td>';
            echo '</tr>';
            echo '<tr id="' . esc_attr($visitor_id) . '" class="leorickey-thread-row" style="display:none;"><td colspan="6">';
            $this->render_visitor_sessions($row->identifier);
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    /**
     * One visitor's sessions - each with when it started, when it last
     * had activity, and how many messages, expandable to the full
     * transcript for that specific session.
     */
    private function render_visitor_sessions($identifier) {
        global $wpdb;
        $history_table = $wpdb->prefix . 'leorickey_chat_history';
        $sessions = $wpdb->get_results($wpdb->prepare(
            "SELECT session_id, COUNT(*) as message_count, MIN(created_at) as started_at, MAX(created_at) as ended_at
             FROM $history_table WHERE identifier = %s GROUP BY session_id ORDER BY started_at DESC LIMIT 30",
            $identifier
        ));
        if (empty($sessions)) {
            echo '<p class="description">' . esc_html__('No sessions found.', 'leorickey') . '</p>';
            return;
        }
        echo '<table class="wp-list-table widefat fixed striped leorickey-sessions-subtable"><thead><tr>'
            . '<th>' . esc_html__('Session', 'leorickey') . '</th><th>' . esc_html__('Started', 'leorickey') . '</th><th>' . esc_html__('Ended', 'leorickey') . '</th><th>' . esc_html__('Messages', 'leorickey') . '</th><th></th></tr></thead><tbody>';
        foreach ($sessions as $s) {
            $session_dom_id = 'leorickey-session-' . md5($identifier . $s->session_id);
            $short_id = $s->session_id ? substr($s->session_id, 0, 18) . '…' : __('(unlabeled)', 'leorickey');
            echo '<tr>';
            echo '<td><code>' . esc_html($short_id) . '</code></td>';
            echo '<td>' . esc_html($s->started_at) . '</td>';
            echo '<td>' . esc_html($s->ended_at) . '</td>';
            echo '<td>' . esc_html($s->message_count) . '</td>';
            echo '<td><button type="button" class="button button-small leorickey-view-thread-btn" data-target="' . esc_attr($session_dom_id) . '">' . esc_html__('View', 'leorickey') . '</button></td>';
            echo '</tr>';
            echo '<tr id="' . esc_attr($session_dom_id) . '" class="leorickey-thread-row" style="display:none;"><td colspan="5">';
            $messages = $wpdb->get_results($wpdb->prepare(
                "SELECT role, message, created_at FROM $history_table WHERE identifier = %s AND session_id = %s ORDER BY id ASC LIMIT 200",
                $identifier, $s->session_id
            ));
            echo '<div class="leorickey-thread-view">';
            foreach ($messages as $m) {
                $is_bot = ($m->role === 'assistant');
                $body = $is_bot ? wp_kses_post($m->message) : esc_html(mb_strimwidth($m->message, 0, 500, '...'));
                echo '<div class="leorickey-thread-msg leorickey-thread-' . esc_attr($m->role) . '"><b>' . esc_html($is_bot ? 'Assistant' : 'Visitor') . ' &middot; ' . esc_html($m->created_at) . '</b><div class="leorickey-thread-msg-body">' . $body . '</div></div>';
            }
            echo '</div></td></tr>';
        }
        echo '</tbody></table>';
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

        $total_gaps = (int) $wpdb->get_var("SELECT COUNT(*) FROM $gaps_table");
        $top_category = $wpdb->get_var("SELECT category FROM $gaps_table GROUP BY category ORDER BY SUM(request_count) DESC LIMIT 1");
        $rows = $wpdb->get_results("SELECT topic, category, request_type, request_count, last_requested FROM $gaps_table ORDER BY request_count DESC, last_requested DESC LIMIT 50");

        // Daily message volume for the last 14 days, for the chart below.
        $daily_raw = $wpdb->get_results("SELECT DATE(created_at) as day, COUNT(*) as total FROM $history_table WHERE created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY) GROUP BY DATE(created_at)");
        $daily_map = [];
        foreach ($daily_raw as $d) { $daily_map[$d->day] = (int) $d->total; }
        $daily_series = [];
        for ($i = 13; $i >= 0; $i--) {
            $day = date('Y-m-d', strtotime("-{$i} days"));
            $daily_series[] = ['label' => date('M j', strtotime($day)), 'value' => $daily_map[$day] ?? 0];
        }

        $feedback_table = $wpdb->prefix . 'leorickey_feedback';
        $ups = (int) $wpdb->get_var("SELECT COUNT(*) FROM $feedback_table WHERE rating = 'up'");
        $downs = (int) $wpdb->get_var("SELECT COUNT(*) FROM $feedback_table WHERE rating = 'down'");
        $total_feedback = $ups + $downs;
        $feedback_score = $total_feedback > 0 ? round(($ups / $total_feedback) * 100) : null;
        ?>
        <div class="leorickey-card-grid">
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
            <div class="leorickey-stat-card">
                <span class="leorickey-stat-label"><?php _e('Total Feedback Received', 'leorickey'); ?></span>
                <span class="leorickey-stat-value"><?php echo esc_html($total_feedback); ?></span>
            </div>
        </div>
        <div class="leorickey-card">
            <h2><?php _e('Daily Conversation Volume', 'leorickey'); ?> <?php _e('(last 14 days)', 'leorickey'); ?></h2>
            <?php $this->render_bar_chart($daily_series); ?>
        </div>
        <div class="leorickey-card">
            <h2><?php _e('What Visitors Ask That Your Site Can\'t Answer', 'leorickey'); ?> <?php $this->tooltip(__('Use this list as content ideas - the higher the count, the more visitors wanted this.', 'leorickey')); ?></h2>
            <?php if (empty($rows)): ?>
                <p class="description"><?php _e('No content gaps recorded yet - great sign, or the chatbot hasn\'t had many visitors yet.', 'leorickey'); ?></p>
            <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th><?php _e('Topic', 'leorickey'); ?></th><th><?php _e('Category', 'leorickey'); ?></th><th><?php _e('Type', 'leorickey'); ?></th><th><?php _e('Times Asked', 'leorickey'); ?></th><th><?php _e('Last Asked', 'leorickey'); ?></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?php echo esc_html($r->topic); ?></td>
                        <td><?php echo esc_html($r->category); ?></td>
                        <td><?php echo esc_html($r->request_type); ?></td>
                        <td><?php echo esc_html($r->request_count); ?></td>
                        <td><?php echo esc_html($r->last_requested); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php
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
        $wpdb->insert($wpdb->prefix . 'leorickey_training_data', [
            'question' => 'Content from: ' . $title,
            'answer' => $text,
            'added_by' => get_current_user_id()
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
        $wpdb->insert($wpdb->prefix . 'leorickey_training_data', [
            'question' => $question,
            'answer' => $answer,
            'added_by' => get_current_user_id()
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
        add_settings_section('leorickey_api_section', __('ChatGPT API Credentials','leorickey'),null,$this->plugin_name.'-api');
        add_settings_field('api_key',$this->label_with_tip(__('API Key','leorickey'), __('Your OpenAI secret key (starts with sk-). Required for the chatbot to respond at all.', 'leorickey')),array($this,'api_key_callback'),$this->plugin_name.'-api','leorickey_api_section');
        add_settings_field('ai_model',$this->label_with_tip(__('AI Model','leorickey'), __('Which OpenAI model answers chats. If OpenAI retires a model, change it here - no code edit needed.', 'leorickey')),array($this,'ai_model_callback'),$this->plugin_name.'-api','leorickey_api_section');
        add_settings_field('rate_limit',$this->label_with_tip(__('Rate Limit','leorickey'), __('Caps how many messages one visitor can send in a short time, protecting your OpenAI bill from abuse.', 'leorickey')),array($this,'rate_limit_callback'),$this->plugin_name.'-api','leorickey_api_section');
        add_settings_field('online_status_text',$this->label_with_tip(__('Header Status Text','leorickey'), __('Small text under the bot\'s name in the chat header, e.g. "Online".', 'leorickey')),array($this,'online_status_callback'),$this->plugin_name.'-api','leorickey_api_section');
        add_settings_field('history_retention',$this->label_with_tip(__('Chat History Retention','leorickey'), __('How many days a returning visitor\'s conversation is remembered before being auto-deleted.', 'leorickey')),array($this,'history_retention_callback'),$this->plugin_name.'-api','leorickey_api_section');
        add_settings_section('leorickey_contact_section',__('Contact & Social Media','leorickey'),null,$this->plugin_name.'-contact');
        add_settings_field('phone_number',__( 'Phone Number','leorickey' ),array($this,'phone_number_callback'),$this->plugin_name.'-contact','leorickey_contact_section');
        add_settings_field('email_address',__('Email Address','leorickey'),array($this,'email_address_callback'),$this->plugin_name.'-contact', 'leorickey_contact_section');
        add_settings_field('whatsapp_number',__('WhatsApp Number','leorickey'),array($this,'whatsapp_number_callback'),$this->plugin_name.'-contact','leorickey_contact_section' );
        add_settings_field('social_links',__('Social Media Links','leorickey'),array($this,'social_links_callback'),$this->plugin_name.'-contact','leorickey_contact_section');
        add_settings_section('leorickey_chatbox_section',__('Chatbox','leorickey'),null,$this->plugin_name.'-chatbox');
        add_settings_field('agent_image',__('Agent image','leorickey'),array($this,'chatbox_agent_picture_callback'),$this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('chatbot_icon',$this->label_with_tip(__('Chatbot Icon','leorickey'), __('Pick a built-in icon, or upload your own image for the floating chat bubble.', 'leorickey')),array($this,'chatbot_icon_picker_callback'),$this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('chatbox_main_header_title',__('Chatbot Title','leorickey'),array($this,'chatbox_main_header_title_callback'), $this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('welcome_message',$this->label_with_tip(__('Welcome Message','leorickey'), __('The first thing the bot says when a visitor opens the chat.', 'leorickey')),array($this,'welcome_message_callback'), $this->plugin_name.'-chatbox','leorickey_chatbox_section');
        add_settings_field('welcome_message_below',$this->label_with_tip(__('Chat Description','leorickey'), __('Short line shown above the quick-action buttons, e.g. "Choose what you need help with:".', 'leorickey')),array($this,'welcome_message_below_callback'), $this->plugin_name.'-chatbox','leorickey_chatbox_section');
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

        // Automation Section
        // Automation Section (lives under Integrations - it's about
        // coordinating with real people/hours, not widget appearance)
        add_settings_section('leorickey_automation_section',__('Automation','leorickey'),null,$this->plugin_name.'-contact');
        add_settings_field('business_hours_enabled',$this->label_with_tip(__('Enable Business Hours','leorickey'), __('When on, visitors chatting outside these hours see your Offline Message and the "Talk to a human" option is hidden until you\'re back.', 'leorickey')),array($this,'business_hours_enabled_callback'),$this->plugin_name.'-contact','leorickey_automation_section');
        add_settings_field('business_hours_range',__('Hours','leorickey'),array($this,'business_hours_range_callback'),$this->plugin_name.'-contact','leorickey_automation_section');
        add_settings_field('business_hours_days',__('Active Days','leorickey'),array($this,'business_hours_days_callback'),$this->plugin_name.'-contact','leorickey_automation_section');
        add_settings_field('offline_message',$this->label_with_tip(__('Offline Message','leorickey'), __('Shown to visitors when they open the chat outside business hours.', 'leorickey')),array($this,'offline_message_callback'),$this->plugin_name.'-contact','leorickey_automation_section');
        add_settings_field('human_handoff_email',$this->label_with_tip(__('Human Handoff Email','leorickey'), __('Where "Talk to a human" requests get sent. Leave blank to use your site\'s admin email.', 'leorickey')),array($this,'human_handoff_email_callback'),$this->plugin_name.'-contact','leorickey_automation_section');
        
        // Form Integration Section
        add_settings_section('leorickey_forms_section',__('Form Integration','leorickey'),array($this,'forms_section_callback'),$this->plugin_name.'-forms');
        add_settings_field('form_destination_email',__('Form Destination Email','leorickey'),array($this,'form_destination_email_callback'),$this->plugin_name.'-forms','leorickey_forms_section');
        add_settings_field('forms_list',__('Available Forms','leorickey'),array($this,'forms_list_callback'),$this->plugin_name.'-forms','leorickey_forms_section');

        // Widget Style Section - merged into the same "Chat Widget & Appearance" tab as leorickey_chatbox_section above (page changed from -style to -chatbox)
        add_settings_section('leorickey_style_section',__('Widget Appearance','leorickey'),null,$this->plugin_name.'-chatbox');
        add_settings_field('primary_color',$this->label_with_tip(__('Primary Color','leorickey'), __('Main accent color: launcher button, your chat bubble, and links.', 'leorickey')),array($this,'primary_color_callback'),$this->plugin_name.'-chatbox','leorickey_style_section');
        add_settings_field('widget_position',$this->label_with_tip(__('Widget Position','leorickey'), __('Which corner of the screen the chat widget appears in.', 'leorickey')),array($this,'widget_position_callback'),$this->plugin_name.'-chatbox','leorickey_style_section');
        add_settings_field('user_bubble_text_color',__('User Bubble Text Color','leorickey'),array($this,'user_bubble_text_color_callback'),$this->plugin_name.'-chatbox','leorickey_style_section');
        add_settings_field('header_bg_color',__('Header Background','leorickey'),array($this,'header_bg_color_callback'),$this->plugin_name.'-chatbox','leorickey_style_section');
        add_settings_field('bot_bubble_bg_color',__('Bot Bubble Background','leorickey'),array($this,'bot_bubble_bg_color_callback'),$this->plugin_name.'-chatbox','leorickey_style_section');
        add_settings_field('widget_corner_radius',$this->label_with_tip(__('Widget Corner Style','leorickey'), __('How rounded the chat window and message bubbles look.', 'leorickey')),array($this,'widget_corner_radius_callback'),$this->plugin_name.'-chatbox','leorickey_style_section');
        add_settings_field('theme_mode',$this->label_with_tip(__('Theme Mode','leorickey'), __('Light, Dark, or match the visitor\'s device setting automatically.', 'leorickey')),array($this,'theme_mode_callback'),$this->plugin_name.'-chatbox','leorickey_style_section');
        add_settings_field('live_preview',__('Professional Live Preview','leorickey'),array($this,'live_preview_callback'),$this->plugin_name.'-chatbox','leorickey_style_section');

        // Home Screen: banner, menu labels, Help Center, Live Chat with Human.
        add_settings_section('leorickey_home_banner_section',__('Home Screen Banner','leorickey'),null,$this->plugin_name.'-home');
        add_settings_field('banner_image',$this->label_with_tip(__('Banner Background Image','leorickey'), __('Uploaded from your Media Library. Shown behind the banner title/description on the widget\'s Home screen.', 'leorickey')),array($this,'banner_image_callback'),$this->plugin_name.'-home','leorickey_home_banner_section');
        add_settings_field('banner_title',__('Banner Title','leorickey'),array($this,'banner_title_callback'),$this->plugin_name.'-home','leorickey_home_banner_section');
        add_settings_field('banner_description',__('Banner Description','leorickey'),array($this,'banner_description_callback'),$this->plugin_name.'-home','leorickey_home_banner_section');
        add_settings_field('banner_bg_color',__('Banner Background Color','leorickey'),array($this,'banner_bg_color_callback'),$this->plugin_name.'-home','leorickey_home_banner_section');
        add_settings_field('banner_text_color',__('Banner Text Color','leorickey'),array($this,'banner_text_color_callback'),$this->plugin_name.'-home','leorickey_home_banner_section');

        add_settings_section('leorickey_home_menu_section',__('Home Menu','leorickey'),array($this,'home_menu_section_callback'),$this->plugin_name.'-home');
        add_settings_field('help_center_enabled',__('Enable Help Center','leorickey'),array($this,'help_center_enabled_callback'),$this->plugin_name.'-home','leorickey_home_menu_section');
        add_settings_field('help_center_menu_label',__('Help Center Menu Label','leorickey'),array($this,'help_center_menu_label_callback'),$this->plugin_name.'-home','leorickey_home_menu_section');
        add_settings_field('live_chat_menu_label',__('Live Chat Menu Label','leorickey'),array($this,'live_chat_menu_label_callback'),$this->plugin_name.'-home','leorickey_home_menu_section');

        add_settings_section('leorickey_live_chat_section',__('Live Chat with Human','leorickey'),null,$this->plugin_name.'-home');
        add_settings_field('live_chat_enabled',__('Enable Live Chat with Human','leorickey'),array($this,'live_chat_enabled_callback'),$this->plugin_name.'-home','leorickey_live_chat_section');
        add_settings_field('live_chat_method',$this->label_with_tip(__('Method','leorickey'), __('Where "Live Chat with Human" sends visitors. WhatsApp reuses the WhatsApp Number set in the Contact tab.', 'leorickey')),array($this,'live_chat_method_callback'),$this->plugin_name.'-home','leorickey_live_chat_section');
        add_settings_field('messenger_username',__('Messenger Username','leorickey'),array($this,'messenger_username_callback'),$this->plugin_name.'-home','leorickey_live_chat_section');
        add_settings_field('tawkto_url',__('Tawk.to Chat URL','leorickey'),array($this,'tawkto_url_callback'),$this->plugin_name.'-home','leorickey_live_chat_section');
        add_settings_field('live_chat_custom_url',__('Custom URL','leorickey'),array($this,'live_chat_custom_url_callback'),$this->plugin_name.'-home','leorickey_live_chat_section');
    }
    public function api_key_callback() {
        $options=get_option('leorickey_options');
        $api_key = isset($options['api_key']) ? $options['api_key'] : '';
        printf('<input type="text" id="api_key" name="leorickey_options[api_key]" value="%s" class="regular-text" />',esc_attr($api_key));
        echo '<p class="description">'.esc_html__('Enter your ChatGPT API Key.','leorickey').'</p>';
    }
    public function ai_model_callback() {
        $options=get_option('leorickey_options');
        $model = isset($options['ai_model']) && !empty($options['ai_model']) ? $options['ai_model'] : 'gpt-4o-mini';
        printf('<input type="text" id="ai_model" name="leorickey_options[ai_model]" value="%s" class="regular-text" />',esc_attr($model));
        echo '<p class="description">'.esc_html__('OpenAI model name (default: gpt-4o-mini). If OpenAI ever retires this model, change it here — no code edit needed.','leorickey').'</p>';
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
        $options = get_option('leorickey_options');
        $icon_choice = $this->resolve_chatbot_icon_choice($options);
        $custom_url = isset($options['chatbot_image']) ? $options['chatbot_image'] : '';
        $preview_icon_url = ('custom' === $icon_choice && !empty($custom_url)) ? $custom_url : (LEORICKEY_PLUGIN_URL . 'assets/icons/' . $icon_choice . '.svg');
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
            <div class="leorickey-preview-launcher">
                <img id="leorickey-preview-icon" src="<?php echo esc_url($preview_icon_url); ?>" alt="" />
            </div>
            <p class="description"><?php _e('Updates live as you change colors or the chat icon above - no need to save first.', 'leorickey'); ?></p>
        </div>
        <?php
    }
    public function history_retention_callback() {
        $options=get_option('leorickey_options');
        $days = isset($options['history_retention_days']) && $options['history_retention_days'] !== '' ? (int)$options['history_retention_days'] : 180;
        printf('<input type="number" min="0" name="leorickey_options[history_retention_days]" value="%s" class="small-text" /> days',esc_attr($days));
        echo '<p class="description">'.esc_html__('How long to keep a returning user\'s conversation history so the chatbot can recognize them and continue where they left off. Set to 0 to keep forever (not recommended for privacy).','leorickey').'</p>';
    }

    // --- Home Screen: Banner ---
    public function banner_image_callback() {
        $options = get_option('leorickey_options');
        $url = isset($options['banner_image']) ? $options['banner_image'] : '';
        printf('<input type="hidden" id="banner_image" name="leorickey_options[banner_image]" value="%s" />', esc_attr($url));
        echo '<div class="leorickey-banner-image-preview-wrap">';
        printf('<img id="leorickey-banner-preview-img" src="%s" alt="" style="%s" />', esc_url($url), $url ? '' : 'display:none;');
        echo '</div>';
        echo '<p><button type="button" class="button" id="leorickey-upload-banner-btn">' . esc_html__('Upload Image', 'leorickey') . '</button> ';
        echo '<button type="button" class="button" id="leorickey-remove-banner-btn"' . ($url ? '' : ' style="display:none;"') . '>' . esc_html__('Remove', 'leorickey') . '</button></p>';
    }
    public function banner_title_callback() {
        $options = get_option('leorickey_options');
        $value = isset($options['banner_title']) ? $options['banner_title'] : '';
        printf('<input type="text" name="leorickey_options[banner_title]" value="%s" class="regular-text" placeholder="%s" />', esc_attr($value), esc_attr__('Hi there! 👋', 'leorickey'));
    }
    public function banner_description_callback() {
        $options = get_option('leorickey_options');
        $value = isset($options['banner_description']) ? $options['banner_description'] : '';
        printf('<textarea name="leorickey_options[banner_description]" rows="2" class="large-text" placeholder="%s">%s</textarea>', esc_attr__('How can we help you today?', 'leorickey'), esc_textarea($value));
    }
    public function banner_bg_color_callback() {
        $options = get_option('leorickey_options');
        $color = isset($options['banner_bg_color']) && !empty($options['banner_bg_color']) ? $options['banner_bg_color'] : '#2563eb';
        printf('<input type="text" name="leorickey_options[banner_bg_color]" value="%s" class="leorickey-color-picker" data-default-color="#2563eb" />', esc_attr($color));
        echo '<p class="description">' . esc_html__('Shown behind the banner image (and as the full background when no image is set).', 'leorickey') . '</p>';
    }
    public function banner_text_color_callback() {
        $options = get_option('leorickey_options');
        $color = isset($options['banner_text_color']) && !empty($options['banner_text_color']) ? $options['banner_text_color'] : '#ffffff';
        printf('<input type="text" name="leorickey_options[banner_text_color]" value="%s" class="leorickey-color-picker" data-default-color="#ffffff" />', esc_attr($color));
    }

    // --- Home Screen: Menu ---
    public function home_menu_section_callback() {
        echo '<p class="description">' . sprintf(
            /* translators: %s: chatbot title configured in the Chat Widget tab */
            esc_html__('The "Chat with %s" menu item always uses the Chatbot Title set in the Chat Widget & Appearance tab.', 'leorickey'),
            '<em>' . esc_html__('Chatbot Name', 'leorickey') . '</em>'
        ) . '</p>';
    }
    public function help_center_enabled_callback() {
        $options = get_option('leorickey_options');
        $enabled = !isset($options['help_center_enabled']) || $options['help_center_enabled'] === 'yes';
        printf('<input type="checkbox" class="leorickey-toggle" name="leorickey_options[help_center_enabled]" value="yes" %s />', checked($enabled, true, false));
    }
    public function help_center_menu_label_callback() {
        $options = get_option('leorickey_options');
        $value = isset($options['help_center_menu_label']) && !empty($options['help_center_menu_label']) ? $options['help_center_menu_label'] : __('Help Center', 'leorickey');
        printf('<input type="text" name="leorickey_options[help_center_menu_label]" value="%s" class="regular-text" />', esc_attr($value));
    }
    public function live_chat_menu_label_callback() {
        $options = get_option('leorickey_options');
        $value = isset($options['live_chat_menu_label']) && !empty($options['live_chat_menu_label']) ? $options['live_chat_menu_label'] : __('Live Chat with Human', 'leorickey');
        printf('<input type="text" name="leorickey_options[live_chat_menu_label]" value="%s" class="regular-text" />', esc_attr($value));
    }

    // --- Home Screen: Live Chat with Human ---
    public function live_chat_enabled_callback() {
        $options = get_option('leorickey_options');
        $enabled = isset($options['live_chat_enabled']) && $options['live_chat_enabled'] === 'yes';
        printf('<input type="checkbox" class="leorickey-toggle" name="leorickey_options[live_chat_enabled]" value="yes" %s />', checked($enabled, true, false));
    }
    public function live_chat_method_callback() {
        $options = get_option('leorickey_options');
        $method = isset($options['live_chat_method']) && !empty($options['live_chat_method']) ? $options['live_chat_method'] : 'whatsapp';
        echo '<select name="leorickey_options[live_chat_method]" id="leorickey_live_chat_method">';
        $choices = array('whatsapp' => __('WhatsApp', 'leorickey'), 'messenger' => __('Messenger', 'leorickey'), 'tawkto' => __('Tawk.to', 'leorickey'), 'custom' => __('Custom URL', 'leorickey'));
        foreach ($choices as $value => $label) {
            printf('<option value="%s"%s>%s</option>', esc_attr($value), selected($method, $value, false), esc_html($label));
        }
        echo '</select>';
    }
    public function messenger_username_callback() {
        $options = get_option('leorickey_options');
        $value = isset($options['messenger_username']) ? $options['messenger_username'] : '';
        printf('<input type="text" name="leorickey_options[messenger_username]" value="%s" class="regular-text leorickey-live-chat-field" data-method="messenger" placeholder="yourpage" />', esc_attr($value));
    }
    public function tawkto_url_callback() {
        $options = get_option('leorickey_options');
        $value = isset($options['tawkto_url']) ? $options['tawkto_url'] : '';
        printf('<input type="url" name="leorickey_options[tawkto_url]" value="%s" class="regular-text leorickey-live-chat-field" data-method="tawkto" placeholder="https://tawk.to/chat/xxxxxxxx/1xxxxxxxx" />', esc_attr($value));
    }
    public function live_chat_custom_url_callback() {
        $options = get_option('leorickey_options');
        $value = isset($options['live_chat_custom_url']) ? $options['live_chat_custom_url'] : '';
        printf('<input type="url" name="leorickey_options[live_chat_custom_url]" value="%s" class="regular-text leorickey-live-chat-field" data-method="custom" placeholder="https://..." />', esc_attr($value));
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
    
    /**
     * Resolves which icon choice is currently in effect ('robot',
     * 'bubble', 'assistant', 'spark', or 'custom'). Infers from the
     * pre-redesign settings (use_demo_chatbot_icon / chatbot_image) when
     * chatbot_icon_choice has never been saved, so existing installs
     * show the same selection here that Leorickey_load::resolve_chatbot_icon_url()
     * resolves on the front end - both must agree so an admin who never
     * touches this field doesn't get a surprise change on save.
     */
    private function resolve_chatbot_icon_choice($options) {
        if (isset($options['chatbot_icon_choice']) && in_array($options['chatbot_icon_choice'], array('robot', 'bubble', 'assistant', 'spark', 'custom'), true)) {
            return $options['chatbot_icon_choice'];
        }
        $had_demo_icon = isset($options['use_demo_chatbot_icon']) && $options['use_demo_chatbot_icon'] === 'yes';
        return (!$had_demo_icon && !empty($options['chatbot_image'])) ? 'custom' : 'robot';
    }

    /**
     * Unified chat-bubble icon picker: built-in icon swatches plus a
     * WordPress media-library upload for a custom image. Replaces the
     * old separate "Chatbot image" URL field + "Use Demo Chatbot Icon"
     * checkbox with a single chatbot_icon_choice value.
     */
    public function chatbot_icon_picker_callback() {
        $options = get_option('leorickey_options');
        $choice = $this->resolve_chatbot_icon_choice($options);
        $custom_url = isset($options['chatbot_image']) ? $options['chatbot_image'] : '';
        $builtins = array(
            'robot'     => __('Robot', 'leorickey'),
            'bubble'    => __('Chat Bubble', 'leorickey'),
            'assistant' => __('Assistant', 'leorickey'),
            'spark'     => __('Spark', 'leorickey'),
        );
        echo '<div class="leorickey-icon-picker">';
        foreach ($builtins as $key => $label) {
            $icon_url = LEORICKEY_PLUGIN_URL . 'assets/icons/' . $key . '.svg';
            printf(
                '<label class="leorickey-icon-swatch"><input type="radio" name="leorickey_options[chatbot_icon_choice]" value="%1$s" data-icon-url="%2$s" %3$s /><img src="%2$s" alt="" width="32" height="32" /><span>%4$s</span></label>',
                esc_attr($key), esc_url($icon_url), checked($choice, $key, false), esc_html($label)
            );
        }
        printf(
            '<label class="leorickey-icon-swatch leorickey-icon-swatch-custom"><input type="radio" name="leorickey_options[chatbot_icon_choice]" value="custom" %1$s /><img id="leorickey-custom-icon-preview" src="%2$s" alt="" width="32" height="32" style="%3$s" /><span>%4$s</span></label>',
            checked($choice, 'custom', false), esc_url($custom_url), $custom_url ? '' : 'display:none;', esc_html__('Custom', 'leorickey')
        );
        echo '</div>';
        printf('<input type="hidden" id="chatbot_image" name="leorickey_options[chatbot_image]" value="%s" />', esc_attr($custom_url));
        echo '<p><button type="button" class="button" id="leorickey-upload-icon-btn">' . esc_html__('Upload Custom Image', 'leorickey') . '</button> ';
        echo '<button type="button" class="button" id="leorickey-remove-icon-btn"' . ($custom_url ? '' : ' style="display:none;"') . '>' . esc_html__('Remove', 'leorickey') . '</button></p>';
        echo '<p class="description">' . esc_html__('Pick a built-in icon, or upload your own image to use as the floating chat bubble.', 'leorickey') . '</p>';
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
    public function sanitize($input){
        $new_input=get_option('leorickey_options');
        if(!is_array($new_input)){$new_input=array();}
        $new_input['api_key']=isset($input['api_key']) ? sanitize_text_field($input['api_key']) : '';
        $new_input['ai_model']=isset($input['ai_model']) && !empty(trim($input['ai_model'])) ? sanitize_text_field($input['ai_model']) : 'gpt-4o-mini';
        $new_input['rate_limit_max']=isset($input['rate_limit_max']) && $input['rate_limit_max'] !== '' ? max(0,(int)$input['rate_limit_max']) : 20;
        $new_input['rate_limit_window']=isset($input['rate_limit_window']) && $input['rate_limit_window'] !== '' ? max(1,(int)$input['rate_limit_window']) : 60;
        $new_input['history_retention_days']=isset($input['history_retention_days']) && $input['history_retention_days'] !== '' ? max(0,(int)$input['history_retention_days']) : 180;
        $new_input['online_status_text']=isset($input['online_status_text']) && !empty(trim($input['online_status_text'])) ? sanitize_text_field($input['online_status_text']) : 'Online';
        $new_input['primary_color']=isset($input['primary_color']) && preg_match('/^#[0-9a-fA-F]{6}$/',$input['primary_color']) ? sanitize_text_field($input['primary_color']) : '#2563eb';
        $new_input['widget_position']=isset($input['widget_position']) && $input['widget_position']==='left' ? 'left' : 'right';
        $new_input['user_bubble_text_color']=isset($input['user_bubble_text_color']) && preg_match('/^#[0-9a-fA-F]{6}$/',$input['user_bubble_text_color']) ? sanitize_text_field($input['user_bubble_text_color']) : '#ffffff';
        $new_input['header_bg_color']=isset($input['header_bg_color']) && preg_match('/^#[0-9a-fA-F]{6}$/',$input['header_bg_color']) ? sanitize_text_field($input['header_bg_color']) : '#ffffff';
        $new_input['bot_bubble_bg_color']=isset($input['bot_bubble_bg_color']) && preg_match('/^#[0-9a-fA-F]{6}$/',$input['bot_bubble_bg_color']) ? sanitize_text_field($input['bot_bubble_bg_color']) : '#ffffff';
        $new_input['widget_corner_radius']=isset($input['widget_corner_radius']) && in_array($input['widget_corner_radius'],['sharp','rounded','very_rounded'],true) ? $input['widget_corner_radius'] : 'rounded';
        $new_input['business_hours_enabled']=isset($input['business_hours_enabled']) && $input['business_hours_enabled']==='yes' ? 'yes' : 'no';
        $new_input['business_hours_start']=isset($input['business_hours_start']) && preg_match('/^\d{2}:\d{2}$/',$input['business_hours_start']) ? $input['business_hours_start'] : '09:00';
        $new_input['business_hours_end']=isset($input['business_hours_end']) && preg_match('/^\d{2}:\d{2}$/',$input['business_hours_end']) ? $input['business_hours_end'] : '17:00';
        $new_input['business_hours_days']=isset($input['business_hours_days']) && is_array($input['business_hours_days']) ? array_map('sanitize_text_field', $input['business_hours_days']) : ['1','2','3','4','5'];
        $new_input['offline_message']=isset($input['offline_message']) ? sanitize_textarea_field($input['offline_message']) : '';
        $new_input['human_handoff_email']=isset($input['human_handoff_email']) && is_email($input['human_handoff_email']) ? sanitize_email($input['human_handoff_email']) : '';
        $new_input['theme_mode']=isset($input['theme_mode']) && in_array($input['theme_mode'],['light','dark','auto'],true) ? $input['theme_mode'] : 'light';
        $new_input['phone_number']=isset($input['phone_number']) ? sanitize_text_field($input['phone_number']) : '';
        $new_input['email_address']=isset($input['email_address']) ? sanitize_email($input['email_address']) : '';
        $new_input['whatsapp_number']=isset($input['whatsapp_number']) ? sanitize_text_field($input['whatsapp_number']) : '';
        $new_input['social_links']=$this->process_social_links($input);
        $new_input['agent_image']=isset($input['agent_image']) ? esc_url_raw($input['agent_image']) : '';
        $new_input['chatbot_image']=isset($input['chatbot_image']) ? esc_url_raw($input['chatbot_image']) : '';
        $new_input['chatbot_icon_choice']=isset($input['chatbot_icon_choice']) && in_array($input['chatbot_icon_choice'], ['robot','bubble','assistant','spark','custom'], true) ? $input['chatbot_icon_choice'] : 'robot';
        $new_input['chatbox_main_header_title']=isset($input['chatbox_main_header_title']) ? sanitize_text_field($input['chatbox_main_header_title']) : '';
        $new_input['welcome_message']=isset($input['welcome_message']) ? sanitize_textarea_field($input['welcome_message']) : '';
        $new_input['welcome_message_below']=isset($input['welcome_message_below']) ? sanitize_text_field($input['welcome_message_below']) : '';
        $new_input['chat_with_ai']=$this->process_chatbox_apper_field($input,'chat_with_ai');
        $new_input['find_jobs']=$this->process_chatbox_apper_field($input,'find_jobs');
        $new_input['cv_analysis']=$this->process_chatbox_apper_field($input,'cv_analysis');
        $new_input['interview_with_ai']=$this->process_chatbox_apper_field($input,'interview_with_ai');
        $new_input['chat_welcome_message']=isset($input['chat_welcome_message']) ? sanitize_text_field($input['chat_welcome_message']) : '';
        $new_input['jobs_welcome_message']=isset($input['jobs_welcome_message']) ? sanitize_text_field($input['jobs_welcome_message']) : '';
        $new_input['cv_welcome_message']=isset($input['cv_welcome_message']) ? sanitize_text_field($input['cv_welcome_message']) : '';
        $new_input['interview_welcome_message']=isset($input['interview_welcome_message']) ? sanitize_text_field($input['interview_welcome_message']) : '';
        $new_input['extra_fields']=$this->process_chatbox_extra_fields($input);
        $new_input['chat_expire']=isset($input['chat_expire']) ? absint($input['chat_expire']) : '';
        $new_input['suggested_questions']=isset($input['suggested_questions']) ? sanitize_textarea_field($input['suggested_questions']) : '';

        // Home Screen: banner
        $new_input['banner_image']=isset($input['banner_image']) ? esc_url_raw($input['banner_image']) : '';
        $new_input['banner_title']=isset($input['banner_title']) ? sanitize_text_field($input['banner_title']) : '';
        $new_input['banner_description']=isset($input['banner_description']) ? sanitize_textarea_field($input['banner_description']) : '';
        $new_input['banner_bg_color']=isset($input['banner_bg_color']) && preg_match('/^#[0-9a-fA-F]{6}$/',$input['banner_bg_color']) ? sanitize_text_field($input['banner_bg_color']) : '#2563eb';
        $new_input['banner_text_color']=isset($input['banner_text_color']) && preg_match('/^#[0-9a-fA-F]{6}$/',$input['banner_text_color']) ? sanitize_text_field($input['banner_text_color']) : '#ffffff';

        // Home Screen: menu
        $new_input['help_center_enabled']=isset($input['help_center_enabled']) && $input['help_center_enabled']==='yes' ? 'yes' : 'no';
        $new_input['help_center_menu_label']=isset($input['help_center_menu_label']) ? sanitize_text_field($input['help_center_menu_label']) : '';
        $new_input['live_chat_menu_label']=isset($input['live_chat_menu_label']) ? sanitize_text_field($input['live_chat_menu_label']) : '';

        // Home Screen: Live Chat with Human
        $new_input['live_chat_enabled']=isset($input['live_chat_enabled']) && $input['live_chat_enabled']==='yes' ? 'yes' : 'no';
        $new_input['live_chat_method']=isset($input['live_chat_method']) && in_array($input['live_chat_method'],['whatsapp','messenger','tawkto','custom'],true) ? $input['live_chat_method'] : 'whatsapp';
        $new_input['messenger_username']=isset($input['messenger_username']) ? sanitize_text_field($input['messenger_username']) : '';
        $new_input['tawkto_url']=isset($input['tawkto_url']) ? esc_url_raw($input['tawkto_url']) : '';
        $new_input['live_chat_custom_url']=isset($input['live_chat_custom_url']) ? esc_url_raw($input['live_chat_custom_url']) : '';

        // Add form destination email with validation
        if (isset($input['form_destination_email']) && !empty($input['form_destination_email'])) {
            $email = sanitize_email($input['form_destination_email']);
            if (is_email($email)) {
                $new_input['form_destination_email'] = $email;
            } else {
                add_settings_error('leorickey_options', 'invalid_form_email', __('Invalid form destination email address. Please enter a valid email.', 'leorickey'), 'error');
                $new_input['form_destination_email'] = '';
            }
        } else {
            $new_input['form_destination_email'] = '';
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
        echo '<p>' . __('Detected forms on your website:', 'leorickey') . '</p>';
        
        // Get forms from scanner
        $form_scanner = new Leorickey_Form_Scanner();
        $forms = $form_scanner->get_available_forms();
        
        if (empty($forms)) {
            echo '<p><em>' . __('No forms detected. Click "Scan Forms" to search for forms on your website.', 'leorickey') . '</em></p>';
        } else {
            echo '<table class="widefat fixed striped">';
            echo '<thead><tr><th>' . __('Form Title', 'leorickey') . '</th><th>' . __('Plugin', 'leorickey') . '</th><th>' . __('Fields', 'leorickey') . '</th><th>' . __('Status', 'leorickey') . '</th></tr></thead>';
            echo '<tbody>';
            
            foreach ($forms as $form) {
                $status_class = $form->status === 'active' ? 'active' : 'inactive';
                echo '<tr class="form-row-' . $status_class . '">';
                echo '<td><strong>' . esc_html($form->form_title) . '</strong></td>';
                echo '<td>' . esc_html($form->form_plugin) . '</td>';
                echo '<td>' . esc_html($form->fields) . '</td>';
                echo '<td><span class="status-' . $status_class . '">' . ucfirst($form->status) . '</span></td>';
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
}
