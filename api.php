<?php
/*
Plugin Name: Fixdigital, integration
Description: Services to interact with Fixdigital CRM
Version: 2.35.1
Author: fixdigital
*/

namespace FixdigitalIntegration;

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly.


define('FIXDIGITAL_INTEGRATION_PLUGIN_ID', 'web_group_crm_id');
define('FIXDIGITAL_INTEGRATION_PLUGIN_NAME', 'Fixdigital Integration');
define('WEB_GROUP_CRM_OPTIONS', 'web_group_crm_options');
define('FI_CHECKOUT', 'checkout');


require_once 'classes/FixController.php';
require_once 'classes/LeadsLog.php';
require_once 'classes/UploadedFileLinkFinder.php';
require_once 'classes/FrontendLoader.php';
require_once 'classes/FixdigitalCrmUtils.php';
require_once 'classes/LeadsSender.php';
require_once 'classes/FormSender.php';
require_once 'classes/GravityFormHandler.php';

require_once 'classes/FixdigitalCrmIntegrationApi.php';
require_once 'classes/LeadsLog.php';
require_once 'layouts/Layouts.php';


FixController::initVersion(__FILE__);

/**
 * initialization all js
 */
$scripts = new FrontendLoader();

/**
 * initialization layouts for admin panel
 */
$layouts = new Layouts();
$layouts->init();

/**
 * Leads log
 */
$leadLogs = new LeadsLog();
$leadLogs->init();

/**
 * Leads
 */
$lead = new LeadsSender();
$lead->init();

/**
 * initialization
 */
$FI = new FormSender();
$FI->init();


// init plugin update checker
require_once __DIR__ . '/plugin-update-checker/plugin-update-checker.php';
$myUpdateChecker = \Puc_v4_Factory::buildUpdateChecker(
    'https://wp-plugins.ln3.tempurl.info/plugin-update-checker/fixdigital-integration.json',
    __FILE__, //Full path to the main plugin file
    'fixdigital-integration'
);


register_activation_hook( __FILE__, array($scripts , 'onActivate') );
register_deactivation_hook( __FILE__, array($scripts , 'onDeactivate') );
add_action( 'upgrader_process_complete', array($scripts , 'onActivate'), 100, 2 );

