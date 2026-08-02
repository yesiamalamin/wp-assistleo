<?php
/**
 * Plugin Name: WP AssistLEO
 * Description: An all-in-one AI career support solution! WP AssistLEO brings smart job search, resume analysis, chatbot, mock interviews, and personalized job recommendations to your WordPress site. Empower your users with a smart career assistant in just one click!
 * Version: 1.13.0
 * Author: WP AssistLEO
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: leorickey
 * Domain Path: /languages
 */
if(!defined('WPINC')){die;}
define('LEORICKEY_VERSION','1.13.0');
define('LEORICKEY_PLUGIN_NAME','leorickey-ai');
define('LEORICKEY_PLUGIN_DIR',plugin_dir_path(__FILE__));
define('LEORICKEY_PLUGIN_URL',plugin_dir_url(__FILE__));
if(file_exists(LEORICKEY_PLUGIN_DIR.'vendor/autoload.php')){
require_once plugin_dir_path(__FILE__).'vendor/autoload.php';}
function leorickey_activate_plugin(){
require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-activation.php';
Leorickey_Activation::activate();}
function leorickey_deactivate_plugin() {
require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-activation.php';
Leorickey_Activation::deactivate();}
register_activation_hook(__FILE__,'leorickey_activate_plugin');
register_deactivation_hook(__FILE__,'leorickey_deactivate_plugin');
add_action('leorickey_retention_cleanup', function(){
    require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-activation.php';
    Leorickey_Activation::run_retention_cleanup();
});
add_action('leorickey_error_log_cleanup', function(){
    require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-error-logger.php';
    Leorickey_Error_Logger::cleanup();
});
add_action('leorickey_generate_ai_summaries', function(){
    require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-conversations.php';
    Leorickey_Conversations::generate_pending_summaries();
});
require_once LEORICKEY_PLUGIN_DIR.'includes/class-leorickey-main.php';
function leorickey_run_plugin(){
$plugin = new Leorickey_Main();
$plugin->run();}
leorickey_run_plugin();