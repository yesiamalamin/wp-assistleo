jQuery(document).ready(function ($) {
    "use strict";

    // Switches to the tab-content with the given id, if it exists on the
    // CURRENT page. Returns false for nav items that live on a different
    // admin page (Users/SMTP), so those clicks fall through to a normal
    // link navigation instead of being (silently) swallowed.
    function activateTab(target) {
        if (!target || !$("#" + target).length) { return false; }
        $(".leorickey-side-tab").removeClass("active");
        $('.leorickey-side-tab[data-tab="' + target + '"]').addClass("active");
        $(".leorickey-dashboard-content .tab-content").removeClass("active");
        $("#" + target).addClass("active");
        return true;
    }

    $(".leorickey-sidebar-nav .leorickey-side-tab").on("click", function (e) {
        var target = $(this).data("tab");
        if (activateTab(target)) {
            e.preventDefault();
            if (window.history && history.replaceState) {
                history.replaceState(null, "", "#" + target);
            }
        }
    });

    // Deep-link support: land on the right tab when arriving via a nav
    // link from a different admin page (e.g. clicking "AI Settings" while
    // on the Users page reloads this page with #tab-1 in the URL).
    var initialTab = window.location.hash.replace("#", "");
    if (initialTab) {
        activateTab(initialTab);
    }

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
});
