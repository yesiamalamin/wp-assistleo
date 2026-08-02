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
});
