jQuery(document).ready(function ($) {
    "use strict";

    // Sidebar nav is now real per-page links (admin.php?page=...), not
    // JS-toggled tabs - no click handler needed for navigation itself.

    $(document).on("click", ".leorickey-view-thread-btn", function () {
        var targetId = $(this).data("target");
        $("#" + targetId).toggle();
        $(this).text($(this).text() === "View" ? "Hide" : "View");
    });

    function updateLivePreview() {
        var $preview = $(".leorickey-preview-window");
        if (!$preview.length) { return; }
        var primary = $('[data-preview="primary_color"]').val() || "#2563eb";
        var headerBg = $('[data-preview="header_bg_color"]').val() || "#ffffff";
        var botBubbleBg = $('[data-preview="bot_bubble_bg_color"]').val() || "#ffffff";
        var themeMode = $('[data-preview="theme_mode"]').val() || "light";

        $preview.toggleClass("is-dark", themeMode === "dark");
        $(".leorickey-preview-user").css("background-color", primary);
        if (themeMode !== "dark") {
            $(".leorickey-preview-header").css("background-color", headerBg);
            $(".leorickey-preview-bot").css("background-color", botBubbleBg);
        } else {
            $(".leorickey-preview-header").css("background-color", "");
            $(".leorickey-preview-bot").css("background-color", "");
        }
    }

    // Color pickers fire their change event on the underlying input;
    // Iris (WP's color picker) also triggers a plain "change".
    $(document).on("change input", "[data-preview]", updateLivePreview);
    updateLivePreview();

    // --- Training tab ---
    // --- Training tab ---
    $(document).on("click", "#leorickey-train-url-btn", function () {
        var url = $("#leorickey-training-url").val().trim();
        var $status = $("#leorickey-training-url-status");
        var $btn = $(this);
        if (!url) {
            $status.text("Please enter a URL.").css("color", "#dc2626");
            return;
        }
        $btn.prop("disabled", true).text("Fetching...");
        $status.text("");
        $.ajax({
            url: leorickey_admin.ajax_url,
            type: "POST",
            data: { action: "leorickey_train_from_url", nonce: leorickey_admin.nonce, url: url },
            success: function (response) {
                $btn.prop("disabled", false).text("Fetch & Train");
                if (response.success) {
                    $status.text(response.data.message).css("color", "#16a34a");
                    setTimeout(function () { location.reload(); }, 1200);
                } else {
                    $status.text((response.data && response.data.message) || "Error").css("color", "#dc2626");
                }
            },
            error: function () {
                $btn.prop("disabled", false).text("Fetch & Train");
                $status.text("Connection error.").css("color", "#dc2626");
            }
        });
    });

    $(document).on("click", "#leorickey-add-training-btn", function () {
        var question = $("#leorickey-training-question").val().trim();
        var answer = $("#leorickey-training-answer").val().trim();
        var $status = $("#leorickey-training-status");
        if (!question || !answer) {
            $status.text("Please fill in both fields.").css("color", "#dc2626");
            return;
        }
        $.ajax({
            url: leorickey_admin.ajax_url,
            type: "POST",
            data: { action: "leorickey_add_training", nonce: leorickey_admin.nonce, question: question, answer: answer },
            success: function (response) {
                if (response.success) {
                    $status.text("Added!").css("color", "#16a34a");
                    location.reload();
                } else {
                    $status.text((response.data && response.data.message) || "Error").css("color", "#dc2626");
                }
            }
        });
    });

    $(document).on("click", ".leorickey-delete-training-btn", function () {
        if (!confirm("Delete this trained answer?")) { return; }
        var id = $(this).data("id");
        var $row = $(this).closest("tr");
        $.ajax({
            url: leorickey_admin.ajax_url,
            type: "POST",
            data: { action: "leorickey_delete_training", nonce: leorickey_admin.nonce, id: id },
            success: function (response) {
                if (response.success) { $row.fadeOut(200, function () { $row.remove(); }); }
            }
        });
    });

    $(document).on("click", "#leorickey-save-training-roles-btn", function () {
        var roles = [];
        $(".leorickey-training-role-cb:checked").each(function () { roles.push($(this).val()); });
        var $status = $("#leorickey-training-roles-status");
        $.ajax({
            url: leorickey_admin.ajax_url,
            type: "POST",
            data: { action: "leorickey_save_training_roles", nonce: leorickey_admin.nonce, roles: roles },
            success: function (response) {
                $status.text(response.success ? "Saved!" : "Error saving.").css("color", response.success ? "#16a34a" : "#dc2626");
            }
        });
    });

    // --- Tools tab ---
    $(document).on("click", "#leorickey-repair-db-btn", function () {
        if (!window.confirm("Re-check and repair plugin database tables now? Existing data is never touched.")) { return; }
        var $btn = $(this);
        var $status = $("#leorickey-repair-db-status");
        $btn.prop("disabled", true);
        $.ajax({
            url: leorickey_admin.ajax_url,
            type: "POST",
            data: { action: "leorickey_repair_database", nonce: leorickey_admin.nonce },
            success: function (response) {
                var msg = response.success ? (response.data && response.data.message) : ((response.data && response.data.message) || "Error.");
                $status.text(msg).css("color", response.success ? "#16a34a" : "#dc2626");
            },
            error: function () { $status.text("Connection error.").css("color", "#dc2626"); },
            complete: function () { $btn.prop("disabled", false); }
        });
    });

    $(document).on("click", "#leorickey-clear-cache-btn", function () {
        if (!window.confirm("Clear the WordPress object cache?")) { return; }
        var $btn = $(this);
        var $status = $("#leorickey-clear-cache-status");
        $btn.prop("disabled", true);
        $.ajax({
            url: leorickey_admin.ajax_url,
            type: "POST",
            data: { action: "leorickey_clear_cache", nonce: leorickey_admin.nonce },
            success: function (response) {
                var msg = response.success ? (response.data && response.data.message) : ((response.data && response.data.message) || "Error.");
                $status.text(msg).css("color", response.success ? "#16a34a" : "#dc2626");
            },
            error: function () { $status.text("Connection error.").css("color", "#dc2626"); },
            complete: function () { $btn.prop("disabled", false); }
        });
    });

    $(document).on("click", "#leorickey-import-settings-btn", function () {
        var json = $("#leorickey-import-json").val().trim();
        var $status = $("#leorickey-import-settings-status");
        if (!json) { $status.text("Paste settings JSON first.").css("color", "#dc2626"); return; }
        if (!window.confirm("Import these settings? This will overwrite matching current settings.")) { return; }
        $.ajax({
            url: leorickey_admin.ajax_url,
            type: "POST",
            data: { action: "leorickey_import_settings", nonce: leorickey_admin.nonce, settings_json: json },
            success: function (response) {
                if (response.success) {
                    $status.text(response.data.message).css("color", "#16a34a");
                    setTimeout(function () { location.reload(); }, 1200);
                } else {
                    $status.text((response.data && response.data.message) || "Error").css("color", "#dc2626");
                }
            },
            error: function () { $status.text("Connection error.").css("color", "#dc2626"); }
        });
    });

    // Shared helper: triggers a browser download of CSV text returned
    // by an AJAX call - same pattern already used on the Users page.
    function leorickeyDownloadCsv(csvText, filename) {
        var a = document.createElement("a");
        var blob = new Blob([csvText], { type: "text/csv" });
        var url = window.URL.createObjectURL(blob);
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        window.URL.revokeObjectURL(url);
    }

    // --- Knowledge Base: categories/articles accordion ---
    $(document).on("click", ".leorickey-kb-accordion-header", function (e) {
        if ($(e.target).hasClass("leorickey-kb-delete-category")) { return; }
        $(this).find(".dashicons").toggleClass("dashicons-arrow-right-alt2 dashicons-arrow-down-alt2");
        $(this).next(".leorickey-kb-accordion-body").slideToggle(150);
    });

    $(document).on("click", "#leorickey-kb-add-category-btn", function () {
        var name = $("#leorickey-kb-new-category").val().trim();
        var $status = $("#leorickey-kb-category-status");
        if (!name) { $status.text("Enter a category name.").css("color", "#dc2626"); return; }
        $.ajax({
            url: leorickey_admin.ajax_url, type: "POST",
            data: { action: "leorickey_kb_add_category", nonce: leorickey_admin.nonce, name: name },
            success: function (response) {
                if (response.success) { location.reload(); }
                else { $status.text((response.data && response.data.message) || "Error").css("color", "#dc2626"); }
            }
        });
    });

    $(document).on("click", ".leorickey-kb-delete-category", function () {
        if (!window.confirm("Delete this category? Its articles will be moved to Uncategorized.")) { return; }
        $.ajax({
            url: leorickey_admin.ajax_url, type: "POST",
            data: { action: "leorickey_kb_delete_category", nonce: leorickey_admin.nonce, id: $(this).data("id") },
            success: function (response) { if (response.success) { location.reload(); } }
        });
    });

    $(document).on("click", ".leorickey-kb-add-article-btn", function () {
        var $wrap = $(this).closest(".leorickey-kb-add-article");
        var title = $wrap.find(".leorickey-kb-article-title").val().trim();
        var content = $wrap.find(".leorickey-kb-article-content").val().trim();
        var categoryId = $wrap.find(".leorickey-kb-article-category").val();
        var $status = $wrap.find(".leorickey-kb-article-status");
        if (!title || !content) { $status.text("Title and content are required.").css("color", "#dc2626"); return; }
        $.ajax({
            url: leorickey_admin.ajax_url, type: "POST",
            data: { action: "leorickey_kb_save_article", nonce: leorickey_admin.nonce, title: title, content: content, category_id: categoryId },
            success: function (response) {
                if (response.success) { location.reload(); }
                else { $status.text((response.data && response.data.message) || "Error").css("color", "#dc2626"); }
            }
        });
    });

    $(document).on("click", ".leorickey-kb-delete-article", function () {
        if (!window.confirm("Delete this article?")) { return; }
        var $row = $(this).closest("tr");
        $.ajax({
            url: leorickey_admin.ajax_url, type: "POST",
            data: { action: "leorickey_kb_delete_article", nonce: leorickey_admin.nonce, id: $(this).data("id") },
            success: function (response) { if (response.success) { $row.fadeOut(200, function () { $row.remove(); }); } }
        });
    });

    $(document).on("change", ".leorickey-kb-toggle-article", function () {
        var $cb = $(this);
        $.ajax({
            url: leorickey_admin.ajax_url, type: "POST",
            data: { action: "leorickey_kb_toggle_article", nonce: leorickey_admin.nonce, id: $cb.data("id"), status: $cb.is(":checked") ? "enabled" : "disabled" }
        });
    });

    $(document).on("click", "#leorickey-kb-upload-btn", function () {
        var fileInput = document.getElementById("leorickey-kb-document");
        var $status = $("#leorickey-kb-upload-status");
        var $btn = $(this);
        if (!fileInput.files.length) { $status.text("Choose a file first.").css("color", "#dc2626"); return; }
        var formData = new FormData();
        formData.append("action", "leorickey_kb_upload_document");
        formData.append("nonce", leorickey_admin.nonce);
        formData.append("document", fileInput.files[0]);
        $btn.prop("disabled", true).text("Uploading...");
        $status.text("");
        $.ajax({
            url: leorickey_admin.ajax_url, type: "POST", data: formData, processData: false, contentType: false,
            success: function (response) {
                $btn.prop("disabled", false).text("Upload & Train");
                if (response.success) { $status.text(response.data.message).css("color", "#16a34a"); }
                else { $status.text((response.data && response.data.message) || "Error").css("color", "#dc2626"); }
            },
            error: function () {
                $btn.prop("disabled", false).text("Upload & Train");
                $status.text("Connection error.").css("color", "#dc2626");
            }
        });
    });

    // --- Conversations ---
    $(document).on("click", "#leorickey-conv-export-csv-btn", function () {
        $.ajax({
            url: leorickey_admin.ajax_url, type: "POST",
            data: { action: "leorickey_export_conversations_csv", nonce: leorickey_admin.nonce },
            success: function (response) { if (response.success) { leorickeyDownloadCsv(response.data, "leorickey-conversations.csv"); } }
        });
    });

    $(document).on("change", ".leorickey-conv-important-cb", function () {
        var $cb = $(this);
        var id = $cb.closest(".leorickey-conv-detail").data("id");
        $.ajax({
            url: leorickey_admin.ajax_url, type: "POST",
            data: { action: "leorickey_mark_important", nonce: leorickey_admin.nonce, id: id, important: $cb.is(":checked") ? "1" : "0" }
        });
    });

    $(document).on("click", ".leorickey-conv-save-notes-btn", function () {
        var $wrap = $(this).closest(".leorickey-conv-detail");
        var id = $wrap.data("id");
        var notes = $wrap.find(".leorickey-conv-notes").val();
        var $status = $wrap.find(".leorickey-conv-action-status");
        $.ajax({
            url: leorickey_admin.ajax_url, type: "POST",
            data: { action: "leorickey_save_conversation_notes", nonce: leorickey_admin.nonce, id: id, notes: notes },
            success: function (response) {
                $status.text(response.success ? "Saved." : "Error.").css("color", response.success ? "#16a34a" : "#dc2626");
            }
        });
    });

    $(document).on("click", ".leorickey-conv-delete-btn", function () {
        if (!window.confirm("Delete this conversation? This cannot be undone.")) { return; }
        var $wrap = $(this).closest(".leorickey-conv-detail");
        var id = $wrap.data("id");
        $.ajax({
            url: leorickey_admin.ajax_url, type: "POST",
            data: { action: "leorickey_delete_conversation", nonce: leorickey_admin.nonce, id: id },
            success: function (response) { if (response.success) { $wrap.closest("tr").prev("tr").remove(); $wrap.closest("tr").remove(); } }
        });
    });

    $(document).on("click", ".leorickey-conv-summary-btn", function () {
        var $wrap = $(this).closest(".leorickey-conv-detail");
        var id = $wrap.data("id");
        var $btn = $(this);
        var $text = $wrap.find(".leorickey-conv-summary-text");
        $btn.prop("disabled", true).text("Generating...");
        $.ajax({
            url: leorickey_admin.ajax_url, type: "POST",
            data: { action: "leorickey_generate_conversation_summary", nonce: leorickey_admin.nonce, id: id },
            success: function (response) {
                $btn.prop("disabled", false).text("Generate Summary");
                if (response.success) { $text.text(response.data.summary); }
                else { $text.text((response.data && response.data.message) || "Error"); }
            },
            error: function () {
                $btn.prop("disabled", false).text("Generate Summary");
                $text.text("Connection error.");
            }
        });
    });

    // --- Error Logs ---
    $(document).on("click", "#leorickey-errlog-export-csv-btn", function () {
        $.ajax({
            url: leorickey_admin.ajax_url, type: "POST",
            data: { action: "leorickey_export_error_log_csv", nonce: leorickey_admin.nonce },
            success: function (response) { if (response.success) { leorickeyDownloadCsv(response.data, "leorickey-error-log.csv"); } }
        });
    });

    $(document).on("click", ".leorickey-errlog-delete-btn", function () {
        if (!window.confirm("Delete this log entry?")) { return; }
        var $row = $(this).closest("tr");
        $.ajax({
            url: leorickey_admin.ajax_url, type: "POST",
            data: { action: "leorickey_delete_error_log_entry", nonce: leorickey_admin.nonce, id: $(this).data("id") },
            success: function (response) { if (response.success) { $row.fadeOut(200, function () { $row.remove(); }); } }
        });
    });

    $(document).on("click", "#leorickey-errlog-delete-all-btn", function () {
        if (!window.confirm("Delete ALL log entries matching the current filters? This cannot be undone.")) { return; }
        var $form = $(this).closest("form");
        $.ajax({
            url: leorickey_admin.ajax_url, type: "POST",
            data: {
                action: "leorickey_delete_all_error_logs", nonce: leorickey_admin.nonce,
                search: $form.find('[name="err_search"]').val(),
                severity: $form.find('[name="err_severity"]').val(),
                date_from: $form.find('[name="err_date_from"]').val(),
                date_to: $form.find('[name="err_date_to"]').val()
            },
            success: function (response) { if (response.success) { location.reload(); } }
        });
    });
});
