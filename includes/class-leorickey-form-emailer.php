<?php
class Leorickey_Form_Emailer {
    
    public function __construct() {
        // Constructor - ready to handle form emails
    }

    public function send_form_submission($form_data, $user_context = array()) {
        $options = get_option('leorickey_options');
        $smtp_settings = get_option('leorickey_smtp_settings');
        
        // Debug logging
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('LeoRickey Form Submission Debug:');
            error_log('Form Data: ' . print_r($form_data, true));
            error_log('User Context: ' . print_r($user_context, true));
            error_log('Options: ' . print_r($options, true));
            error_log('SMTP Settings: ' . print_r($smtp_settings, true));
        }
        
        // Get destination email from settings
        $destination_email = isset($options['form_destination_email']) ? $options['form_destination_email'] : '';
        
        if (empty($destination_email)) {
            error_log('LeoRickey Form Error: No destination email configured');
            Leorickey_Error_Logger::log('error', 'Form Submission', 'No form destination email configured.');
            $this->log_form_submission($form_data, $user_context, '', 'failed');
            return new WP_Error('no_destination_email', 'Form destination email not configured. Please set it in the plugin settings.');
        }

        if (empty($smtp_settings['from_email'])) {
            error_log('LeoRickey Form Error: SMTP not configured');
            Leorickey_Error_Logger::log('error', 'Form Submission', 'SMTP not configured - cannot send form submission email.');
            $this->log_form_submission($form_data, $user_context, $destination_email, 'failed');
            return new WP_Error('smtp_not_configured', 'SMTP settings not configured. Please configure SMTP settings first.');
        }
        
        // Prepare email content
        $subject = $this->generate_subject($form_data);
        $message = $this->generate_message($form_data, $user_context);
        
        // Set up email headers
        $headers = array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . (!empty($smtp_settings['from_name']) ? $smtp_settings['from_name'] : get_bloginfo('name')) . 
                   ' <' . $smtp_settings['from_email'] . '>'
        );
        
        // Debug email details
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('Sending email to: ' . $destination_email);
            error_log('Subject: ' . $subject);
            error_log('Headers: ' . print_r($headers, true));
        }
        
        // Send email
        $sent = wp_mail($destination_email, $subject, $message, $headers);
        
        if ($sent) {
            // Log successful submission
            $this->log_form_submission($form_data, $user_context, $destination_email, 'sent');
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('LeoRickey Form: Email sent successfully to ' . $destination_email);
            }
            return true;
        } else {
            // Get detailed error information
            global $phpmailer;
            $error_message = 'Failed to send form submission email.';
            if (isset($phpmailer->ErrorInfo) && !empty($phpmailer->ErrorInfo)) {
                $error_message .= ' Error: ' . $phpmailer->ErrorInfo;
            }

            error_log('LeoRickey Form Error: ' . $error_message);
            Leorickey_Error_Logger::log('error', 'Form Submission', $error_message, ['destination' => $destination_email]);
            $this->log_form_submission($form_data, $user_context, $destination_email, 'failed');
            return new WP_Error('email_send_failed', $error_message);
        }
    }

    private function generate_subject($form_data) {
        $form_type = isset($form_data['form_type']) ? $form_data['form_type'] : 'Contact Form';
        $site_name = get_bloginfo('name');
        
        return sprintf('New %s Submission from %s', $form_type, $site_name);
    }

    private function generate_message($form_data, $user_context) {
        $site_name = get_bloginfo('name');
        $site_url = get_home_url();
        $current_time = current_time('mysql');
        
        $message = '<html><body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333;">';
        
        // Header
        $message .= '<div style="background-color: #f8f9fa; padding: 20px; border-radius: 5px; margin-bottom: 20px;">';
        $message .= '<h2 style="color: #0073aa; margin: 0;">New Form Submission via ChatGPT Assistant</h2>';
        $message .= '<p style="margin: 5px 0 0 0; color: #666;">Submitted on ' . $current_time . '</p>';
        $message .= '</div>';
        
        // User Information (from chat context)
        if (!empty($user_context)) {
            $message .= '<div style="margin-bottom: 20px;">';
            $message .= '<h3 style="color: #0073aa; border-bottom: 2px solid #0073aa; padding-bottom: 5px;">User Information</h3>';
            
            if (isset($user_context['name'])) {
                $message .= '<p><strong>Name:</strong> ' . esc_html($user_context['name']) . '</p>';
            }
            
            if (isset($user_context['email'])) {
                $message .= '<p><strong>Email:</strong> ' . esc_html($user_context['email']) . '</p>';
            }
            
            if (isset($user_context['profession'])) {
                $message .= '<p><strong>Profession:</strong> ' . esc_html($user_context['profession']) . '</p>';
            }
            
            $message .= '</div>';
        }
        
        // Form Details
        $message .= '<div style="margin-bottom: 20px;">';
        $message .= '<h3 style="color: #0073aa; border-bottom: 2px solid #0073aa; padding-bottom: 5px;">Form Details</h3>';
        
        if (isset($form_data['form_type'])) {
            $message .= '<p><strong>Form Type:</strong> ' . esc_html($form_data['form_type']) . '</p>';
        }
        
        // Form Fields
        if (isset($form_data['fields']) && is_array($form_data['fields'])) {
            $message .= '<div style="background-color: #f8f9fa; padding: 15px; border-radius: 5px; border-left: 4px solid #0073aa;">';
            
            foreach ($form_data['fields'] as $field_name => $field_value) {
                $message .= '<p style="margin: 10px 0;"><strong>' . esc_html(ucwords(str_replace('_', ' ', $field_name))) . ':</strong><br>';
                
                // Handle different field types
                if (is_array($field_value)) {
                    $message .= implode(', ', array_map('esc_html', $field_value));
                } else {
                    $field_value = esc_html($field_value);
                    // Preserve line breaks for textarea content
                    $field_value = nl2br($field_value);
                    $message .= $field_value;
                }
                
                $message .= '</p>';
            }
            
            $message .= '</div>';
        }
        
        $message .= '</div>';
        
        // Conversation Context (optional)
        if (isset($form_data['conversation_context']) && !empty($form_data['conversation_context'])) {
            $message .= '<div style="margin-bottom: 20px;">';
            $message .= '<h3 style="color: #0073aa; border-bottom: 2px solid #0073aa; padding-bottom: 5px;">Conversation Context</h3>';
            $message .= '<div style="background-color: #f8f9fa; padding: 15px; border-radius: 5px; font-style: italic;">';
            $message .= '<p>' . nl2br(esc_html($form_data['conversation_context'])) . '</p>';
            $message .= '</div>';
            $message .= '</div>';
        }
        
        // Footer
        $message .= '<div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #ddd; color: #666; font-size: 12px;">';
        $message .= '<p>This form was submitted through the ChatGPT assistant on <a href="' . esc_url($site_url) . '">' . esc_html($site_name) . '</a></p>';
        $message .= '<p>Please respond to the user\'s email address if a response is required.</p>';
        $message .= '</div>';
        
        $message .= '</body></html>';
        
        return $message;
    }

    private function log_form_submission($form_data, $user_context, $destination_email, $status = 'sent') {
        global $wpdb;

        $table_name = $wpdb->prefix . 'leorickey_form_submissions';

        $wpdb->insert(
            $table_name,
            array(
                'form_type' => isset($form_data['form_type']) ? $form_data['form_type'] : '',
                'user_name' => isset($user_context['name']) ? $user_context['name'] : '',
                'user_email' => isset($user_context['email']) ? $user_context['email'] : '',
                'form_data' => json_encode($form_data),
                'destination_email' => $destination_email,
                'submission_date' => current_time('mysql'),
                'status' => ($status === 'failed') ? 'failed' : 'sent'
            )
        );
        
        // Also log for debugging
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf(
                'LeoRickey Form Submission: %s form sent to %s by %s (%s)',
                isset($form_data['form_type']) ? $form_data['form_type'] : 'Unknown',
                $destination_email,
                isset($user_context['name']) ? $user_context['name'] : 'Unknown',
                isset($user_context['email']) ? $user_context['email'] : 'Unknown'
            ));
        }
    }

    public function get_recent_submissions($limit = 10) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_form_submissions';
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_name ORDER BY submission_date DESC LIMIT %d",
            $limit
        ));
    }
}
