<?php
class Leorickey_Post_Notifier {
    public function __construct() {
        add_action('publish_post', array($this, 'notify_users_on_new_post'), 10, 2);
    }

    public function notify_users_on_new_post($post_id, $post) {
        // Skip if this is not a new post or it's a revision
        if ($post->post_type !== 'post' || wp_is_post_revision($post_id)) {
            return;
        }

        // Get post categories
        $categories = wp_get_post_categories($post_id, array('fields' => 'names'));
        if (empty($categories)) {
            return;
        }

        // Get all users from our custom table
        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_chat_users';
        $users = $wpdb->get_results("SELECT name, email, profession FROM {$table_name}");

        if (empty($users)) {
            return;
        }

        // Get SMTP settings
        $smtp_settings = get_option('leorickey_smtp_settings');
        if (empty($smtp_settings['from_email'])) {
            error_log('LeoRickey: SMTP From Email not configured for post notifications');
            return;
        }

        $headers = array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . (!empty($smtp_settings['from_name']) ? $smtp_settings['from_name'] : get_bloginfo('name')) . 
                   ' <' . $smtp_settings['from_email'] . '>'
        );

        foreach ($users as $user) {
            if ($this->does_profession_match_categories($user->profession, $categories)) {
                $subject = sprintf('New Post Related to %s: %s', ucfirst($user->profession), $post->post_title);
                $message = $this->get_email_template($user, $post);
                
                $sent = wp_mail($user->email, $subject, $message, $headers);
                
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log(sprintf(
                        'LeoRickey: Post notification email to %s (%s) for post "%s": %s',
                        $user->name,
                        $user->email,
                        $post->post_title,
                        $sent ? 'SUCCESS' : 'FAILED'
                    ));
                }
            }
        }
    }

    private function does_profession_match_categories($profession, $categories) {
        $profession = strtolower(trim($profession));
        $profession_keywords = array(
            'developer' => ['programming', 'software', 'web development', 'coding', 'technology', 'tech', 'it'],
            'writer' => ['content', 'blogging', 'journalism', 'writing', 'copywriting', 'editorial'],
            'designer' => ['design', 'ui/ux', 'graphic design', 'art', 'creative', 'web design'],
            'marketing' => ['digital marketing', 'advertising', 'seo', 'social media', 'content marketing'],
            'doctor' => ['medical', 'health', 'healthcare', 'medicine', 'physician', 'wellness'],
            'teacher' => ['education', 'teaching', 'academic', 'school', 'learning', 'training'],
            'lawyer' => ['legal', 'law', 'justice', 'attorney', 'compliance', 'regulatory'],
            'accountant' => ['accounting', 'finance', 'tax', 'auditing', 'bookkeeping'],
            'engineer' => ['engineering', 'technology', 'technical', 'development', 'infrastructure'],
            'consultant' => ['consulting', 'business', 'management', 'strategy', 'advisory']
        );

        // Get keywords for the user's profession
        $relevant_keywords = isset($profession_keywords[$profession]) 
            ? $profession_keywords[$profession] 
            : array($profession); // Use profession itself if no keywords defined

        foreach ($categories as $category) {
            $category = strtolower(trim($category));
            // Check for exact match or keyword match
            if (in_array($category, $relevant_keywords) || $category === $profession) {
                return true;
            }
        }

        return false;
    }

    private function get_email_template($user, $post) {
        $template = '
            <!DOCTYPE html>
            <html>
            <head>
                <style>
                    body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; }
                    .header { background: #f8f9fa; padding: 20px; border-bottom: 2px solid #dee2e6; }
                    .content { padding: 20px; }
                    .footer { border-top: 1px solid #dee2e6; padding: 20px; color: #6c757d; font-size: 0.9em; }
                    .button { display: inline-block; padding: 10px 20px; background: #007bff; color: #fff; text-decoration: none; border-radius: 5px; }
                </style>
            </head>
            <body>
                <div class="header">
                    <h2>Hello %s,</h2>
                </div>
                <div class="content">
                    <p>We found a new post that matches your professional interests:</p>
                    <h3>%s</h3>
                    <p>%s</p>
                    <p><a href="%s" class="button">Read More</a></p>
                </div>
                <div class="footer">
                    <p>Best regards,<br>%s</p>
                    <small>You are receiving this email because you subscribed to updates matching your profession.</small>
                </div>
            </body>
            </html>
        ';

        return sprintf(
            $template,
            esc_html($user->name),
            esc_html($post->post_title),
            wp_trim_words(wp_strip_all_tags($post->post_content), 30),
            esc_url(get_permalink($post->ID)),
            esc_html(get_bloginfo('name'))
        );
    }
}
