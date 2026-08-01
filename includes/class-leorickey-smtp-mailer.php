<?php
class Leorickey_SMTP_Mailer {
    public function __construct() {
        add_action('phpmailer_init', array($this, 'configure_smtp'));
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

}
