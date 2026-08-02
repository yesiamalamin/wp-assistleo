<?php
class Leorickey_SMTP_Settings {
    public function __construct() {
        add_action('admin_init', array($this, 'register_smtp_settings'));
        add_action('admin_menu', array($this, 'add_smtp_menu'));
        add_action('wp_ajax_leorickey_test_smtp', array($this, 'handle_test_email'));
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

                    <div class="leorickey-card" style="margin-top:20px;">
                        <h2><?php esc_html_e('Failed Emails', 'leorickey'); ?></h2>
                        <p class="description"><?php esc_html_e('Failed email delivery is not yet tracked - this will list them once available.', 'leorickey'); ?></p>
                    </div>
                    <div class="leorickey-card">
                        <h2><?php esc_html_e('Email Statistics', 'leorickey'); ?></h2>
                        <p class="description"><?php esc_html_e('Send/failure statistics are not yet tracked - this will summarize them once available.', 'leorickey'); ?></p>
                    </div>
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
