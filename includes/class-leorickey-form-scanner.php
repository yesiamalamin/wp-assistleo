<?php
class Leorickey_Form_Scanner {
    
    public function __construct() {
        add_action('admin_init', array($this, 'scan_forms_if_needed'));
        add_action('wp_ajax_leorickey_rescan_forms', array($this, 'handle_rescan_forms'));
        add_action('wp_ajax_leorickey_toggle_form_status', array($this, 'handle_toggle_form_status'));
    }

    /**
     * Form Mapping: which detected forms the chatbot should treat as
     * active for assisted submission. Reuses the status column that
     * already existed on this table (previously always 'active', never
     * toggled) instead of a new mapping table/concept.
     */
    public function handle_toggle_form_status() {
        check_ajax_referer('leorickey_rescan_forms', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Insufficient permissions.'));
            return;
        }
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $status = (isset($_POST['status']) && $_POST['status'] === 'active') ? 'active' : 'inactive';
        if ($id <= 0) {
            wp_send_json_error(array('message' => 'Invalid form.'));
            return;
        }
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'leorickey_available_forms', array('status' => $status), array('id' => $id));
        wp_send_json_success(array('message' => $status === 'active' ? 'Form enabled.' : 'Form disabled.'));
    }

    public function scan_forms_if_needed() {
        // Only scan if forms table is empty or manually triggered
        if (get_option('leorickey_forms_last_scan', 0) < (time() - DAY_IN_SECONDS)) {
            $this->scan_all_forms();
            update_option('leorickey_forms_last_scan', time());
        }
    }

    public function handle_rescan_forms() {
        check_ajax_referer('leorickey_rescan_forms', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }

        $this->scan_all_forms();
        update_option('leorickey_forms_last_scan', time());
        
        wp_send_json_success('Forms rescanned successfully');
    }

    public function scan_all_forms() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_available_forms';
        
        // Clear existing forms
        $wpdb->query("TRUNCATE TABLE $table_name");
        
        $forms = array();
        
        // Scan Contact Form 7
        $forms = array_merge($forms, $this->scan_contact_form_7());
        
        // Scan Gravity Forms
        $forms = array_merge($forms, $this->scan_gravity_forms());
        
        // Scan WPForms
        $forms = array_merge($forms, $this->scan_wpforms());
        
        // Scan Ninja Forms
        $forms = array_merge($forms, $this->scan_ninja_forms());
        
        // Insert found forms into database
        foreach ($forms as $form) {
            $wpdb->insert(
                $table_name,
                array(
                    'form_title' => $form['title'],
                    'form_plugin' => $form['plugin'],
                    'form_id' => $form['id'],
                    'fields' => $form['fields'],
                    'status' => 'active'
                )
            );
        }
        
        return count($forms);
    }

    private function scan_contact_form_7() {
        $forms = array();
        
        if (!class_exists('WPCF7_ContactForm')) {
            return $forms;
        }
        
        $cf7_forms = get_posts(array(
            'post_type' => 'wpcf7_contact_form',
            'numberposts' => -1,
            'post_status' => 'publish'
        ));
        
        foreach ($cf7_forms as $form) {
            $contact_form = \WPCF7_ContactForm::get_instance($form->ID);
            $form_fields = $this->extract_cf7_fields($contact_form->prop('form'));
            
            $forms[] = array(
                'title' => $form->post_title,
                'plugin' => 'Contact Form 7',
                'id' => $form->ID,
                'fields' => implode(', ', $form_fields)
            );
        }
        
        return $forms;
    }

    private function extract_cf7_fields($form_content) {
        $fields = array();
        
        // Extract field names from CF7 shortcodes
        preg_match_all('/\[([^\]]*)\]/', $form_content, $matches);
        
        foreach ($matches[1] as $match) {
            $parts = explode(' ', $match);
            $field_type = $parts[0];
            
            // Skip submit buttons and non-input fields
            if (in_array($field_type, array('submit', 'acceptance'))) {
                continue;
            }
            
            // Extract field name
            foreach ($parts as $part) {
                if (!in_array($part, array('*', 'required')) && !strpos($part, '=')) {
                    $field_name = str_replace(array('"', "'"), '', $part);
                    $fields[] = ucwords(str_replace(array('-', '_'), ' ', $field_name));
                    break;
                }
            }
        }
        
        return array_unique($fields);
    }

    private function scan_gravity_forms() {
        $forms = array();
        
        if (!class_exists('GFCommon')) {
            return $forms;
        }
        
        $gf_forms = \GFAPI::get_forms();
        
        foreach ($gf_forms as $form) {
            $form_fields = array();
            
            foreach ($form['fields'] as $field) {
                if (!empty($field->label) && !in_array($field->type, array('submit', 'page', 'section'))) {
                    $form_fields[] = $field->label;
                }
            }
            
            $forms[] = array(
                'title' => $form['title'],
                'plugin' => 'Gravity Forms',
                'id' => $form['id'],
                'fields' => implode(', ', $form_fields)
            );
        }
        
        return $forms;
    }

    private function scan_wpforms() {
        $forms = array();
        
        if (!function_exists('wpforms')) {
            return $forms;
        }
        
        $wpforms = get_posts(array(
            'post_type' => 'wpforms',
            'numberposts' => -1,
            'post_status' => 'publish'
        ));
        
        foreach ($wpforms as $form) {
            $form_data = get_post_meta($form->ID, '_wpforms_form_data', true);
            $form_data = json_decode($form_data, true);
            
            $form_fields = array();
            if (!empty($form_data['fields'])) {
                foreach ($form_data['fields'] as $field) {
                    if (!empty($field['label']) && !in_array($field['type'], array('submit', 'pagebreak', 'divider'))) {
                        $form_fields[] = $field['label'];
                    }
                }
            }
            
            $forms[] = array(
                'title' => $form->post_title,
                'plugin' => 'WPForms',
                'id' => $form->ID,
                'fields' => implode(', ', $form_fields)
            );
        }
        
        return $forms;
    }

    private function scan_ninja_forms() {
        $forms = array();
        
        if (!class_exists('Ninja_Forms')) {
            return $forms;
        }
        
        $ninja_forms = Ninja_Forms()->form()->get_forms();
        
        foreach ($ninja_forms as $form) {
            $form_fields = array();
            $fields = Ninja_Forms()->form($form->get_id())->get_fields();
            
            foreach ($fields as $field) {
                $field_label = $field->get_setting('label');
                $field_type = $field->get_setting('type');
                
                if (!empty($field_label) && !in_array($field_type, array('submit', 'hr', 'html'))) {
                    $form_fields[] = $field_label;
                }
            }
            
            $forms[] = array(
                'title' => $form->get_setting('title'),
                'plugin' => 'Ninja Forms',
                'id' => $form->get_id(),
                'fields' => implode(', ', $form_fields)
            );
        }
        
        return $forms;
    }

    public function get_available_forms() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_available_forms';

        return $wpdb->get_results(
            "SELECT * FROM $table_name WHERE status = 'active' ORDER BY form_title"
        );
    }

    /**
     * All detected forms regardless of status, for the admin Forms
     * management table (which needs to show disabled ones too, so they
     * can be re-enabled).
     */
    public function get_all_forms() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_available_forms';
        return $wpdb->get_results("SELECT * FROM $table_name ORDER BY status DESC, form_title");
    }

    public function get_forms_context() {
        $forms = $this->get_available_forms();
        
        if (empty($forms)) {
            return '';
        }
        
        $context = "Available Contact Options:\n";
        
        // Group forms by type and provide user-friendly descriptions
        $form_types = array();
        
        foreach ($forms as $form) {
            $user_friendly_type = $this->get_user_friendly_form_type($form->form_title, $form->fields);
            $form_types[$user_friendly_type][] = $form;
        }
        
        foreach ($form_types as $type => $forms_in_type) {
            $context .= "- {$type}\n";
            
            // Add fields information in a clean way
            $sample_form = $forms_in_type[0]; // Use first form as sample
            $clean_fields = $this->get_clean_field_names($sample_form->fields);
            if (!empty($clean_fields)) {
                $context .= "  Fields needed: " . implode(', ', $clean_fields) . "\n";
            }
        }
        
        $context .= "\nINSTRUCTIONS: Present these options to users in a friendly, non-technical way. Never mention plugin names or technical details.";
        
        return $context;
    }

    private function get_user_friendly_form_type($form_title, $fields) {
        $title_lower = strtolower($form_title);
        $fields_lower = strtolower($fields);
        
        // Determine form type based on title and fields
        if (strpos($title_lower, 'quote') !== false || strpos($fields_lower, 'budget') !== false || strpos($fields_lower, 'service') !== false) {
            return 'Quote Request';
        } elseif (strpos($title_lower, 'support') !== false || strpos($title_lower, 'help') !== false) {
            return 'Support Request';
        } elseif (strpos($title_lower, 'newsletter') !== false || strpos($title_lower, 'subscribe') !== false) {
            return 'Newsletter Subscription';
        } elseif (strpos($title_lower, 'job') !== false || strpos($title_lower, 'career') !== false) {
            return 'Job Application';
        } else {
            return 'General Contact';
        }
    }

    private function get_clean_field_names($fields_string) {
        if (empty($fields_string)) {
            return array('Name', 'Email', 'Message');
        }
        
        $fields = explode(',', $fields_string);
        $clean_fields = array();
        
        foreach ($fields as $field) {
            $field = trim($field);
            
            // Remove technical markers like *, required, etc.
            $field = preg_replace('/[*+]/', '', $field);
            $field = str_replace(array('required', 'optional'), '', $field);
            $field = trim($field);
            
            // Convert technical field names to user-friendly ones
            $field_lower = strtolower($field);
            if (strpos($field_lower, 'email') !== false) {
                $clean_fields[] = 'Email';
            } elseif (strpos($field_lower, 'name') !== false) {
                $clean_fields[] = 'Name';
            } elseif (strpos($field_lower, 'phone') !== false) {
                $clean_fields[] = 'Phone';
            } elseif (strpos($field_lower, 'message') !== false || strpos($field_lower, 'textarea') !== false) {
                $clean_fields[] = 'Message';
            } elseif (strpos($field_lower, 'subject') !== false) {
                $clean_fields[] = 'Subject';
            } elseif (strpos($field_lower, 'company') !== false) {
                $clean_fields[] = 'Company';
            } elseif (!empty($field) && !in_array($field, array('text', 'textarea', 'select'))) {
                // Capitalize first letter for other fields
                $clean_fields[] = ucfirst($field);
            }
        }
        
        // Ensure we have at least basic fields
        if (empty($clean_fields)) {
            return array('Name', 'Email', 'Message');
        }
        
        // Remove duplicates and return
        return array_unique($clean_fields);
    }
}
