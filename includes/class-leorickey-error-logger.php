<?php
/**
 * Records plugin-specific errors (network failures, malformed API
 * responses, DB write failures, unhandled exceptions) to a dedicated
 * database table, with an admin page to view, filter, search, clear,
 * and download them. This is separate from PHP's own error_log(),
 * which the plugin still uses in a few places as a low-level fallback -
 * this is the user-facing, filterable record an admin can review
 * without server log access.
 */
class Leorickey_Error_Logger {

    const TABLE = 'leorickey_error_logs';
    const PER_PAGE = 30;
    const RETENTION_DAYS = 30;
    const MAX_ROWS = 5000;

    /** Severities this feature supports. */
    private static $severities = array('error', 'warning', 'notice');

    /**
     * Substrings that mark a context array key as sensitive - matched
     * loosely (via strpos) so variants like 'api_key', 'apiKey',
     * 'user_password' etc. are all caught.
     */
    private static $redacted_keys = array('key', 'password', 'pass', 'secret', 'token', 'auth', 'nonce', 'credential', 'email', 'phone');

    public function __construct() {
        add_action('admin_menu', array($this, 'add_menu'));
        add_action('wp_ajax_leorickey_clear_error_logs', array($this, 'handle_clear_logs'));
        add_action('wp_ajax_leorickey_download_error_logs', array($this, 'handle_download_logs'));
        // Reuses the plugin's existing daily housekeeping cron event
        // (see Leorickey_Activation) instead of scheduling a second one.
        add_action('leorickey_retention_cleanup', array(__CLASS__, 'rotate_old_logs'));
    }

    /**
     * Records one plugin error. Call this from an existing catch/is_wp_error
     * branch when the failure is something an admin should be able to see
     * and search from the dashboard, not just the server's PHP error log.
     * Never pass API keys, tokens, or visitor-identifying content (chat
     * messages, CV text, names/emails) - context keys that look sensitive
     * are stripped automatically as a second line of defense, but the
     * caller must not rely on that alone.
     *
     * @param string $severity  One of 'error', 'warning', 'notice'.
     * @param string $message   Human-readable error message.
     * @param array  $context   Optional small set of extra diagnostic data.
     * @param string $file      Source file - pass __FILE__ from the caller.
     * @param string $function  Source function/method - pass __METHOD__ from the caller.
     */
    public static function log($severity, $message, $context = array(), $file = '', $function = '') {
        global $wpdb;

        $severity = in_array($severity, self::$severities, true) ? $severity : 'error';
        $context = self::redact_context($context);
        $context_json = !empty($context) ? wp_json_encode($context) : '';

        $wpdb->insert(
            $wpdb->prefix . self::TABLE,
            array(
                'severity'        => $severity,
                'source_file'     => mb_substr(self::relative_path($file), 0, 255),
                'source_function' => mb_substr((string) $function, 0, 255),
                'message'         => mb_substr(self::scrub_value((string) $message), 0, 1000),
                'context'         => mb_substr((string) $context_json, 0, 2000),
            )
        );
    }

    /**
     * Strips the plugin's own directory prefix so stored paths don't leak
     * the full server filesystem layout and stay stable across environments.
     */
    private static function relative_path($file) {
        if (empty($file)) {
            return '';
        }
        if (defined('LEORICKEY_PLUGIN_DIR') && strpos($file, LEORICKEY_PLUGIN_DIR) === 0) {
            return substr($file, strlen(LEORICKEY_PLUGIN_DIR));
        }
        return basename($file);
    }

    /**
     * Recursively drops any context key that looks like a secret or
     * piece of visitor-identifying data, and truncates/stringifies the
     * rest, before it's ever written to the database.
     */
    private static function redact_context($context) {
        if (!is_array($context)) {
            return array();
        }
        $clean = array();
        foreach ($context as $key => $value) {
            $key_lower = strtolower((string) $key);
            $is_sensitive = false;
            foreach (self::$redacted_keys as $needle) {
                if (strpos($key_lower, $needle) !== false) {
                    $is_sensitive = true;
                    break;
                }
            }
            if ($is_sensitive) {
                $clean[$key] = '[redacted]';
                continue;
            }
            if (is_array($value)) {
                $clean[$key] = self::redact_context($value);
            } elseif (is_scalar($value) || null === $value) {
                $clean[$key] = mb_substr(self::scrub_value((string) $value), 0, 300);
            }
            // Objects/resources are dropped rather than risking an un-redacted dump.
        }
        return $clean;
    }

    /**
     * Belt-and-suspenders scrub applied to every string that reaches the
     * log, regardless of which context key it came from: masks anything
     * shaped like an API key, a Bearer token, or an email address.
     */
    private static function scrub_value($value) {
        $value = preg_replace('/\b(sk|sess|pk)-[A-Za-z0-9_\-]{16,}\b/', '[redacted-key]', $value);
        $value = preg_replace('/\bBearer\s+[A-Za-z0-9._\-]+\b/i', 'Bearer [redacted]', $value);
        $value = preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', '[redacted-email]', $value);
        return $value;
    }

    /**
     * Deletes log rows older than the retention window, then caps the
     * total row count as a safety net against a runaway error loop
     * filling the table within a single day.
     */
    public static function rotate_old_logs() {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        $wpdb->query($wpdb->prepare(
            "DELETE FROM $table WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
            self::RETENTION_DAYS
        ));

        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table");
        if ($total > self::MAX_ROWS) {
            $excess = $total - self::MAX_ROWS;
            $wpdb->query($wpdb->prepare("DELETE FROM $table ORDER BY id ASC LIMIT %d", $excess));
        }
    }

    public function add_menu() {
        add_submenu_page(
            'leorickey-ai',
            __('Error Logs', 'leorickey'),
            __('Error Logs', 'leorickey'),
            'manage_options',
            'leorickey-error-logs',
            array($this, 'render_page')
        );
    }

    private function get_filtered_logs($severity, $search, $paged) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $per_page = self::PER_PAGE;
        $offset = ($paged - 1) * $per_page;

        $where = array('1=1');
        $params = array();

        if (!empty($severity) && in_array($severity, self::$severities, true)) {
            $where[] = 'severity = %s';
            $params[] = $severity;
        }
        if (!empty($search)) {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where[] = '(message LIKE %s OR source_file LIKE %s OR source_function LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $where_sql = implode(' AND ', $where);

        $count_sql = "SELECT COUNT(*) FROM $table WHERE $where_sql";
        $total = !empty($params) ? (int) $wpdb->get_var($wpdb->prepare($count_sql, $params)) : (int) $wpdb->get_var($count_sql);

        $rows_sql = "SELECT * FROM $table WHERE $where_sql ORDER BY id DESC LIMIT %d OFFSET %d";
        $rows_params = array_merge($params, array($per_page, $offset));
        $rows = $wpdb->get_results($wpdb->prepare($rows_sql, $rows_params));

        return array('rows' => $rows, 'total' => $total);
    }

    public function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'leorickey'));
        }

        $severity = isset($_GET['severity']) ? sanitize_text_field(wp_unslash($_GET['severity'])) : '';
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $paged = isset($_GET['paged']) ? max(1, (int) $_GET['paged']) : 1;

        $result = $this->get_filtered_logs($severity, $search, $paged);
        $rows = $result['rows'];
        $total = $result['total'];
        $total_pages = (int) ceil($total / self::PER_PAGE);
        $severity_colors = array('error' => '#dc2626', 'warning' => '#d97706', 'notice' => '#2563eb');
        $logs_nonce = wp_create_nonce('leorickey_error_logs_nonce');
        ?>
        <div class="wrap leorickey-plugin-page leorickey-error-logs-wrapper">
            <h1 class="wp-heading-inline"><?php esc_html_e('Error Logs', 'leorickey'); ?> <span class="leorickey-version-badge">v<?php echo esc_html(LEORICKEY_VERSION); ?></span></h1>
            <p class="description"><?php esc_html_e('Plugin-specific errors only (API failures, database write failures, unhandled exceptions). Entries older than 30 days are removed automatically.', 'leorickey'); ?></p>

            <form method="get" style="margin:15px 0;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                <input type="hidden" name="page" value="leorickey-error-logs" />
                <select name="severity">
                    <option value=""><?php esc_html_e('All Severities', 'leorickey'); ?></option>
                    <option value="error" <?php selected($severity, 'error'); ?>><?php esc_html_e('Error', 'leorickey'); ?></option>
                    <option value="warning" <?php selected($severity, 'warning'); ?>><?php esc_html_e('Warning', 'leorickey'); ?></option>
                    <option value="notice" <?php selected($severity, 'notice'); ?>><?php esc_html_e('Notice', 'leorickey'); ?></option>
                </select>
                <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search message, file, function...', 'leorickey'); ?>" class="regular-text" />
                <button type="submit" class="button"><?php esc_html_e('Filter', 'leorickey'); ?></button>
                <?php if ('' !== $severity || '' !== $search) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=leorickey-error-logs')); ?>" class="button"><?php esc_html_e('Reset', 'leorickey'); ?></a>
                <?php endif; ?>
                <span style="flex:1;"></span>
                <button type="button" id="leorickey-download-logs" class="button"><?php esc_html_e('Download Logs', 'leorickey'); ?></button>
                <button type="button" id="leorickey-clear-logs" class="button button-secondary"><?php esc_html_e('Clear All Logs', 'leorickey'); ?></button>
            </form>

            <?php if (empty($rows)) : ?>
                <p class="description"><?php esc_html_e('No error log entries found.', 'leorickey'); ?></p>
            <?php else : ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width:150px;"><?php esc_html_e('Time', 'leorickey'); ?></th>
                        <th style="width:90px;"><?php esc_html_e('Severity', 'leorickey'); ?></th>
                        <th><?php esc_html_e('Message', 'leorickey'); ?></th>
                        <th style="width:220px;"><?php esc_html_e('Source', 'leorickey'); ?></th>
                        <th style="width:220px;"><?php esc_html_e('Context', 'leorickey'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row) : ?>
                    <?php $color = isset($severity_colors[$row->severity]) ? $severity_colors[$row->severity] : '#666'; ?>
                    <tr>
                        <td><?php echo esc_html($row->created_at); ?></td>
                        <td><span style="color:<?php echo esc_attr($color); ?>;font-weight:600;"><?php echo esc_html(ucfirst($row->severity)); ?></span></td>
                        <td><?php echo esc_html($row->message); ?></td>
                        <td><code><?php echo esc_html($row->source_file . ($row->source_function ? ' :: ' . $row->source_function : '')); ?></code></td>
                        <td><code style="white-space:pre-wrap;word-break:break-word;"><?php echo esc_html($row->context); ?></code></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($total_pages > 1) : ?>
                <div class="tablenav bottom">
                    <div class="tablenav-pages">
                        <span class="displaying-num"><?php printf(esc_html(_n('%s item', '%s items', $total, 'leorickey')), esc_html(number_format_i18n($total))); ?></span>
                        <?php
                        echo paginate_links(array(
                            'base'      => add_query_arg('paged', '%#%'),
                            'format'    => '',
                            'prev_text' => __('&laquo;', 'leorickey'),
                            'next_text' => __('&raquo;', 'leorickey'),
                            'total'     => $total_pages,
                            'current'   => $paged,
                        ));
                        ?>
                    </div>
                </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
        <script>
        jQuery(document).ready(function($) {
            var leorickeyErrorLogsNonce = '<?php echo esc_js($logs_nonce); ?>';

            $('#leorickey-clear-logs').on('click', function() {
                if (!confirm('<?php echo esc_js(__('Clear all error log entries? This cannot be undone.', 'leorickey')); ?>')) { return; }
                var $btn = $(this);
                $btn.prop('disabled', true);
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: { action: 'leorickey_clear_error_logs', nonce: leorickeyErrorLogsNonce },
                    success: function(response) {
                        if (response.success) {
                            location.reload();
                        } else {
                            alert((response.data && response.data.message) || 'Failed to clear logs.');
                            $btn.prop('disabled', false);
                        }
                    },
                    error: function() {
                        alert('Failed to clear logs.');
                        $btn.prop('disabled', false);
                    }
                });
            });

            $('#leorickey-download-logs').on('click', function() {
                var $btn = $(this);
                $btn.prop('disabled', true);
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: { action: 'leorickey_download_error_logs', nonce: leorickeyErrorLogsNonce },
                    success: function(response) {
                        if (response.success) {
                            var blob = new Blob([response.data], { type: 'text/csv' });
                            var url = window.URL.createObjectURL(blob);
                            var a = document.createElement('a');
                            a.href = url;
                            a.download = 'leorickey-error-logs.csv';
                            document.body.appendChild(a);
                            a.click();
                            a.remove();
                            window.URL.revokeObjectURL(url);
                        } else {
                            alert((response.data && response.data.message) || 'Failed to download logs.');
                        }
                        $btn.prop('disabled', false);
                    },
                    error: function() {
                        alert('Failed to download logs.');
                        $btn.prop('disabled', false);
                    }
                });
            });
        });
        </script>
        <?php
    }

    public function handle_clear_logs() {
        check_ajax_referer('leorickey_error_logs_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions.', 'leorickey')));
        }
        global $wpdb;
        $wpdb->query('TRUNCATE TABLE ' . $wpdb->prefix . self::TABLE);
        wp_send_json_success(array('message' => __('Error logs cleared.', 'leorickey')));
    }

    public function handle_download_logs() {
        check_ajax_referer('leorickey_error_logs_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions.', 'leorickey')));
        }
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $rows = $wpdb->get_results("SELECT created_at, severity, source_file, source_function, message, context FROM $table ORDER BY id DESC");

        $csv_data = array();
        $csv_data[] = array('Time', 'Severity', 'Source File', 'Source Function', 'Message', 'Context');
        foreach ($rows as $row) {
            $csv_data[] = array($row->created_at, $row->severity, $row->source_file, $row->source_function, $row->message, $row->context);
        }

        $output = fopen('php://temp', 'r+');
        foreach ($csv_data as $line) {
            fputcsv($output, $line);
        }
        rewind($output);
        $csv_content = stream_get_contents($output);
        fclose($output);

        wp_send_json_success($csv_content);
    }
}
