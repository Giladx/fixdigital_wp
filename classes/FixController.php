<?php

namespace FixdigitalIntegration;

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly.




class FixController
{
    static public $_version;

    protected static $_fieldsNamesTypesMap = null;
    protected static $_mailer = null;

    protected $_leadsLog = null;
    protected $_utils = null;
    protected $_api = null;
    protected $_formPageData = null;
    protected $_localStorageData = null;  // data passed from browser's localStorage

    protected $_defaultCrmUrlForFormsLeads = 'https://api.fixdigital.co.il/add-lead-wordpress';
    protected $_defaultCrmUrlForPagesViews = 'https://api.fixdigital.co.il/add-view-wordpress';
    protected $_defaultUrlForIntegrationScripts = 'https://api.fixdigital.co.il/google-analytics-wp';
    protected $_defaultCrmUrlForPhoneNumbers = 'https://www.fixdigital.co.il/api/phones/forchannel/';
    protected $_defaultLabelsForNameMapping = "שם\nname";
    protected $_defaultLabelsForEmailMapping = "מייל\nemail";
    protected $_defaultLabelsForPhoneMapping = "טלפון\nphone";
    protected $_defaultFormsFieldsToExcludeLeadSending = "UserKey,PelecardStatusCode,PelecardTransactionId\ncreateuser,user_login";
    protected $_leadWasSent = false;



    static public function initVersion( $mainPluginFile )
    {
        // set plugin version
        $pluginData     = get_file_data( $mainPluginFile, array( 'Version' => 'Version' ), false );
        self::$_version = isset( $pluginData['Version'] ) ? $pluginData['Version'] : '0.0.0';
    }


    /*
     *  Get plugin version
     */
    public function __construct()
    {
        $this->_utils = new FixdigitalCrmUtils();
    }



    public function getFormPageData()
    {
        if ($this->_formPageData === null) {
            global $post;

            $sendLeadsOnlyFromForms = trim( $this->getOption( 'sendLeadsOnlyFromForms' ) );
            $sendLeadsOnlyFromForms = explode("\n", $sendLeadsOnlyFromForms);
            if (is_array($sendLeadsOnlyFromForms)) {
                $sendLeadsOnlyFromForms = array_map('trim', $sendLeadsOnlyFromForms);
                $sendLeadsOnlyFromForms = array_filter($sendLeadsOnlyFromForms);
                $sendLeadsOnlyFromForms = array_unique($sendLeadsOnlyFromForms);
                $sendLeadsOnlyFromForms = array_values($sendLeadsOnlyFromForms);
            } else {
                $sendLeadsOnlyFromForms = array();
            }

            $urlSchema = stripos( $_SERVER['SERVER_PROTOCOL'], 'https' ) === true ? 'https://' : 'http://';

            $this->_formPageData = array(
                'pageId'      => $post ? $post->ID : 0,
                'formPageUrl' => $urlSchema . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'],
                'getParams'   => $_GET,
                'referrer'    => isset( $_SERVER['HTTP_REFERER'] ) ? $_SERVER['HTTP_REFERER'] : null,
                'sendLeadsOnlyFromForms' => $sendLeadsOnlyFromForms
            );
        }

        return $this->_formPageData;
    }



    public function getOption( $opt, $useMultisiteOptionValueAsDefault = true )
    {
        $result = null;

        if( is_multisite() ){
            $blogOptions = array();
            $msOptions   = get_site_option( WEB_GROUP_CRM_OPTIONS );

            if( is_network_admin() ){
                $result = isset( $msOptions[ $opt ] ) ? $msOptions[ $opt ] : null;

            } else {
                $blogOptions = get_option( WEB_GROUP_CRM_OPTIONS );
                $result      = isset( $blogOptions[ $opt ] ) ? $blogOptions[ $opt ] : null;

                if( ! $result && $useMultisiteOptionValueAsDefault ){
                    $result = isset( $msOptions[ $opt ] ) ? $msOptions[ $opt ] : null;
                }
            }

        } else {
            $options = get_option( WEB_GROUP_CRM_OPTIONS );
            $result  = isset( $options[ $opt ] ) ? $options[ $opt ] : null;
        }

        return $result;
    }



    public function getRequestUrlToCrm( $type, $useDefaultValue = true, $attachQuery = true )
    {
        if( $type === 'form' ){
            $opt = 'formSentRequestUrl';
        } else if( $type === 'page' ){
            $opt = 'pageOpenedRequestUrl';
        } else if( $type === 'int_scripts' ){
            $opt = 'integrationsScriptsUrl';
        } else if( $type === 'phone' ){
            $opt = 'phoneFromCrmUrl';
        }

        $url = trim( $this->getOption( $opt ) );

        if( ! $url && $useDefaultValue ){
            if( $type === 'form' ){
                $url = $this->_defaultCrmUrlForFormsLeads;
            } else if( $type === 'page' ){
                $url = $this->_defaultCrmUrlForPagesViews;
            } else if( $type === 'int_scripts' ){
                $url = $this->_defaultUrlForIntegrationScripts;
            } else if( $type === 'phone' ){
                $url = $this->_defaultCrmUrlForPhoneNumbers;
            }
        }

        if( $attachQuery ){
            $url = $url . $this->_getCookie( 'fixdigital-origin_query_string_for_crm' );
            $url = str_replace( ' ', '+', $url ); //  otherwise the url can contains the spaces and the lead will not be sent
        }

        return $url;
    }


    /*
     *  If true then the built-in WP cron scheduler will be used to send failed leads from log
     *  If false then you need run cron task to send failed leads from log from OS
     */
    public function isWpCronEnabled()
    {
        return ! (bool) $this->getOption('disableWpCron');
    }



    protected function _setSelectorsVars()
    {
        $result    = array('labelsAndLinks' => array(), 'onlyLinks' => array());
        $selectors = $this->getOption( 'listSelectors' );
        $onlyLinksSelectors = $this->getOption( 'listOnlyLinksSelectors' );

        $selectors = explode( PHP_EOL, $selectors );
        if( is_array( $selectors ) ){
            foreach( $selectors as $selector ){
                $selector = trim( $selector );
                if ($selector) {
                    $result['labelsAndLinks'][] = trim( $selector );
                }
            }
        }

        $onlyLinksSelectors = explode( PHP_EOL, $onlyLinksSelectors );
        if( is_array( $onlyLinksSelectors ) ){
            foreach( $onlyLinksSelectors as $selector ){
                $selector = trim( $selector );
                if ($selector) {
                    $result['onlyLinks'][] = trim( $selector );
                }
            }
        }

        return $result;
    }



    /*
     *  Try to get param from cookie at first and if it's not exist
     *  then try to get it from data gotten from client's browser localStorage
     */
    protected function _getCookie( $param, $type = 'string', $default = null )
    {
        $result = $default;

        if( isset( $_COOKIE[ $param ] ) ){
            $result = $_COOKIE[ $param ];
        } else if( isset( $this->_localStorageData[ $param ] ) ){
            // we need to decode params from localStorage because unlike cookies,
            // values transmitted from the localStore are not automatically decoded
            $result = urldecode( $this->_localStorageData[ $param ] );
        }

        if( $result !== $default ){
            if( $type === 'int' ){
                $result = (int) $result;
            } else {
                $result = (string) $result;
            }
        }

        return $result;
    }



    public function makePostRequest( $url, $data )
    {
        // if url is started from '//' then remove them to provide properly work for curl
        $url = preg_replace( '@^//@', '', $url );

        $curl = curl_init( $url );
        curl_setopt( $curl, CURLOPT_POST, true );
        curl_setopt( $curl, CURLOPT_POSTFIELDS, http_build_query( $data ) );
        curl_setopt( $curl, CURLOPT_RETURNTRANSFER, 1 );

        $response['message'] = trim( curl_exec( $curl ) );
        $response['code']    = (int) curl_getinfo( $curl, CURLINFO_HTTP_CODE );
        $response['error']   = curl_error( $curl );

        curl_close( $curl );

        return $response;
    }


    /**
     * Returns 1 if blog contains usual pages and returns 2 if blog contains landing pages
     *
     * @param $blogId
     *
     * @return int
     */
    public function getPagesType( $blogId )
    {
        if( $this->_utils->isCustomBlog() ){
            $type = 0;
        } else {
            $type     = 1;
            $blogType = get_blog_option( $blogId, 'uco_blog_type' );

            if( $blogType === 'landing-pages-catalog' ){
                $type = 2;
            }
        }

        return $type;
    }



    protected function getLabelsForMappingField($fieldType, $useDefaultValue = true )
    {
        if ($fieldType === 'fullname') {
            $option = 'labelsForNameField';
            $property = '_defaultLabelsForNameMapping';
        } else if ($fieldType === 'email') {
            $option = 'labelsForEmailField';
            $property = '_defaultLabelsForEmailMapping';
        } else if ($fieldType === 'tel') {
            $option = 'labelsForPhoneField';
            $property = '_defaultLabelsForPhoneMapping';
        }

        $labels = trim( $this->getOption( $option, $useDefaultValue ) );

        if (!$labels && $useDefaultValue) {
            $labels = $this->{$property};
        }

        return $labels;
    }



    public function getFormsFieldsToExcludeLeadSending( $useDefaultValue = true )
    {
        $fields = trim( $this->getOption( 'formsFieldsToExcludeLeadSending' ) );

        if( ! $fields && $useDefaultValue ){
            $fields = $this->_defaultFormsFieldsToExcludeLeadSending;
        }

        return $fields;
    }


    /**
     * @param $blogId
     *
     * @return mixed
     */
    protected function getProjectId( $blogId )
    {
        global $wp_query;
        $id = $blogId;

        if( $this->getPagesType( $blogId ) === 2 ){
            $id = $wp_query->post->ID;
        }

        return $id;
    }



    protected function _stripslashesRec( $input )
    {
        return is_array( $input ) ? array_map( array( $this, '_stripslashesRec' ), $input ) : stripslashes( $input );
    }



    protected function _getClientIpData()
    {
        $ip = null;

        if (!empty( $_SERVER['HTTP_X_FORWARDED_FOR'] )) {
            $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];

        } else if (!empty( $_SERVER['REMOTE_ADDR'] )) {
            $ip = $_SERVER['REMOTE_ADDR'];
        }

        return $ip;
    }
}