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
            'message' => sanitize_textarea_field((string) $message),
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
            foreach (self::$redact_keys as $redact_key) {
                if (stripos((string) $key, $redact_key) !== false) {
                    $value = '[redacted]';
                    break;
                }
            }
            if (is_string($value) && mb_strlen($value) > 500) {
                $value = mb_substr($value, 0, 500) . '…';
            } elseif (is_array($value)) {
                $value = self::redact($value);
            }
            $context[$key] = $value;
        }
        return $context;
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
