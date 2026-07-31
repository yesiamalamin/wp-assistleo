<?php
class Leorickey_SMTP_Mailer {
    public function __construct() {
        add_action('phpmailer_init', array($this, 'configure_smtp'));
        add_action('save_post', array($this, 'notify_users_on_post'), 10, 3);
    }

    public function configure_smtp($phpmailer) {
        $options = get_option('leorickey_smtp_settings');
        
        if (empty($options['host']) || empty($options['username']) || empty($options['password'])) {
            return;
        }

        $phpmailer->isSMTP();
        $phpmailer->Host = $options['host'];
        $phpmailer->SMTPAuth = true;
        $phpmailer->Username = $options['username'];
        $phpmailer->Password = $options['password'];
        $phpmailer->Port = !empty($options['port']) ? $options['port'] : 587;
        
        if (!empty($options['encryption']) && $options['encryption'] !== 'none') {
            $phpmailer->SMTPSecure = $options['encryption'];
        }
        
        if (!empty($options['from_email'])) {
            $phpmailer->From = $options['from_email'];
            $phpmailer->FromName = !empty($options['from_name']) ? $options['from_name'] : get_bloginfo('name');
        }
    }

    public function notify_users_on_post($post_id, $post, $update) {
        if (wp_is_post_revision($post_id) || 'post' !== $post->post_type || 'publish' !== $post->post_status) {
            return;
        }

        $categories = wp_get_post_categories($post_id, array('fields' => 'names'));
        if (empty($categories)) {
            return;
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_chat_users';
        $users = $wpdb->get_results("SELECT name, email, profession FROM $table_name");

        foreach ($users as $user) {
            foreach ($categories as $category) {
                if ($this->profession_matches_category($user->profession, $category)) {
                    $this->send_notification_email($user, $post);
                    break;
                }
            }
        }
    }

    private function profession_matches_category($profession, $category) {
        $profession = strtolower(trim($profession));
        $category = strtolower(trim($category));
        
        if ($profession === $category) {
            return true;
        }

        $related_terms = array(
            'developer' => ['programming', 'software', 'web development', 'coding'],
            'writer' => ['content', 'blogging', 'journalism', 'writing'],
            'designer' => ['design', 'ui/ux', 'graphic design', 'art'],
            'marketing' => ['digital marketing', 'advertising', 'seo', 'social media']
        );

        if (isset($related_terms[$profession])) {
            return in_array($category, $related_terms[$profession]);
        }

        return false;
    }

    private function send_notification_email($user, $post) {
        $to = $user->email;
        $subject = sprintf('New Post Related to Your Profession: %s', $post->post_title);
        
        $message = sprintf(
            "Hello %s,\n\n" .
            "A new post has been published that might interest you based on your profession:\n\n" .
            "Title: %s\n" .
            "Link: %s\n\n" .
            "Best regards,\n%s",
            $user->name,
            $post->post_title,
            get_permalink($post->ID),
            get_bloginfo('name')
        );

        $headers = array('Content-Type: text/plain; charset=UTF-8');
        
        $sent = wp_mail($to, $subject, $message, $headers);
        
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf(
                'LeoRickey: Profession notification email to %s (%s): %s',
                $user->name,
                $user->email,
                $sent ? 'SUCCESS' : 'FAILED'
            ));
        }
    }
}
