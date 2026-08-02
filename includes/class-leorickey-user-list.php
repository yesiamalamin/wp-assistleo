<?php
class Leorickey_User_List {
    private $per_page = 20;

    public function __construct() {
        add_action('admin_menu', array($this, 'add_users_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_ajax_leorickey_export_users', array($this, 'handle_export_users'));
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

    public function enqueue_scripts($hook) {
        if ($hook != 'leorickey-ai_page_leorickey-user-list') {
            return;
        }

        wp_enqueue_style('leorickey-user-list', LEORICKEY_PLUGIN_URL . 'assets/css/admin-style.css');
        wp_enqueue_script('leorickey-user-list', LEORICKEY_PLUGIN_URL . 'assets/js/admin-script.js', array('jquery'), false, true);
        wp_localize_script('leorickey-user-list', 'leorickeyAjax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('leorickey_export_users')
        ));
    }

    public function render_user_list_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.'));
        }

        $current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $offset = ($current_page - 1) * $this->per_page;

        global $wpdb;
        $table_name = $wpdb->prefix . 'leorickey_chat_users';

        // Get total users count
        $total_users = $wpdb->get_var("SELECT COUNT(*) FROM $table_name");
        $total_pages = ceil($total_users / $this->per_page);

        // Get users for current page
        $users = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $table_name ORDER BY id DESC LIMIT %d OFFSET %d",
                $this->per_page,
                $offset
            )
        );

        ?>
        <div class="wrap leorickey-plugin-page leorickey-userlist-wrapper">
            <h1 class="wp-heading-inline">User List <span class="leorickey-version-badge">v<?php echo esc_html(LEORICKEY_VERSION); ?></span></h1>
            <div class="leorickey-dashboard-shell">
                <?php Leorickey_Admin_Settings::render_admin_nav('leorickey-user-list'); ?>
                <div class="leorickey-dashboard-content">
                    <div class="tablenav top">
                        <button type="button" id="export-users" class="button">
                            Export to CSV
                        </button>
                    </div>

                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Profession</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                                <tr>
                                    <td><?php echo esc_html($user->name); ?></td>
                                    <td><?php echo esc_html($user->email); ?></td>
                                    <td><?php echo esc_html($user->profession); ?></td>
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
        $table_name = $wpdb->prefix . 'leorickey_chat_users';
        $users = $wpdb->get_results("SELECT * FROM $table_name ORDER BY id DESC");

        if (empty($users)) {
            wp_send_json_error('No users found');
            return;
        }

        // Prepare CSV data
        $csv_data = array();
        $csv_data[] = array('Name', 'Email', 'Profession'); // Headers

        foreach ($users as $user) {
            $csv_data[] = array(
                $user->name,
                $user->email,
                $user->profession
            );
        }

        // Generate CSV content
        $output = fopen('php://temp', 'r+');
        foreach ($csv_data as $row) {
            fputcsv($output, $row);
        }
        rewind($output);
        $csv_content = stream_get_contents($output);
        fclose($output);

        wp_send_json_success($csv_content);
    }
}
