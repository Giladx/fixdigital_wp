<?php

namespace FixdigitalIntegration;

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly.




class FrontendLoader extends FixController
{
    public function __construct()
    {
        parent::__construct();
        $this->_leadsLog = new LeadsLog();
        add_filter('cron_schedules', array($this, 'addCronSchedules'));
        add_action( 'wp_enqueue_scripts', array($this, 'initScripts'));
    }



    public function initScripts()
    {
        if (is_admin()) return;

        $script = null;

        $devMode =  empty($_GET['uco_dev_mode']) ? false : (int) $_GET['uco_dev_mode'];

        $fixdigitalIntegrationScriptUrl = $this->getAssembledJsDir('URL') . '/assembled_script.js';
        $fixdigitalIntegrationScriptPath = $this->getAssembledJsDir('PATH') . '/assembled_script.js';

        if ( !$devMode && file_exists($fixdigitalIntegrationScriptPath) ) {
            $script = 'FixdigitalIntegration';
            wp_register_script( $script, $fixdigitalIntegrationScriptUrl, array('jquery'), self::$_version, true );
            wp_enqueue_script( $script );
            // default inclusion of js-scripts
        } else {
            $scriptUrl = plugin_dir_url(__FILE__) . '../js/10_FixdigitalLocalStorage.js';
            wp_register_script( 'FixdigitalLocalStorage', $scriptUrl, array('jquery'), self::$_version, true );
            wp_enqueue_script( 'FixdigitalLocalStorage' );

            $scriptUrl = plugin_dir_url(__FILE__) . '../js/20_FixdigitalUtils.js';
            wp_register_script( 'FixdigitalUtils', $scriptUrl, array('jquery', 'FixdigitalLocalStorage'), self::$_version, true );
            wp_enqueue_script( 'FixdigitalUtils' );

            $scriptUrl = plugin_dir_url(__FILE__) . '../js/30_sendPageInfoToCrmOnView.js';
            wp_register_script( 'addPageViewCrmInfoScript', $scriptUrl, array('jquery', 'FixdigitalUtils'), self::$_version, true );
            wp_enqueue_script( 'addPageViewCrmInfoScript' );

            $scriptUrl = plugin_dir_url(__FILE__) . '../js/40_sendFormInfoToCrmOnSubmit.js';
            wp_register_script( 'addFormCrmInfoScript', $scriptUrl, array('jquery', 'FixdigitalUtils'), self::$_version, true );
            wp_enqueue_script( 'addFormCrmInfoScript' );

            $scriptUrl = plugin_dir_url(__FILE__) . '../js/50_replacePhoneNumbersByChannelId.js';
            wp_register_script( 'replacePhoneNumbersByChannelId', $scriptUrl, array('jquery', 'FixdigitalUtils'), self::$_version, true );
            wp_enqueue_script( 'replacePhoneNumbersByChannelId' );
        }

        $this->initPageViewCrmInfoScriptData($script);
        $this->initFormInfoCrmScriptData($script);
        $this->initReplacePhoneByChannelIdScriptData($script);
    }



    public function initReplacePhoneByChannelIdScriptData($script)
    {
        $disableReplacing = \defined('DISABLE_FIX_SMARTPHONE_REPLACING') && DISABLE_FIX_SMARTPHONE_REPLACING;

        $script = $script ? $script : 'replacePhoneNumbersByChannelId';

        $scriptData = array(
            'urlToGetPhone'    => $this->getRequestUrlToCrm('phone', true, false),
            'listSelectors'    => $this->_setSelectorsVars(),
            'disableReplacing' => $disableReplacing
        );

        wp_localize_script( $script, 'dataForPhoneReplacingScriptFromPhp', $scriptData );
    }



    public function initFormInfoCrmScriptData($script)
    {
        $script = $script ? $script : 'addFormCrmInfoScript';

        $formPageData = $this->getFormPageData();

        // pass params from PHP to the included stript
        wp_localize_script( $script, 'formPageDataFromPhp', $formPageData );
    }



    public function initPageViewCrmInfoScriptData($script)
    {
        $script = $script ? $script : 'addPageViewCrmInfoScript';

        global $wp_query;

        $urlSchema = stripos($_SERVER['SERVER_PROTOCOL'],'https') === true ? 'https://' : 'http://';

        $blogId = is_multisite() ? get_current_blog_id() : 0;

        // pass params from PHP to the included stript
        $pageInfoData = array(
            'multisiteCrmId'         => (int) $this->getOption('multisiteCrmId'),
            'ClientID'               => $this->getOption('clientId'),
            'TenantID'               => $this->getOption('tenantId'),
            'projectID'              => $blogId,
            'pageId'                 => ($wp_query && $wp_query->post) ? $wp_query->post->ID : 0,
            'projectTypeID'          => $this->getPagesType($blogId),
            'pageUrl'                => $urlSchema . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'],
            'requestUrlToCrm'        => $this->getRequestUrlToCrm('page', true, false),
            'integrationsScriptsUrl' => $this->getRequestUrlToCrm('int_scripts', true, false),
            'currReferer'            => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : null,
            'propertyId'             => $this->getProjectId($blogId),
            'propertyTypeId'         => $this->getPagesType($blogId),
            'system'                 => $this->_utils->isCustomBlog() ? 0 : 1,
            'version'                => self::$_version
        );

        $pageInfoData = array_merge($_GET, $pageInfoData);

        wp_localize_script( $script, 'pageInfoDataFromPhp', $pageInfoData );
    }



    public function addCronSchedules($schedules)
    {
        if (!isset($schedules["10sec"])) {
            $schedules["10sec"] = array(
                'interval' => 10,
                'display' => __('Once every 10 seconds')
            );
        }
        return $schedules;
    }



    public function onActivate()
    {
        $this->_checkRequiredExtensions();

        $this->_leadsLog->onActivate();

        wp_clear_scheduled_hook( 'resentFailedLeadsToCrmCron' );
        wp_schedule_event( time(), '10sec', 'resentFailedLeadsToCrmCron');

        $this->assembleAndMinifyJsFiles();
    }



    private function _checkRequiredExtensions()
    {
        $missing_extensions = [];

        if (!function_exists('mb_stristr')) {
            $missing_extensions[] = 'mbstring';
        }

        if (!function_exists('curl_init')) {
            $missing_extensions[] = 'curl';
        }

        if (!empty($missing_extensions)) {
            $extensionsListHtml = '<ul>';
            foreach ($missing_extensions as $extension) {
                $extensionsListHtml .= "<li><strong>$extension</strong></li>";
            }
            $extensionsListHtml .= '</ul>';

            $message = sprintf(
                __('Plugin <strong>"Fixdigital Integration"</strong> cannot be activated.<br />
                    The following PHP extension(s) are missing and should be installed to use the plugin: %s.', 'fixdigital-integration'),
                $extensionsListHtml
            );

            $this->_showErrorNotice($message);
        }
    }




    private function _showErrorNotice($message)
    {
        if (version_compare(get_bloginfo('version'), '5.2', '<')) {
            exit($message);
        } else {
            wp_die(
                $message,
                'Cannot activate plugin: "Fixdigital integration"',
                ['back_link' => true]
            );
        }
    }




    public function onDeactivate()
    {
        // remove cron-hook
        wp_clear_scheduled_hook('resentFailedLeadsToCrmCron');
    }



    public function assembleAndMinifyJsFiles()
    {
        $pluginJsDir = plugin_dir_path( __FILE__  ) . '../js/';
        $assembledJsDir = $this->getAssembledJsDir('PATH');

        $dirCreated = wp_mkdir_p($assembledJsDir);
        if (!$dirCreated) {
            $errMsg = "Plugin: 'fixdigital-integration' cannot be activated. Cannot create directory '$pluginJsDir'";
            $this->_showErrorNotice($errMsg);
        }

        if (!is_readable($pluginJsDir)) {
            $errMsg = "Plugin: 'fixdigital-integration' cannot be activated. Directory '$pluginJsDir' is not readable";
            $this->_showErrorNotice($errMsg);
        }

        if (!is_writable($assembledJsDir)) {
            $errMsg = "Plugin: 'fixdigital-integration' cannot be activated. Directory '$assembledJsDir' is not writable";
            $this->_showErrorNotice($errMsg);
        }

        $assembledJs = $assembledJsDir . '/assembled_script.js';

        // remove assembled file to then recreate it again
        if (file_exists($assembledJs)) {
            @unlink($assembledJs);
            if (file_exists($assembledJs)) {
                exit("Plugin: 'fixdigital-integration' cannot be activated. Cannot remove file: '$assembledJs'.");
            }
        }

        $assembledFileContent = '';

        $jsFilesForAssembling = scandir($pluginJsDir);
        if (!is_array($jsFilesForAssembling)) return;
        $jsFilesForAssembling = array_values( array_diff($jsFilesForAssembling, array('.', '..')) );

        foreach ($jsFilesForAssembling as $file) {
            if (!preg_match('/^[0-9]{2}_[\S]+\.js$/', $file)) continue; // only js-files which names are started from two digits should be assembled

            $filePath = $pluginJsDir . $file;
            $assembledFileContent .= "\n" . file_get_contents($filePath);
        }

        file_put_contents($assembledJs, $assembledFileContent);
    }



    private function getAssembledJsDir($type='PATH')
    {
        if ($type === 'URL') {
            $result = plugin_dir_url(__FILE__) . '../js';
        } else {
            $result = plugin_dir_path(__FILE__) . '../js';
        }

        return $result;
    }

}