<?php
/**
 * Help Center: a custom post type (article) + custom taxonomy (category),
 * so admins get WordPress's native Add/Edit/Delete screens for free
 * instead of a bespoke CRUD UI. "Enable/disable" reuses the native post
 * status (publish = enabled, draft = disabled); article order reuses the
 * native page-attributes "Order" field (menu_order). Categories don't
 * have a native status/order, so both are added as lightweight term meta
 * fields on the existing term add/edit screens.
 */
class Leorickey_Help_Center {

    const POST_TYPE = 'leorickey_help_article';
    const TAXONOMY  = 'leorickey_help_category';

    public function __construct() {
        add_action('init', array($this, 'register_post_type_and_taxonomy'));

        add_action(self::TAXONOMY . '_add_form_fields', array($this, 'render_term_add_fields'));
        add_action(self::TAXONOMY . '_edit_form_fields', array($this, 'render_term_edit_fields'), 10, 1);
        add_action('created_' . self::TAXONOMY, array($this, 'save_term_meta'));
        add_action('edited_' . self::TAXONOMY, array($this, 'save_term_meta'));
        add_filter('manage_edit-' . self::TAXONOMY . '_columns', array($this, 'add_term_columns'));
        add_filter('manage_' . self::TAXONOMY . '_custom_column', array($this, 'render_term_column'), 10, 3);

        add_action('wp_ajax_leorickey_get_help_center', array($this, 'ajax_get_help_center'));
        add_action('wp_ajax_nopriv_leorickey_get_help_center', array($this, 'ajax_get_help_center'));
        add_action('wp_ajax_leorickey_search_help_articles', array($this, 'ajax_search_help_articles'));
        add_action('wp_ajax_nopriv_leorickey_search_help_articles', array($this, 'ajax_search_help_articles'));
    }

    public function register_post_type_and_taxonomy() {
        register_post_type(self::POST_TYPE, array(
            'label'              => __('Help Articles', 'leorickey'),
            'labels'             => array(
                'name'               => __('Help Articles', 'leorickey'),
                'singular_name'      => __('Help Article', 'leorickey'),
                'add_new_item'       => __('Add New Help Article', 'leorickey'),
                'edit_item'          => __('Edit Help Article', 'leorickey'),
                'search_items'       => __('Search Help Articles', 'leorickey'),
                'not_found'          => __('No help articles found.', 'leorickey'),
            ),
            'public'             => false,
            'show_ui'            => true,
            'show_in_menu'       => 'leorickey-ai',
            'menu_icon'          => 'dashicons-editor-help',
            'capability_type'    => 'post',
            'supports'           => array('title', 'editor', 'page-attributes'),
            'taxonomies'         => array(self::TAXONOMY),
            'has_archive'        => false,
            'exclude_from_search'=> true,
            'publicly_queryable' => false,
            'show_in_rest'       => false,
        ));

        register_taxonomy(self::TAXONOMY, self::POST_TYPE, array(
            'label'             => __('Help Categories', 'leorickey'),
            'labels'            => array(
                'name'          => __('Help Categories', 'leorickey'),
                'singular_name' => __('Help Category', 'leorickey'),
                'add_new_item'  => __('Add New Help Category', 'leorickey'),
                'edit_item'     => __('Edit Help Category', 'leorickey'),
            ),
            'hierarchical'      => true,
            'show_ui'           => true,
            'show_admin_column' => true,
            'show_in_rest'      => false,
        ));
    }

    /** "Enabled" + "Order" fields on the Add Category screen. */
    public function render_term_add_fields() {
        ?>
        <div class="form-field">
            <label for="leorickey_cat_order"><?php esc_html_e('Display Order', 'leorickey'); ?></label>
            <input type="number" name="leorickey_cat_order" id="leorickey_cat_order" value="0" />
            <p><?php esc_html_e('Categories are shown lowest number first.', 'leorickey'); ?></p>
        </div>
        <div class="form-field">
            <label><input type="checkbox" name="leorickey_cat_enabled" value="yes" checked="checked" /> <?php esc_html_e('Enabled (visible in the Help Center)', 'leorickey'); ?></label>
        </div>
        <?php
    }

    /** Same two fields on the Edit Category screen, pre-filled. */
    public function render_term_edit_fields($term) {
        $order = get_term_meta($term->term_id, 'leorickey_cat_order', true);
        $order = ($order === '' || $order === false) ? 0 : (int) $order;
        $enabled = get_term_meta($term->term_id, 'leorickey_cat_enabled', true);
        $enabled = ($enabled === '') ? true : ($enabled === 'yes');
        ?>
        <tr class="form-field">
            <th scope="row"><label for="leorickey_cat_order"><?php esc_html_e('Display Order', 'leorickey'); ?></label></th>
            <td>
                <input type="number" name="leorickey_cat_order" id="leorickey_cat_order" value="<?php echo esc_attr($order); ?>" />
                <p class="description"><?php esc_html_e('Categories are shown lowest number first.', 'leorickey'); ?></p>
            </td>
        </tr>
        <tr class="form-field">
            <th scope="row"><?php esc_html_e('Enabled', 'leorickey'); ?></th>
            <td><label><input type="checkbox" name="leorickey_cat_enabled" value="yes" <?php checked($enabled); ?> /> <?php esc_html_e('Visible in the Help Center', 'leorickey'); ?></label></td>
        </tr>
        <?php
    }

    public function save_term_meta($term_id) {
        if (!current_user_can('manage_categories')) {
            return;
        }
        if (isset($_POST['leorickey_cat_order'])) {
            update_term_meta($term_id, 'leorickey_cat_order', (int) $_POST['leorickey_cat_order']);
        }
        update_term_meta($term_id, 'leorickey_cat_enabled', !empty($_POST['leorickey_cat_enabled']) ? 'yes' : 'no');
    }

    public function add_term_columns($columns) {
        $columns['leorickey_cat_order'] = __('Order', 'leorickey');
        $columns['leorickey_cat_enabled'] = __('Enabled', 'leorickey');
        return $columns;
    }

    public function render_term_column($content, $column_name, $term_id) {
        if ($column_name === 'leorickey_cat_order') {
            $order = get_term_meta($term_id, 'leorickey_cat_order', true);
            return esc_html($order === '' ? '0' : $order);
        }
        if ($column_name === 'leorickey_cat_enabled') {
            $enabled = get_term_meta($term_id, 'leorickey_cat_enabled', true);
            return ($enabled === '' || $enabled === 'yes') ? esc_html__('Yes', 'leorickey') : esc_html__('No', 'leorickey');
        }
        return $content;
    }

    /**
     * Enabled categories (in order), each carrying its enabled articles
     * (in order). Categories with zero enabled articles are dropped so
     * the frontend never renders an empty accordion section.
     */
    private function get_enabled_structure() {
        $terms = get_terms(array(
            'taxonomy'   => self::TAXONOMY,
            'hide_empty' => false,
        ));
        if (is_wp_error($terms) || empty($terms)) {
            return array();
        }

        $categories = array();
        foreach ($terms as $term) {
            $enabled = get_term_meta($term->term_id, 'leorickey_cat_enabled', true);
            if ($enabled === 'no') {
                continue;
            }
            $order = get_term_meta($term->term_id, 'leorickey_cat_order', true);
            $categories[] = array(
                'term'  => $term,
                'order' => ($order === '' || $order === false) ? 0 : (int) $order,
            );
        }
        usort($categories, function ($a, $b) {
            return $a['order'] <=> $b['order'] ?: strcasecmp($a['term']->name, $b['term']->name);
        });

        $structure = array();
        foreach ($categories as $cat) {
            $articles = get_posts(array(
                'post_type'      => self::POST_TYPE,
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'orderby'        => array('menu_order' => 'ASC', 'title' => 'ASC'),
                'tax_query'      => array(array(
                    'taxonomy' => self::TAXONOMY,
                    'field'    => 'term_id',
                    'terms'    => $cat['term']->term_id,
                )),
            ));
            if (empty($articles)) {
                continue;
            }
            $structure[] = array(
                'id'       => $cat['term']->term_id,
                'name'     => $cat['term']->name,
                'articles' => array_map(array($this, 'format_article'), $articles),
            );
        }
        return $structure;
    }

    private function format_article($post) {
        return array(
            'id'      => $post->ID,
            'title'   => get_the_title($post),
            'content' => apply_filters('the_content', $post->post_content),
        );
    }

    public function ajax_get_help_center() {
        check_ajax_referer('leorickey_chat_nonce', 'nonce');
        wp_send_json_success(array('categories' => $this->get_enabled_structure()));
    }

    public function ajax_search_help_articles() {
        check_ajax_referer('leorickey_chat_nonce', 'nonce');
        $search = isset($_POST['query']) ? sanitize_text_field(wp_unslash($_POST['query'])) : '';
        if ($search === '') {
            wp_send_json_success(array('articles' => array()));
            return;
        }
        $posts = get_posts(array(
            'post_type'      => self::POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => 30,
            's'              => $search,
            'orderby'        => array('menu_order' => 'ASC', 'title' => 'ASC'),
        ));
        wp_send_json_success(array('articles' => array_map(array($this, 'format_article'), $posts)));
    }
}
