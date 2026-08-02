<?php
class Leorickey_SMTP_Settings {
    public function __construct() {
        add_action('admin_init', array($this, 'register_smtp_settings'));
        add_action('admin_menu', array($this, 'add_smtp_menu'));
        add_action('wp_ajax_leorickey_test_smtp', array($this, 'handle_test_email'));
        add_action('wp_ajax_leorickey_delete_email_log', array($this, 'handle_delete_email_log'));
    }

    public function add_smtp_menu() {
        add_submenu_page(
            'leorickey-ai',
            'SMTP Settings',
            'SMTP Settings',
            'manage_options',
            'leorickey-smtp-settings',
            array($this, 'render_smtp_page')
        );
    }

    public function register_smtp_settings() {
        register_setting('leorickey_smtp_options', 'leorickey_smtp_settings');
        
        add_settings_section(
            'leorickey_smtp_section',
            'SMTP Configuration',
            null,
            'leorickey_smtp_options'
        );

        $this->add_settings_field('host', 'SMTP Host', 'text');
        $this->add_settings_field('port', 'SMTP Port', 'number');
        $this->add_settings_field('username', 'SMTP Username', 'text');
        $this->add_settings_field('password', 'SMTP Password', 'password');
        $this->add_settings_field('from_email', 'From Email', 'email');
        $this->add_settings_field('from_name', 'From Name', 'text');
        $this->add_settings_field('encryption', 'Encryption', 'select', array(
            'none' => 'None',
            'ssl' => 'SSL',
            'tls' => 'TLS'
        ));
    }

    private function add_settings_field($id, $title, $type, $options = array()) {
        add_settings_field(
            'smtp_' . $id,
            $title,
            array($this, 'render_field'),
            'leorickey_smtp_options',
            'leorickey_smtp_section',
            array(
                'id' => $id,
                'type' => $type,
                'options' => $options
            )
        );
    }

    public function render_field($args) {
        $options = get_option('leorickey_smtp_settings');
        $id = $args['id'];
        $type = $args['type'];
        $value = isset($options[$id]) ? $options[$id] : '';
        
        switch($type) {
            case 'select':
                echo '<select name="leorickey_smtp_settings[' . esc_attr($id) . ']">';
                foreach($args['options'] as $key => $label) {
                    echo '<option value="' . esc_attr($key) . '" ' . selected($value, $key, false) . '>' . 
                         esc_html($label) . '</option>';
                }
                echo '</select>';
                break;
                
            default:
                echo '<input type="' . esc_attr($type) . '" name="leorickey_smtp_settings[' . esc_attr($id) . ']" 
                      value="' . esc_attr($value) . '" class="regular-text">';
        }
    }

    public function render_smtp_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.'));
        }
        ?>
        <div class="wrap leorickey-plugin-page leorickey-smtp-wrapper">
            <h1>SMTP Settings <span class="leorickey-version-badge">v<?php echo esc_html(LEORICKEY_VERSION); ?></span></h1>
            <div class="leorickey-dashboard-shell">
                <?php Leorickey_Admin_Settings::render_admin_nav('leorickey-smtp-settings'); ?>
                <div class="leorickey-dashboard-content">
                    <form method="post" action="options.php">
                        <?php
                        settings_fields('leorickey_smtp_options');
                        do_settings_sections('leorickey_smtp_options');
                        submit_button();
                        ?>
                    </form>

                    <div class="smtp-test-section" style="margin-top: 20px;">
                        <h2>Test SMTP Configuration</h2>
                        <input type="email" id="test_email" placeholder="Enter test email address" class="regular-text">
                        <button type="button" id="send_test_email" class="button button-primary">Send Test Email</button>
                        <span class="spinner" style="float:none;margin-left:10px;"></span>
                        <div id="test-result" style="margin-top:10px;"></div>
                    </div>

                    <?php $this->render_email_statistics(); ?>
                    <?php $this->render_failed_emails(); ?>
                </div>
            </div>
        </div>
        <script>
        jQuery(document).ready(function($) {
            $('#send_test_email').on('click', function() {
                var button = $(this);
                var spinner = button.next('.spinner');
                var resultDiv = $('#test-result');
                var testEmail = $('#test_email').val();
                
                if (!testEmail) {
                    resultDiv.html('<div class="notice notice-error"><p>Please enter a test email address.</p></div>');
                    return;
                }
                
                button.prop('disabled', true);
                spinner.css('visibility', 'visible');
                resultDiv.empty();
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'leorickey_test_smtp',
                        nonce: '<?php echo wp_create_nonce('leorickey_test_smtp'); ?>',
                        test_email: testEmail
                    },
                    success: function(response) {
                        if (response.success) {
                            resultDiv.html('<div class="notice notice-success"><p>' + response.data.message + '</p></div>');
                        } else {
                            resultDiv.html('<div class="notice notice-error"><p>' + response.data.message + '</p></div>');
                        }
                    },
                    error: function() {
                        resultDiv.html('<div class="notice notice-error"><p>Server error occurred.</p></div>');
                    },
                    complete: function() {
                        button.prop('disabled', false);
                        spinner.css('visibility', 'hidden');
                    }
                });
            });
        });
        </script>
        <?php
    }

    /**
     * Reads leorickey_email_log, populated by
     * Leorickey_SMTP_Mailer::log_mail_attempt()/log_mail_failure() for
     * every wp_mail() call on the site (this SMTP config already
     * applies globally via phpmailer_init, so the log matches that
     * scope).
     */
    private function render_email_statistics() {
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_email_log';
        $sent = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status = 'sent'");
        $failed = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status = 'failed'");
        $total = $sent + $failed;
        $success_rate = $total > 0 ? round(($sent / $total) * 100) : null;
        ?>
        <div class="leorickey-card" style="margin-top:20px;">
            <h2><?php esc_html_e('Email Statistics', 'leorickey'); ?></h2>
            <div class="leorickey-card-grid">
                <div class="leorickey-stat-card">
                    <span class="leorickey-stat-label"><?php esc_html_e('Total Sent', 'leorickey'); ?></span>
                    <span class="leorickey-stat-value is-good"><?php echo esc_html($sent); ?></span>
                </div>
                <div class="leorickey-stat-card">
                    <span class="leorickey-stat-label"><?php esc_html_e('Total Failed', 'leorickey'); ?></span>
                    <span class="leorickey-stat-value <?php echo $failed > 0 ? 'is-bad' : ''; ?>"><?php echo esc_html($failed); ?></span>
                </div>
                <div class="leorickey-stat-card">
                    <span class="leorickey-stat-label"><?php esc_html_e('Success Rate', 'leorickey'); ?></span>
                    <span class="leorickey-stat-value <?php echo $success_rate !== null && $success_rate < 90 ? 'is-warn' : 'is-good'; ?>"><?php echo $success_rate !== null ? esc_html($success_rate) . '%' : '—'; ?></span>
                </div>
            </div>
        </div>
        <?php
    }

    private function render_failed_emails() {
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_email_log';
        $rows = $wpdb->get_results("SELECT * FROM $table WHERE status = 'failed' ORDER BY sent_at DESC LIMIT 50");
        ?>
        <div class="leorickey-card">
            <h2><?php esc_html_e('Failed Emails', 'leorickey'); ?></h2>
            <?php if (empty($rows)): ?>
                <p class="description"><?php esc_html_e('No failed emails recorded.', 'leorickey'); ?></p>
            <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th><?php esc_html_e('To', 'leorickey'); ?></th><th><?php esc_html_e('Subject', 'leorickey'); ?></th><th><?php esc_html_e('Error', 'leorickey'); ?></th><th><?php esc_html_e('Date', 'leorickey'); ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr data-id="<?php echo esc_attr($r->id); ?>">
                        <td><?php echo esc_html($r->to_email); ?></td>
                        <td><?php echo esc_html($r->subject); ?></td>
                        <td><?php echo esc_html(mb_strimwidth($r->error_message, 0, 120, '...')); ?></td>
                        <td><?php echo esc_html($r->sent_at); ?></td>
                        <td><button type="button" class="button button-small leorickey-delete-email-log-btn" data-id="<?php echo esc_attr($r->id); ?>"><?php esc_html_e('Delete', 'leorickey'); ?></button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <script>
            jQuery(document).ready(function($) {
                $('.leorickey-delete-email-log-btn').on('click', function() {
                    var $row = $(this).closest('tr');
                    $.ajax({
                        url: ajaxurl, type: 'POST',
                        data: { action: 'leorickey_delete_email_log', nonce: '<?php echo wp_create_nonce('leorickey_test_smtp'); ?>', id: $(this).data('id') },
                        success: function(response) { if (response.success) { $row.fadeOut(200, function(){ $row.remove(); }); } }
                    });
                });
            });
            </script>
            <?php endif; ?>
        </div>
        <?php
    }

    public function handle_delete_email_log() {
        check_ajax_referer('leorickey_test_smtp', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Insufficient permissions'));
            return;
        }
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        if ($id <= 0) { wp_send_json_error(array('message' => 'Invalid entry.')); return; }
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'leorickey_email_log', array('id' => $id));
        wp_send_json_success(array('message' => 'Deleted.'));
    }

    public function handle_test_email() {
        check_ajax_referer('leorickey_test_smtp', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Insufficient permissions'));
            return;
        }
        
        $test_email = sanitize_email($_POST['test_email']);
        if (!is_email($test_email)) {
            wp_send_json_error(array('message' => 'Invalid email address'));
            return;
        }

        $smtp_settings = get_option('leorickey_smtp_settings');
        if (empty($smtp_settings['from_email'])) {
            wp_send_json_error(array('message' => 'Please configure the "From Email" in SMTP settings first.'));
            return;
        }
        
        $subject = 'SMTP Test Email from LeoRickey ChatGPT Pro';
        $message = 'This is a test email sent from LeoRickey ChatGPT Pro plugin. If you received this email, your SMTP settings are configured correctly.';
        
        // Set up email headers with From address
        $headers = array(
            'Content-Type: text/plain; charset=UTF-8',
            'From: ' . (!empty($smtp_settings['from_name']) ? $smtp_settings['from_name'] : 'WordPress') . 
                   ' <' . $smtp_settings['from_email'] . '>'
        );
        
        $result = wp_mail($test_email, $subject, $message, $headers);
        
        if ($result) {
            wp_send_json_success(array('message' => 'Test email sent successfully!'));
        } else {
            global $phpmailer;
            if (isset($phpmailer->ErrorInfo)) {
                $error = $phpmailer->ErrorInfo;
            } else {
                $error = 'Unknown error occurred.';
            }
            wp_send_json_error(array('message' => 'Failed to send test email: ' . $error));
        }
    }
}
