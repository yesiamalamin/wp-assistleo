<?php
/**
 * Help Center half of the unified Knowledge Base (categories + articles
 * with search/enable-disable). The "AI Training" half (Manual Q&A,
 * Website URL) already lives in Leorickey_Admin_Settings, backed by the
 * existing leorickey_training_data table - this class adds PDF/DOCX/TXT
 * upload as one more way to feed that same table (reusing
 * Leorickey_Ajax_Handler::extract_text() for PDF/DOCX, so the parsing
 * code exists in exactly one place), plus its own categories/articles
 * tables for Help Center content, which has no existing storage to
 * reuse.
 */
class Leorickey_Knowledge_Base {
    public function __construct() {
        add_action('wp_ajax_leorickey_kb_add_category', array($this, 'ajax_add_category'));
        add_action('wp_ajax_leorickey_kb_delete_category', array($this, 'ajax_delete_category'));
        add_action('wp_ajax_leorickey_kb_save_article', array($this, 'ajax_save_article'));
        add_action('wp_ajax_leorickey_kb_delete_article', array($this, 'ajax_delete_article'));
        add_action('wp_ajax_leorickey_kb_toggle_article', array($this, 'ajax_toggle_article'));
        add_action('wp_ajax_leorickey_kb_upload_document', array($this, 'ajax_upload_document'));
    }

    private static function can_manage() {
        return current_user_can('manage_leorickey_training');
    }

    /**
     * Shared by this class and Leorickey_Admin_Settings' training AJAX
     * handlers, so Manual Q&A / Website Training / file uploads all
     * detect duplicates the same way against the one content_hash
     * column, instead of each computing it differently.
     */
    public static function hash_text($text) {
        $normalized = strtolower(trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $text))));
        return md5($normalized);
    }

    // ===== Categories =====

    public function ajax_add_category() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!self::can_manage()) { wp_send_json_error(array('message' => 'Permission denied.')); return; }
        $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
        if (empty($name)) { wp_send_json_error(array('message' => 'Category name is required.')); return; }
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_kb_categories';
        $slug = sanitize_title($name);
        $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE slug = %s", $slug));
        if ($existing) { wp_send_json_error(array('message' => 'A category with that name already exists.')); return; }
        $wpdb->insert($table, array('name' => $name, 'slug' => $slug));
        wp_send_json_success(array('message' => 'Category added.', 'id' => $wpdb->insert_id));
    }

    public function ajax_delete_category() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!self::can_manage()) { wp_send_json_error(array('message' => 'Permission denied.')); return; }
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        if ($id <= 0) { wp_send_json_error(array('message' => 'Invalid category.')); return; }
        global $wpdb;
        // Articles in a deleted category move to "Uncategorized" (0)
        // rather than being deleted - never lose content as a side
        // effect of tidying up categories.
        $wpdb->update($wpdb->prefix . 'leorickey_kb_articles', array('category_id' => 0), array('category_id' => $id));
        $wpdb->delete($wpdb->prefix . 'leorickey_kb_categories', array('id' => $id));
        wp_send_json_success(array('message' => 'Category deleted. Its articles were moved to Uncategorized.'));
    }

    public static function get_categories() {
        global $wpdb;
        return $wpdb->get_results("SELECT * FROM {$wpdb->prefix}leorickey_kb_categories ORDER BY sort_order ASC, name ASC");
    }

    // ===== Articles =====

    public function ajax_save_article() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!self::can_manage()) { wp_send_json_error(array('message' => 'Permission denied.')); return; }
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
        $content = isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '';
        $category_id = isset($_POST['category_id']) ? (int) $_POST['category_id'] : 0;
        if (empty($title) || empty($content)) { wp_send_json_error(array('message' => 'Title and content are both required.')); return; }

        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_kb_articles';
        $hash = self::hash_text($title . ' ' . $content);

        $duplicate_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE content_hash = %s AND id != %d", $hash, $id));
        if ($duplicate_id) { wp_send_json_error(array('message' => 'An article with the same title and content already exists.')); return; }

        $data = array(
            'title' => $title,
            'content' => $content,
            'category_id' => $category_id,
            'content_hash' => $hash,
            'updated_at' => current_time('mysql'),
        );

        if ($id > 0) {
            $wpdb->update($table, $data, array('id' => $id));
            wp_send_json_success(array('message' => 'Article updated.', 'id' => $id));
        } else {
            $data['status'] = 'enabled';
            $wpdb->insert($table, $data);
            wp_send_json_success(array('message' => 'Article added.', 'id' => $wpdb->insert_id));
        }
    }

    public function ajax_delete_article() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!self::can_manage()) { wp_send_json_error(array('message' => 'Permission denied.')); return; }
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        if ($id <= 0) { wp_send_json_error(array('message' => 'Invalid article.')); return; }
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'leorickey_kb_articles', array('id' => $id));
        wp_send_json_success(array('message' => 'Article deleted.'));
    }

    public function ajax_toggle_article() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!self::can_manage()) { wp_send_json_error(array('message' => 'Permission denied.')); return; }
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $status = (isset($_POST['status']) && $_POST['status'] === 'enabled') ? 'enabled' : 'disabled';
        if ($id <= 0) { wp_send_json_error(array('message' => 'Invalid article.')); return; }
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'leorickey_kb_articles', array('status' => $status), array('id' => $id));
        wp_send_json_success(array('message' => $status === 'enabled' ? 'Article enabled.' : 'Article disabled.'));
    }

    /**
     * Search + category filter for the admin articles list - a plain
     * server-rendered GET-param filter (matches the existing pagination
     * pattern already used on the Users page), not a separate AJAX
     * endpoint.
     */
    public static function get_articles($search = '', $category_id = 0) {
        global $wpdb;
        $table = $wpdb->prefix . 'leorickey_kb_articles';
        $where = array('1=1');
        $params = array();
        if (!empty($search)) {
            $where[] = '(title LIKE %s OR content LIKE %s)';
            $like = '%' . $wpdb->esc_like($search) . '%';
            array_push($params, $like, $like);
        }
        if ($category_id > 0) {
            $where[] = 'category_id = %d';
            $params[] = $category_id;
        }
        $sql = "SELECT * FROM $table WHERE " . implode(' AND ', $where) . " ORDER BY category_id ASC, title ASC LIMIT 300";
        if (empty($params)) { return $wpdb->get_results($sql); }
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }

    // ===== PDF / DOCX / TXT training upload =====

    /**
     * Feeds the SAME leorickey_training_data table that Manual Q&A and
     * Website Training already use - one unified knowledge system, not
     * a separate upload-only store. Duplicate detection compares a hash
     * of the extracted text against existing training answers so the
     * same document can't be trained twice.
     */
    public function ajax_upload_document() {
        check_ajax_referer('leorickey_admin_nonce', 'nonce');
        if (!self::can_manage()) { wp_send_json_error(array('message' => 'Permission denied.')); return; }
        if (empty($_FILES['document']['tmp_name'])) { wp_send_json_error(array('message' => 'No file uploaded.')); return; }

        $file = $_FILES['document'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, array('pdf', 'docx', 'txt'), true)) {
            wp_send_json_error(array('message' => 'Only PDF, DOCX, and TXT files are supported.'));
            return;
        }
        if ($file['size'] > 10 * 1024 * 1024) {
            wp_send_json_error(array('message' => 'File is too large (10MB max).'));
            return;
        }

        if ($ext === 'txt') {
            $text = file_get_contents($file['tmp_name']);
            if ($text === false) { wp_send_json_error(array('message' => 'Could not read the uploaded file.')); return; }
        } else {
            $text = Leorickey_Ajax_Handler::extract_text($file['tmp_name'], $ext);
            if (is_wp_error($text)) { wp_send_json_error(array('message' => $text->get_error_message())); return; }
        }

        $text = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($text)));
        $text = mb_substr($text, 0, 8000);
        if (empty($text)) { wp_send_json_error(array('message' => 'No readable text found in that file.')); return; }

        global $wpdb;
        $training_table = $wpdb->prefix . 'leorickey_training_data';
        $hash = self::hash_text($text);
        $duplicate = $wpdb->get_var($wpdb->prepare("SELECT id FROM $training_table WHERE content_hash = %s", $hash));
        if ($duplicate) {
            wp_send_json_error(array('message' => 'This document\'s content has already been trained (duplicate detected).'));
            return;
        }

        $title = sanitize_text_field(pathinfo($file['name'], PATHINFO_FILENAME));
        $wpdb->insert($training_table, array(
            'question' => 'Content from uploaded file: ' . $title,
            'answer' => $text,
            'added_by' => get_current_user_id(),
            'content_hash' => $hash,
        ));
        wp_send_json_success(array('message' => 'Trained on "' . $title . '" successfully.'));
    }

    // ===== Admin rendering (Knowledge Base page, Help Center section) =====

    /**
     * Categories rendered as a collapsible accordion, each showing its
     * own articles - admin-side only, no frontend/widget markup here.
     */
    public static function render_manager() {
        $search = isset($_GET['kb_search']) ? sanitize_text_field(wp_unslash($_GET['kb_search'])) : '';
        $category_filter = isset($_GET['kb_category']) ? (int) $_GET['kb_category'] : 0;
        $categories = self::get_categories();
        $articles = self::get_articles($search, $category_filter);

        $articles_by_category = array();
        foreach ($articles as $article) {
            $articles_by_category[(int) $article->category_id][] = $article;
        }
        ?>
        <div class="leorickey-card">
            <h2><?php esc_html_e('Help Articles', 'leorickey'); ?></h2>
            <form method="get" style="margin-bottom:14px;">
                <input type="hidden" name="page" value="leorickey-knowledge-base" />
                <input type="search" name="kb_search" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search articles…', 'leorickey'); ?>" class="regular-text" />
                <select name="kb_category">
                    <option value="0"><?php esc_html_e('All Categories', 'leorickey'); ?></option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo esc_attr($cat->id); ?>" <?php selected($category_filter, $cat->id); ?>><?php echo esc_html($cat->name); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button"><?php esc_html_e('Filter', 'leorickey'); ?></button>
            </form>

            <div style="margin-bottom:14px;">
                <input type="text" id="leorickey-kb-new-category" placeholder="<?php esc_attr_e('New category name', 'leorickey'); ?>" class="regular-text" />
                <button type="button" class="button" id="leorickey-kb-add-category-btn"><?php esc_html_e('Add Category', 'leorickey'); ?></button>
                <span id="leorickey-kb-category-status" style="margin-left:8px;"></span>
            </div>

            <div class="leorickey-kb-accordion">
                <?php foreach ($categories as $cat):
                    $cat_articles = $articles_by_category[(int) $cat->id] ?? array(); ?>
                    <div class="leorickey-kb-accordion-item">
                        <button type="button" class="leorickey-kb-accordion-header">
                            <span class="dashicons dashicons-arrow-right-alt2"></span>
                            <?php echo esc_html($cat->name); ?> (<?php echo count($cat_articles); ?>)
                            <span class="leorickey-kb-delete-category button-link" data-id="<?php echo esc_attr($cat->id); ?>" style="float:right;color:#dc2626;"><?php esc_html_e('Delete Category', 'leorickey'); ?></span>
                        </button>
                        <div class="leorickey-kb-accordion-body" style="display:none;">
                            <?php self::render_articles_table($cat_articles, $categories); ?>
                            <?php self::render_article_form($cat->id); ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php $uncategorized = $articles_by_category[0] ?? array(); ?>
                <div class="leorickey-kb-accordion-item">
                    <button type="button" class="leorickey-kb-accordion-header">
                        <span class="dashicons dashicons-arrow-right-alt2"></span>
                        <?php esc_html_e('Uncategorized', 'leorickey'); ?> (<?php echo count($uncategorized); ?>)
                    </button>
                    <div class="leorickey-kb-accordion-body" style="display:none;">
                        <?php self::render_articles_table($uncategorized, $categories); ?>
                        <?php self::render_article_form(0); ?>
                    </div>
                </div>
            </div>
            <?php if (empty($categories) && empty($articles)): ?>
                <p class="description"><?php esc_html_e('No categories or articles yet - add a category above, then an article inside it.', 'leorickey'); ?></p>
            <?php endif; ?>
        </div>
        <?php
    }

    private static function render_articles_table($articles, $categories) {
        if (empty($articles)) {
            echo '<p class="description">' . esc_html__('No articles in this category yet.', 'leorickey') . '</p>';
            return;
        }
        echo '<table class="wp-list-table widefat fixed striped"><thead><tr><th>' . esc_html__('Title', 'leorickey') . '</th><th>' . esc_html__('Status', 'leorickey') . '</th><th>' . esc_html__('Views', 'leorickey') . '</th><th></th></tr></thead><tbody>';
        foreach ($articles as $article) {
            echo '<tr>';
            echo '<td>' . esc_html($article->title) . '</td>';
            echo '<td><label><input type="checkbox" class="leorickey-toggle leorickey-kb-toggle-article" data-id="' . esc_attr($article->id) . '" ' . checked($article->status, 'enabled', false) . ' /> ' . esc_html(ucfirst($article->status)) . '</label></td>';
            echo '<td>' . esc_html($article->views) . '</td>';
            echo '<td><button type="button" class="button button-small leorickey-kb-delete-article" data-id="' . esc_attr($article->id) . '">' . esc_html__('Delete', 'leorickey') . '</button></td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }

    private static function render_article_form($category_id) {
        ?>
        <div class="leorickey-kb-add-article" style="margin-top:10px;">
            <input type="hidden" class="leorickey-kb-article-category" value="<?php echo esc_attr($category_id); ?>" />
            <p><input type="text" class="regular-text leorickey-kb-article-title" placeholder="<?php esc_attr_e('Article title', 'leorickey'); ?>" /></p>
            <p><textarea rows="3" class="large-text leorickey-kb-article-content" placeholder="<?php esc_attr_e('Article content…', 'leorickey'); ?>"></textarea></p>
            <button type="button" class="button button-primary leorickey-kb-add-article-btn"><?php esc_html_e('Add Article', 'leorickey'); ?></button>
            <span class="leorickey-kb-article-status" style="margin-left:8px;"></span>
        </div>
        <?php
    }

    /**
     * Document upload card (PDF/DOCX/TXT) shown above the Manual Q&A /
     * Website Training cards on the Knowledge Base page.
     */
    public static function render_upload_card() {
        ?>
        <div class="leorickey-card">
            <h2><?php esc_html_e('Train from a Document', 'leorickey'); ?></h2>
            <p class="description"><?php esc_html_e('Upload a PDF, DOCX, or TXT file - its text is extracted and added to the same trained knowledge used by Manual Q&A and Website Training.', 'leorickey'); ?></p>
            <p><input type="file" id="leorickey-kb-document" accept=".pdf,.docx,.txt" /></p>
            <button type="button" class="button button-primary" id="leorickey-kb-upload-btn"><?php esc_html_e('Upload & Train', 'leorickey'); ?></button>
            <span id="leorickey-kb-upload-status" style="margin-left:10px;"></span>
        </div>
        <?php
    }
}
