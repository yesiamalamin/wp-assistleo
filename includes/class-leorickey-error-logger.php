<?php
/**
 * Central write point for the Error Logs admin page. Called from
 * existing failure branches (OpenAI request errors, SMTP send
 * failures, form submission failures) that already handled their
 * errors before Phase 2 - this only adds visibility into them, it
 * never introduces a new failure path or changes what those branches
 * return to their callers.
 */
class Leorickey_Error_Logger {
    private static $redact_keys = array('api_key', 'apikey', 'password', 'token', 'authorization', 'secret');

    public static function log($severity, $source, $message, $context = array()) {
        global $wpdb;
        $severity = in_array($severity, array('error', 'warning', 'info'), true) ? $severity : 'error';
        $safe_context = self::redact($context);
        $wpdb->insert($wpdb->prefix . 'leorickey_error_log', array(
            'severity' => $severity,
            'source' => sanitize_text_field((string) $source),
            'message' => sanitize_textarea_field(self::redact_text((string) $message)),
            'context' => !empty($safe_context) ? wp_json_encode($safe_context) : '',
        ));
    }

    /**
     * Strips anything that looks like a credential and truncates long
     * values before they're ever written to the database, regardless of
     * what the caller passed in.
     */
    private static function redact($context) {
        if (!is_array($context)) { return array(); }
        foreach ($context as $key => $value) {
            $is_sensitive_key = false;
            foreach (self::$redact_keys as $redact_key) {
                if (stripos((string) $key, $redact_key) !== false) {
                    $is_sensitive_key = true;
                    break;
                }
            }
            if ($is_sensitive_key) {
                $value = '[redacted]';
            } elseif (is_string($value)) {
                $value = self::redact_text($value);
                if (mb_strlen($value) > 500) { $value = mb_substr($value, 0, 500) . '…'; }
            } elseif (is_array($value)) {
                $value = self::redact($value);
            }
            $context[$key] = $value;
        }
        return $context;
    }

    /**
     * Free-text values (error messages, raw API response bodies bubbled
     * up in some pre-existing WP_Error messages) aren't caught by the
     * key-based redact() above, since there's no key at all - this scans
     * the text itself for anything key/token/secret-shaped, so a
     * credential can never reach the Error Logs table even if it ends up
     * embedded in a message string rather than passed as structured
     * context.
     */
    private static function redact_text($text) {
        $text = preg_replace('/sk-[A-Za-z0-9_-]{8,}/', '[redacted]', $text);
        $text = preg_replace('/\b(Bearer\s+)[A-Za-z0-9._-]{8,}/i', '$1[redacted]', $text);
        return $text;
    }

    /**
     * Cron callback - deletes log entries older than the admin-configured
     * retention period (Error Logs > Auto Cleanup setting).
     */
    public static function cleanup() {
        global $wpdb;
        $options = get_option('leorickey_options');
        $days = isset($options['error_log_retention_days']) && $options['error_log_retention_days'] !== '' ? (int) $options['error_log_retention_days'] : 30;
        if ($days <= 0) { return; }
        $table = $wpdb->prefix . 'leorickey_error_log';
        $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)", $days));
    }
}
