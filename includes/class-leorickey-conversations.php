<?php
/**
 * Phase 2 conversation-level layer. leorickey_chat_history stays the
 * message-level source of truth (unchanged); this class only maintains
 * leorickey_conversations, a one-row-per-session aggregate/enrichment
 * view of it (visitor snapshot, device/country, running totals, and
 * admin-only fields chat_history has no room for: AI summary,
 * important flag, notes). Populated via the 'leorickey_message_persisted'
 * action fired from Leorickey_Handler::persist_message(), so this class
 * never needs to duplicate message-writing logic.
 */
class Leorickey_Conversations {
    public function __construct() {
        add_action('leorickey_message_persisted', array($this, 'on_message_persisted'), 10, 7);
        add_action('leorickey_feedback_recorded', array($this, 'on_feedback_recorded'), 10, 3);
        add_action('wp_ajax_leorickey_mark_important', array($this, 'ajax_mark_important'));
        add_action('wp_ajax_leorickey_save_conversation_notes', array($this, 'ajax_save_notes'));
        add_action('wp_ajax_leorickey_delete_conversation', array($this, 'ajax_delete_conversation'));
        add_action('wp_ajax_leorickey_export_conversations_csv', array($this, 'ajax_export_csv'));
        add_action('wp_ajax_leorickey_generate_conversation_summary', array($this, 'ajax_generate_summary'));
        add_action('admin_post_leorickey_export_conversation_pdf', array($this, 'export_conversation_pdf'));
    }

    /**
     * Lightweight, dependency-free User-Agent parsing (device/browser/OS)
     * plus a best-effort country from a CDN-supplied header if present
     * (e.g. Cloudflare's CF-IPCountry). No external geoip API call - no
     * added network dependency, cost, or per-visitor outbound request.
     */
    public static function detect_visitor_meta() {
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';

        $device = 'Desktop';
        if (preg_match('/iPad|Tablet(?!.*Mobile)/i', $user_agent)) {
            $device = 'Tablet';
        } elseif (preg_match('/Mobi|Android|iPhone/i', $user_agent)) {
            $device = 'Mobile';
        }

        $browser = 'Unknown';
        if (preg_match('/Edg\//i', $user_agent)) { $browser = 'Edge'; }
        elseif (preg_match('/OPR\/|Opera/i', $user_agent)) { $browser = 'Opera'; }
        elseif (preg_match('/Firefox\//i', $user_agent)) { $browser = 'Firefox'; }
        elseif (preg_match('/Chrome\//i', $user_agent) && !preg_match('/Chromium/i', $user_agent)) { $browser = 'Chrome'; }
        elseif (preg_match('/Safari\//i', $user_agent) && !preg_match('/Chrome/i', $user_agent)) { $browser = 'Safari'; }

        $os = 'Unknown';
        if (preg_match('/Windows/i', $user_agent)) { $os = 'Windows'; }
        elseif (preg_match('/Android/i', $user_agent)) { $os = 'Android'; }
        elseif (preg_match('/iPhone|iPad|iOS/i', $user_agent)) { $os = 'iOS'; }
        elseif (preg_match('/Mac OS X/i', $user_agent)) { $os = 'macOS'; }
        elseif (preg_match('/Linux/i', $user_agent)) { $os = 'Linux'; }

        $country = '';
        foreach (array('HTTP_CF_IPCOUNTRY', 'HTTP_X_COUNTRY_CODE') as $header) {
            if (!empty($_SERVER[$header])) {
                $country = sanitize_text_field(wp_unslash($_SERVER[$header]));
                break;
            }
        }

        return array('device' => $device, 'browser' => $browser, 'os' => $os, 'country' => $country);
    }

    public function on_message_persisted($identifier, $session_id, $role, $message, $mode, $token_usage, $response_time_ms) {
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_conversations';
        $existing_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE identifier = %s AND session_id = %s", $identifier, $session_id));
        $now = current_time('mysql');

        if ($existing_id) {
            $wpdb->query($wpdb->prepare(
                "UPDATE $table SET last_activity = %s, total_messages = total_messages + 1, token_usage_total = token_usage_total + %d, duration_seconds = GREATEST(duration_seconds, TIMESTAMPDIFF(SECOND, started_at, %s)) WHERE id = %d",
                $now, (int) $token_usage, $now, (int) $existing_id
            ));
            return;
        }

        $meta = self::detect_visitor_meta();
        $visitor = $this->lookup_visitor($identifier);
        $wpdb->insert($table, array(
            'identifier' => $identifier,
            'session_id' => $session_id,
            'visitor_name' => $visitor['name'],
            'visitor_email' => $visitor['email'],
            'visitor_phone' => $visitor['phone'],
            'feature' => $mode,
            'country' => $meta['country'],
            'device' => $meta['device'],
            'browser' => $meta['browser'],
            'os' => $meta['os'],
            'started_at' => $now,
            'last_activity' => $now,
            'total_messages' => 1,
            'token_usage_total' => (int) $token_usage,
            'duration_seconds' => 0,
        ));
    }

    private function lookup_visitor($identifier) {
        $name = '';
        $email = '';
        if (is_email($identifier)) {
            $email = $identifier;
            global $wpdb;
            $row = $wpdb->get_row($wpdb->prepare("SELECT name FROM {$wpdb->prefix}leorickey_chat_users WHERE email = %s", $identifier));
            if ($row) { $name = $row->name; }
        }
        return array('name' => $name, 'email' => $email, 'phone' => '');
    }

    /**
     * Feedback (👍/👎) is recorded independently by
     * Leorickey_Ajax_Handler::handle_feedback() into leorickey_feedback,
     * which has no session_id column - the 'leorickey_feedback_recorded'
     * action (fired alongside that insert) is what lets this class
     * attribute it to the right conversation without that table needing
     * to change.
     */
    public function on_feedback_recorded($identifier, $session_id, $rating) {
        if (empty($session_id)) { return; }
        global $wpdb;
        $column = ($rating === 'up') ? 'feedback_up' : 'feedback_down';
        $table = $wpdb->prefix . 'leorickey_conversations';
        $wpdb->query($wpdb->prepare("UPDATE $table SET $column = $column + 1 WHERE identifier = %s AND session_id = %s", $identifier, $session_id));
    }

    private static function build_where($args) {
        global $wpdb;
        $where = array('1=1');
        $params = array();

        if (!empty($args['search'])) {
            $like = '%' . $wpdb->esc_like($args['search']) . '%';
            $where[] = '(identifier LIKE %s OR visitor_name LIKE %s OR visitor_email LIKE %s)';
            array_push($params, $like, $like, $like);
        }
        if (!empty($args['visitor'])) {
            $where[] = 'visitor_name LIKE %s';
            $params[] = '%' . $wpdb->esc_like($args['visitor']) . '%';
        }
        if (!empty($args['email'])) {
            $where[] = '(visitor_email LIKE %s OR identifier LIKE %s)';
            $like = '%' . $wpdb->esc_like($args['email']) . '%';
            array_push($params, $like, $like);
        }
        if (!empty($args['feature'])) {
            $where[] = 'feature = %s';
            $params[] = $args['feature'];
        }
        if (!empty($args['date_from'])) {
            $where[] = 'started_at >= %s';
            $params[] = $args['date_from'] . ' 00:00:00';
        }
        if (!empty($args['date_to'])) {
            $where[] = 'started_at <= %s';
            $params[] = $args['date_to'] . ' 23:59:59';
        }
        if (!empty($args['feedback'])) {
            if ($args['feedback'] === 'up') { $where[] = 'feedback_up > 0'; }
            elseif ($args['feedback'] === 'down') { $where[] = 'feedback_down > 0'; }
        }
        if (!empty($args['important'])) {
            $where[] = 'is_important = 1';
        }

        return array(implode(' AND ', $where), $params);
    }

    public static function query_conversations($args = array()) {
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_conversations';
        list($where_sql, $params) = self::build_where($args);
        $limit = isset($args['limit']) ? max(1, (int) $args['limit']) : 20;
        $offset = isset($args['offset']) ? max(0, (int) $args['offset']) : 0;
        $sql = "SELECT * FROM $table WHERE $where_sql ORDER BY last_activity DESC LIMIT %d OFFSET %d";
        $params[] = $limit;
        $params[] = $offset;
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }

    public static function count_conversations($args = array()) {
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_conversations';
        list($where_sql, $params) = self::build_where($args);
        $sql = "SELECT COUNT(*) FROM $table WHERE $where_sql";
        if (empty($params)) {
            return (int) $wpdb->get_var($sql);
        }
        return (int) $wpdb->get_var($wpdb->prepare($sql, $params));
    }

    public function ajax_mark_important() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) { wp_send_json_error(array('message' => 'Permission denied.')); return; }
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $important = (isset($_POST['important']) && $_POST['important'] === '1') ? 1 : 0;
        if ($id <= 0) { wp_send_json_error(array('message' => 'Invalid conversation.')); return; }
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'leorickey_conversations', array('is_important' => $important), array('id' => $id));
        wp_send_json_success(array('message' => $important ? 'Marked as important.' : 'Unmarked.'));
    }

    public function ajax_save_notes() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) { wp_send_json_error(array('message' => 'Permission denied.')); return; }
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $notes = isset($_POST['notes']) ? sanitize_textarea_field(wp_unslash($_POST['notes'])) : '';
        if ($id <= 0) { wp_send_json_error(array('message' => 'Invalid conversation.')); return; }
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'leorickey_conversations', array('admin_notes' => $notes), array('id' => $id));
        wp_send_json_success(array('message' => 'Notes saved.'));
    }

    /**
     * Deletes both the conversation row and its underlying chat_history
     * messages - the "original conversation content" itself is never
     * modified while it exists (only deleted outright), per spec.
     */
    public function ajax_delete_conversation() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) { wp_send_json_error(array('message' => 'Permission denied.')); return; }
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        if ($id <= 0) { wp_send_json_error(array('message' => 'Invalid conversation.')); return; }
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_conversations';
        $convo = $wpdb->get_row($wpdb->prepare("SELECT identifier, session_id FROM $table WHERE id = %d", $id));
        if (!$convo) { wp_send_json_error(array('message' => 'Conversation not found.')); return; }
        $wpdb->delete($wpdb->prefix . 'leorickey_chat_history', array('identifier' => $convo->identifier, 'session_id' => $convo->session_id));
        $wpdb->delete($table, array('id' => $id));
        wp_send_json_success(array('message' => 'Conversation deleted.'));
    }

    public function ajax_export_csv() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) { wp_send_json_error(array('message' => 'Permission denied.')); return; }
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_conversations';
        $rows = $wpdb->get_results("SELECT * FROM $table ORDER BY last_activity DESC LIMIT 2000");

        $output = fopen('php://temp', 'r+');
        fputcsv($output, array('ID', 'Visitor', 'Email', 'Session', 'Feature', 'Country', 'Device', 'Browser', 'Started', 'Last Activity', 'Messages', 'Tokens', 'Duration (s)', 'Feedback Up', 'Feedback Down', 'Important', 'AI Summary', 'Admin Notes'));
        foreach ($rows as $r) {
            fputcsv($output, array($r->id, $r->visitor_name, $r->visitor_email ?: $r->identifier, $r->session_id, $r->feature, $r->country, $r->device, $r->browser, $r->started_at, $r->last_activity, $r->total_messages, $r->token_usage_total, $r->duration_seconds, $r->feedback_up, $r->feedback_down, $r->is_important ? 'Yes' : 'No', $r->ai_summary, $r->admin_notes));
        }
        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);
        wp_send_json_success($csv);
    }

    /**
     * Export PDF: no PDF-writing library exists in this plugin's
     * dependencies (smalot/pdfparser only READS PDFs; phpoffice/phpword
     * only writes DOCX) and adding a new dependency wasn't warranted for
     * one feature. Opens a clean, print-ready HTML view instead and
     * triggers the browser's native print dialog, where "Save as PDF"
     * produces an equivalent result with zero added dependencies.
     */
    public function export_conversation_pdf() {
        if (!current_user_can('manage_options')) { wp_die(esc_html__('Permission denied.', 'leorickey')); }
        check_admin_referer('leorickey_export_conversation_pdf');
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        global $wpdb;
        $convo = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}leorickey_conversations WHERE id = %d", $id));
        if (!$convo) { wp_die(esc_html__('Conversation not found.', 'leorickey')); }
        $messages = $wpdb->get_results($wpdb->prepare(
            "SELECT role, message, created_at FROM {$wpdb->prefix}leorickey_chat_history WHERE identifier = %s AND session_id = %s ORDER BY id ASC",
            $convo->identifier, $convo->session_id
        ));
        nocache_headers();
        header('Content-Type: text/html; charset=utf-8');
        ?>
        <!doctype html>
        <html>
        <head>
        <meta charset="utf-8">
        <title><?php echo esc_html__('Conversation Export', 'leorickey'); ?></title>
        <style>
            body{font-family:-apple-system,Segoe UI,Roboto,sans-serif;padding:24px;color:#111827;max-width:800px;margin:0 auto;}
            .leorickey-export-msg{margin-bottom:12px;padding:10px 14px;border-radius:8px;}
            .leorickey-export-user{background:#eef2ff;}
            .leorickey-export-assistant{background:#f9fafb;border:1px solid #eee;}
            .leorickey-export-meta{color:#6b7280;font-size:12px;margin-bottom:20px;}
            .leorickey-export-print-btn{margin-bottom:16px;padding:8px 16px;border-radius:8px;border:1px solid #4f46e5;background:#4f46e5;color:#fff;cursor:pointer;}
            @media print { .leorickey-export-print-btn{display:none;} }
        </style>
        </head>
        <body>
        <button type="button" class="leorickey-export-print-btn" onclick="window.print();"><?php echo esc_html__('Print / Save as PDF', 'leorickey'); ?></button>
        <h1><?php echo esc_html__('Conversation', 'leorickey') . ' - ' . esc_html($convo->visitor_name ?: $convo->identifier); ?></h1>
        <div class="leorickey-export-meta">
            <?php echo esc_html(sprintf('Email: %s | Feature: %s | Started: %s | Messages: %d', $convo->visitor_email ?: $convo->identifier, $convo->feature, $convo->started_at, $convo->total_messages)); ?>
        </div>
        <?php foreach ($messages as $m): ?>
            <div class="leorickey-export-msg leorickey-export-<?php echo esc_attr($m->role); ?>">
                <b><?php echo esc_html(ucfirst($m->role)); ?></b> &middot; <?php echo esc_html($m->created_at); ?><br>
                <?php echo wp_kses_post($m->message); ?>
            </div>
        <?php endforeach; ?>
        </body>
        </html>
        <?php
        exit;
    }

    public function ajax_generate_summary() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) { wp_send_json_error(array('message' => 'Permission denied.')); return; }
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        if ($id <= 0) { wp_send_json_error(array('message' => 'Invalid conversation.')); return; }
        $summary = self::generate_summary_for_conversation($id);
        if (is_wp_error($summary)) { wp_send_json_error(array('message' => $summary->get_error_message())); return; }
        wp_send_json_success(array('message' => 'Summary generated.', 'summary' => $summary));
    }

    /**
     * Reuses Leorickey_Handler::make_request() (the same method that
     * powers live chat replies) rather than a second OpenAI client -
     * this is the only new AI call Phase 2 introduces, and it's
     * admin-triggered/post-hoc, never part of the live visitor response.
     */
    public static function generate_summary_for_conversation($id) {
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_conversations';
        $convo = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id));
        if (!$convo) { return new WP_Error('not_found', __('Conversation not found.', 'leorickey')); }

        $messages = $wpdb->get_results($wpdb->prepare(
            "SELECT role, message FROM {$wpdb->prefix}leorickey_chat_history WHERE identifier = %s AND session_id = %s ORDER BY id ASC LIMIT 40",
            $convo->identifier, $convo->session_id
        ));
        if (count($messages) < 2) { return new WP_Error('too_short', __('Not enough messages to summarize yet.', 'leorickey')); }

        $transcript = '';
        foreach ($messages as $m) { $transcript .= ucfirst($m->role) . ': ' . $m->message . "\n"; }
        $transcript = mb_substr($transcript, 0, 6000);

        $handler = new Leorickey_Handler();
        $api_messages = array(
            array('role' => 'system', 'content' => 'Summarize the following support conversation in 2-3 short, factual sentences for an internal admin dashboard. Focus on what the visitor wanted and the outcome. No opinions, no markdown.'),
            array('role' => 'user', 'content' => $transcript),
        );
        $summary = $handler->make_request($api_messages, array('max_tokens' => 200, 'temperature' => 0.3));
        if (is_wp_error($summary)) { return $summary; }

        $summary = sanitize_textarea_field(trim($summary));
        $wpdb->update($table, array('ai_summary' => $summary), array('id' => $id));
        return $summary;
    }

    /**
     * Cron callback - bounded batch (20/run), only for conversations
     * that have gone quiet for 30+ minutes and don't have a summary yet,
     * so this never interrupts an active chat and never re-summarizes
     * the same conversation twice.
     */
    public static function generate_pending_summaries() {
        $options = get_option('leorickey_options');
        if (empty($options['api_key'])) { return; }
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_conversations';
        $ids = $wpdb->get_col(
            "SELECT id FROM $table WHERE (ai_summary IS NULL OR ai_summary = '') AND total_messages >= 2 AND last_activity < DATE_SUB(NOW(), INTERVAL 30 MINUTE) ORDER BY last_activity DESC LIMIT 20"
        );
        foreach ($ids as $id) {
            self::generate_summary_for_conversation((int) $id);
        }
    }
}
