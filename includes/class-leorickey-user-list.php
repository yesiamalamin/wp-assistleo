<?php
class Leorickey_User_List {
    private $per_page = 20;

    public function __construct() {
        add_action('admin_menu', array($this, 'add_users_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_ajax_leorickey_export_users', array($this, 'handle_export_users'));
        add_action('wp_ajax_leorickey_delete_user', array($this, 'handle_delete_user'));
    }

    public function add_users_menu() {
        add_submenu_page(
            'leorickey-ai',
            'User List',
            'User List',
            'manage_options',
            'leorickey-user-list',
            array($this, 'render_user_list_page')
        );
    }

    /**
     * Leorickey_Admin_Settings::enqueue_scripts() already loads
     * admin-style.css/admin-script.js on this page (its own hook
     * whitelist includes 'leorickey-ai_page_leorickey-user-list', and it
     * runs first - same admin_enqueue_scripts priority, registered
     * earlier in Leorickey_Main). Re-enqueuing the identical files under
     * a second handle here would load them twice; localizing this
     * page's own nonce data onto the already-registered 'leorickey-ai'
     * handle avoids that without duplicating the asset load.
     */
    public function enqueue_scripts($hook) {
        if ($hook != 'leorickey-ai_page_leorickey-user-list') {
            return;
        }

        wp_localize_script('leorickey-ai', 'leorickeyAjax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('leorickey_export_users'),
            'delete_nonce' => wp_create_nonce('leorickey_delete_user'),
        ));
    }

    /**
     * Conversation count / feedback score are computed via LEFT JOINs
     * against the existing leorickey_conversations / leorickey_feedback
     * tables at read time - no duplicate counters stored on this table,
     * consistent with how the rest of the plugin avoids redundant data.
     */
    private function get_users_query($search = '') {
        global $wpdb;
        $users_table = $wpdb->prefix . 'leorickey_chat_users';
        $conversations_table = $wpdb->prefix . 'leorickey_conversations';
        $feedback_table = $wpdb->prefix . 'leorickey_feedback';

        $where = '';
        $params = array();
        if (!empty($search)) {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where = 'WHERE u.name LIKE %s OR u.email LIKE %s OR u.profession LIKE %s';
            $params = array($like, $like, $like);
        }

        $select = "SELECT u.*,
            (SELECT COUNT(*) FROM $conversations_table c WHERE c.identifier = u.email) as conversation_count,
            (SELECT COUNT(*) FROM $feedback_table f WHERE f.identifier = u.email AND f.rating = 'up') as feedback_up,
            (SELECT COUNT(*) FROM $feedback_table f WHERE f.identifier = u.email AND f.rating = 'down') as feedback_down
            FROM $users_table u $where";

        return array($select, $params);
    }

    public function render_user_list_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.'));
        }

        $current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $offset = ($current_page - 1) * $this->per_page;
        $search = isset($_GET['user_search']) ? sanitize_text_field(wp_unslash($_GET['user_search'])) : '';

        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_chat_users';

        list($select, $params) = $this->get_users_query($search);

        if (!empty($search)) {
            $count_sql = $wpdb->prepare("SELECT COUNT(*) FROM $table_name WHERE name LIKE %s OR email LIKE %s OR profession LIKE %s", $params[0], $params[1], $params[2]);
        } else {
            $count_sql = "SELECT COUNT(*) FROM $table_name";
        }
        $total_users = (int) $wpdb->get_var($count_sql);
        $total_pages = ceil($total_users / $this->per_page);

        $sql = $select . ' ORDER BY u.id DESC LIMIT %d OFFSET %d';
        $params[] = $this->per_page;
        $params[] = $offset;
        $users = $wpdb->get_results($wpdb->prepare($sql, $params));

        ?>
        <div class="wrap leorickey-plugin-page leorickey-userlist-wrapper">
            <h1 class="wp-heading-inline">User List <span class="leorickey-version-badge">v<?php echo esc_html(LEORICKEY_VERSION); ?></span></h1>
            <div class="leorickey-dashboard-shell">
                <?php Leorickey_Admin_Settings::render_admin_nav('leorickey-user-list'); ?>
                <div class="leorickey-dashboard-content">
                    <form method="get" class="tablenav top" style="display:flex;gap:8px;align-items:center;">
                        <input type="hidden" name="page" value="leorickey-user-list" />
                        <input type="search" name="user_search" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search name, email, profession…', 'leorickey'); ?>" class="regular-text" />
                        <button type="submit" class="button"><?php esc_html_e('Search', 'leorickey'); ?></button>
                        <button type="button" id="export-users" class="button">Export to CSV</button>
                    </form>

                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Profession</th>
                                <th>Country</th>
                                <th>Device</th>
                                <th>Browser</th>
                                <th>First Visit</th>
                                <th>Last Visit</th>
                                <th>Conversations</th>
                                <th>Feedback</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($users)): ?>
                                <tr><td colspan="11"><?php esc_html_e('No visitors found.', 'leorickey'); ?></td></tr>
                            <?php endif; ?>
                            <?php foreach ($users as $user): ?>
                                <tr data-id="<?php echo esc_attr($user->id); ?>">
                                    <td><?php echo esc_html($user->name); ?></td>
                                    <td><?php echo esc_html($user->email); ?></td>
                                    <td><?php echo esc_html($user->profession); ?></td>
                                    <td><?php echo esc_html($user->country ?: '—'); ?></td>
                                    <td><?php echo esc_html($user->device ?: '—'); ?></td>
                                    <td><?php echo esc_html($user->browser ?: '—'); ?></td>
                                    <td><?php echo esc_html($user->created_at); ?></td>
                                    <td><?php echo esc_html($user->last_visit ?: '—'); ?></td>
                                    <td><?php echo esc_html($user->conversation_count); ?></td>
                                    <td>👍 <?php echo esc_html($user->feedback_up); ?> &nbsp; 👎 <?php echo esc_html($user->feedback_down); ?></td>
                                    <td><button type="button" class="button button-small leorickey-delete-user-btn" data-id="<?php echo esc_attr($user->id); ?>"><?php esc_html_e('Delete', 'leorickey'); ?></button></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <?php if ($total_pages > 1): ?>
                        <div class="tablenav bottom">
                            <div class="tablenav-pages">
                                <span class="displaying-num">
                                    <?php printf(_n('%s item', '%s items', $total_users), number_format_i18n($total_users)); ?>
                                </span>
                                <?php
                                echo paginate_links(array(
                                    'base' => add_query_arg('paged', '%#%'),
                                    'format' => '',
                                    'prev_text' => __('&laquo;'),
                                    'next_text' => __('&raquo;'),
                                    'total' => $total_pages,
                                    'current' => $current_page
                                ));
                                ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <script>
        jQuery(document).ready(function($) {
            $('#export-users').on('click', function() {
                $.ajax({
                    url: leorickeyAjax.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'leorickey_export_users',
                        nonce: leorickeyAjax.nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            // Create temporary link to download CSV
                            var a = document.createElement('a');
                            var blob = new Blob([response.data], { type: 'text/csv' });
                            var url = window.URL.createObjectURL(blob);
                            a.href = url;
                            a.download = 'leorickey-users.csv';
                            document.body.append(a);
                            a.click();
                            a.remove();
                            window.URL.revokeObjectURL(url);
                        } else {
                            alert('Export failed: ' + response.data);
                        }
                    },
                    error: function() {
                        alert('Export failed. Please try again.');
                    }
                });
            });

            $('.leorickey-delete-user-btn').on('click', function() {
                if (!confirm('Delete this visitor? Their conversation/analytics history is preserved.')) { return; }
                var $row = $(this).closest('tr');
                var id = $(this).data('id');
                $.ajax({
                    url: leorickeyAjax.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'leorickey_delete_user',
                        nonce: leorickeyAjax.delete_nonce,
                        id: id
                    },
                    success: function(response) {
                        if (response.success) {
                            $row.fadeOut(200, function() { $row.remove(); });
                        } else {
                            alert('Delete failed: ' + (response.data && response.data.message ? response.data.message : 'Unknown error'));
                        }
                    }
                });
            });
        });
        </script>
        <?php
    }

    public function handle_export_users() {
        check_ajax_referer('leorickey_export_users', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
            return;
        }

        global $wpdb;
        list($select) = $this->get_users_query('');
        $users = $wpdb->get_results($select . ' ORDER BY u.id DESC');

        if (empty($users)) {
            wp_send_json_error('No users found');
            return;
        }

        $csv_data = array();
        $csv_data[] = array('Name', 'Email', 'Profession', 'Country', 'Device', 'Browser', 'First Visit', 'Last Visit', 'Conversations', 'Feedback Up', 'Feedback Down');

        foreach ($users as $user) {
            $csv_data[] = array(
                $user->name,
                $user->email,
                $user->profession,
                $user->country,
                $user->device,
                $user->browser,
                $user->created_at,
                $user->last_visit,
                $user->conversation_count,
                $user->feedback_up,
                $user->feedback_down,
            );
        }

        $output = fopen('php://temp', 'r+');
        foreach ($csv_data as $row) {
            fputcsv($output, $row);
        }
        rewind($output);
        $csv_content = stream_get_contents($output);
        fclose($output);

        wp_send_json_success($csv_content);
    }

    /**
     * Deletes the visitor record only - never touches
     * leorickey_conversations / leorickey_chat_history / leorickey_feedback,
     * so system analytics built from that data survives the deletion,
     * per spec ("Deleting a user should not delete system analytics").
     */
    public function handle_delete_user() {
        check_ajax_referer('leorickey_delete_user', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Insufficient permissions'));
            return;
        }
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        if ($id <= 0) {
            wp_send_json_error(array('message' => 'Invalid user.'));
            return;
        }
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'leorickey_chat_users', array('id' => $id));
        wp_send_json_success(array('message' => 'Visitor deleted.'));
    }
}
