/**
 * WP AssistLEO - Session Unifier
 * -----------------------------------
 * The 4 chatbot tabs (chat, mock interview, CV analysis, job search) each
 * fire their own AJAX calls, and historically some of those calls sent a
 * different (or missing) session_id than the others. Because the server
 * keys a visitor's shared memory - their name, email, profession, CV score,
 * interview progress - off that session_id, a mismatch meant each tab
 * looked like a brand new stranger and re-asked for the same details.
 *
 * This script fixes that at the transport layer, without touching the
 * (minified) main chatbot script: it picks ONE stable session id per
 * browser, stores it in localStorage so it survives reloads, and then
 * transparently stamps it onto every leorickey_* AJAX request - whichever tab
 * fired it. One identity, shared everywhere.
 *
 * It deliberately does its work inside jQuery's global ajaxSend hook so it
 * catches requests made by any of the plugin's scripts, obfuscated or not.
 */
(function () {
    'use strict';

    if (typeof jQuery === 'undefined') { return; }

    var STORAGE_KEY = 'leorickey_unified_session_id';

    function makeId() {
        // Reasonably unique without needing crypto; the server also
        // defends against collisions/empties on its side.
        return 'session_' + Date.now() + '_' + Math.random().toString(36).substr(2, 12);
    }

    function getUnifiedId() {
        var id = null;
        try { id = window.localStorage.getItem(STORAGE_KEY); } catch (e) { id = null; }
        if (!id) {
            id = makeId();
            try { window.localStorage.setItem(STORAGE_KEY, id); } catch (e) { /* private mode - fall back to in-memory */ }
        }
        return id;
    }

    // Resolve once per page load and keep it stable for the whole visit.
    var UNIFIED_ID = getUnifiedId();
    // Expose it so the rest of the plugin (and debugging) can read it.
    window.leorickey_session_id = UNIFIED_ID;
    if (window.leorickey_chatbot_params) {
        window.leorickey_chatbot_params.session_id = UNIFIED_ID;
    }

    // Every leorickey_* action that hits admin-ajax gets the same session id
    // stamped in, so all 4 tabs share one server-side memory.
    var LEORICKEY_ACTIONS = [
        'leorickey_handle_chat',
        'leorickey_cv_analysis',
        'leorickey_save_user_data',
        'leorickey_get_form_status',
        'leorickey_submit_form',
        'leorickey_clear_session',
        'leorickey_voice_to_text',
        'leorickey_text_to_speech',
        'leorickey_feedback',
        'leorickey_request_human'
    ];

    function looksLikeLeorickeyRequest(data) {
        if (!data) { return false; }
        // FormData (file uploads / voice): check via .get if available.
        if (typeof FormData !== 'undefined' && data instanceof FormData) {
            try {
                var a = data.get('action');
                return a && LEORICKEY_ACTIONS.indexOf(a) !== -1;
            } catch (e) { return false; }
        }
        // String-encoded body.
        if (typeof data === 'string') {
            for (var i = 0; i < LEORICKEY_ACTIONS.length; i++) {
                if (data.indexOf('action=' + LEORICKEY_ACTIONS[i]) !== -1) { return data; }
            }
            return false;
        }
        // Plain object.
        if (typeof data === 'object' && data.action) {
            return LEORICKEY_ACTIONS.indexOf(data.action) !== -1;
        }
        return false;
    }

    jQuery(document).ajaxSend(function (event, jqxhr, settings) {
        try {
            var data = settings.data;

            if (typeof FormData !== 'undefined' && data instanceof FormData) {
                var act = data.get('action');
                if (act && LEORICKEY_ACTIONS.indexOf(act) !== -1) {
                    // Overwrite/append a single consistent id.
                    if (data.has('session_id')) { data.set('session_id', UNIFIED_ID); }
                    else { data.append('session_id', UNIFIED_ID); }
                }
                return;
            }

            if (typeof data === 'string') {
                if (looksLikeLeorickeyRequest(data)) {
                    // Strip any existing session_id, then append ours.
                    var cleaned = data.replace(/(^|&)session_id=[^&]*/g, '').replace(/^&/, '');
                    settings.data = cleaned + (cleaned ? '&' : '') + 'session_id=' + encodeURIComponent(UNIFIED_ID);
                }
                return;
            }

            if (data && typeof data === 'object') {
                if (data.action && LEORICKEY_ACTIONS.indexOf(data.action) !== -1) {
                    data.session_id = UNIFIED_ID;
                }
            }
        } catch (e) {
            // Never let a session-stamping hiccup break the actual request.
            if (window.console && console.warn) { console.warn('LeoRickey session unifier skipped a request:', e); }
        }
    });
})();
