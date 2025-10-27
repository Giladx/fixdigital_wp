<?php

namespace FixdigitalIntegration;

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly.




class FormSender extends FixController
{
    private $leads;



    public function __construct()
    {
        parent::__construct();
        $this->_leadsLog = new LeadsLog();
        $this->leads     = new LeadsSender();
        $this->_api      = new FixdigitalCrmIntegrationApi();
    }

    public function init()
    {
        add_action('wp', array($this, 'setFormPageDataCookie'));
        add_action( 'phpmailer_init', array($this, 'contactFormSent'), 10000);

        add_action( 'woocommerce_checkout_update_order_meta', array($this, 'sendWooOrderLead'), 1000, 1);
        add_action( 'woocommerce_order_status_changed', array($this, 'sendWooOrderLead'), 1000, 3);

        // case if plugin: 'post-smtp' is activated. In this case the standard hook: 'phpmailer_init' will not be fired
        add_filter( 'postman_test_email', array($this, 'contactFormSent'), 1 );
        add_filter( 'postman_get_plugin_metadata', array($this, 'contactFormSent'), 1 );

        // Remove specific UCO fields from the posted fields of CF7 (NOT from global $_POST).
        add_filter( 'wpcf7_posted_data', array($this, 'removeSpecificUcoFields'), 10, 1 );

        // TODO: add comment
        add_filter( 'gform_secure_file_download_url', array($this, 'gravityFormEntryCreated') , 1000, 2 );

        // Init API to get data from a form which sends email by outer mail service.
        // Prepare the gotten data, create lead and send it to CRM (without email sending)
        add_action('wp_ajax_sendLeadToCrmFromDataGottenByAjax', array($this, 'sendLeadToCrmFromDataGottenByAjax') );
        add_action('wp_ajax_nopriv_sendLeadToCrmFromDataGottenByAjax', array($this, 'sendLeadToCrmFromDataGottenByAjax') );
    }



    /*
     *  Remove specific UCO fields from the posted fields of CF7 (NOT from global $_POST).
     *  It's need in that to exclude possible conflicts with other crm-integration plugins (eg: 'Leos CF7 to Monday.com')
     */
    public function removeSpecificUcoFields( $posted_data )
    {
        unset($posted_data['local_storage_data_for_fixdigital_integration']);
        unset($posted_data['form_page_data_for_uco_crm_integration']);
        unset($posted_data['form_type_for_uco_crm_integration']);
        unset($posted_data['form_fields_types_for_uco_crm_integration']);
        unset($posted_data['leads_should_be_ignored_by_fixdigital_integration_settings']);

        return $posted_data;
    }



    public function setFormPageDataCookie()
    {
        $formPageData = $this->getFormPageData();

        // pass above data as cookie too. We can use it if JS is disabled on client browser
        foreach ($formPageData as $name => $val) {
            $name = 'fixdigital-leadData-'.$name;
            $expire = time() + 24*60*60;
            if (is_array($val)) {
                $val = json_encode($val);
            }
            setcookie($name, $val, $expire, '/', '', (int) is_ssl());
        }
    }


    public function sendWooOrderLead( $id, $prevStatus=null, $nextStatus=null )
    {
        $lead_data = $this->leads->getWooOrderLeadData($id);

        $this->sendFormCrm($lead_data);
    }


    /*
     *  Send info of sending form to CRM
     */
    public function getDataFormCrm($formData)
    {
        $referrer = null;
        $blogId = 0;

        if (is_multisite()) {
            $blogId = get_current_blog_id();
            switch_to_blog($blogId);
        }

        $formPageData = array();

        if (isset($formData['form_page_data_for_uco_crm_integration'])) {
            $formPageData = $this->formFieldJsonStringToArray($formData['form_page_data_for_uco_crm_integration']);

            if (isset($formPageData['formPageUrl'])) {
                $pageUrl = $formPageData['formPageUrl'];
            }

            if (isset($formPageData['pageId'])) {
                $pageId = $formPageData['pageId'];
            }

            if (isset($formPageData['referrer'])) {
                $referrer= $formPageData['referrer'];
            }

            $getParams = isset($formPageData['getParams']) ? $formPageData['getParams'] : array();

            unset( $formData['form_page_data_for_uco_crm_integration'] );

        } else {
            $pageUrl  = !empty($_COOKIE['fixdigital-leadData-formPageUrl']) ? $_COOKIE['fixdigital-leadData-formPageUrl'] : '';
            $pageId   = !empty($_COOKIE['fixdigital-leadData-pageId']) ? (int) $_COOKIE['fixdigital-leadData-pageId'] : null;
            $referrer = !empty($_COOKIE['fixdigital-leadData-referrer']) ? (int) $_COOKIE['fixdigital-leadData-referrer'] : null;

            if (!empty($_COOKIE['fixdigital-leadData-getParams'])) {
                $getParams = stripslashes($_COOKIE['fixdigital-leadData-getParams']);
                $getParams = json_decode($getParams, true);
            } else {
                $getParams = array();
            }
        }

        if (empty($pageUrl)) {
            $urlSchema = stripos($_SERVER['SERVER_PROTOCOL'], 'https') === true ? 'https://' : 'http://';
            $pageUrl = $urlSchema . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
        }

        if (isset($formData['form_fields_types_for_uco_crm_integration'])) {
            self::$_fieldsNamesTypesMap = $this->_prepareFieldsNamesTypesMap( $formData['form_fields_types_for_uco_crm_integration'] );
            unset($formData['form_fields_types_for_uco_crm_integration']);

        } else {
            // create fields type map if JS was disabled on client browser
            self::$_fieldsNamesTypesMap = $this->_prepareFieldsNamesTypesMapIfJsDisabled($formData);
        }

        if (isset($formData['local_storage_data_for_fixdigital_integration'])) {
            $this->_localStorageData = $this->formFieldJsonStringToArray( $formData['local_storage_data_for_fixdigital_integration'] );
            unset($formData['local_storage_data_for_fixdigital_integration']);
        }

        $formData['form_fields'] = $this->_getFormFieldsDataAsJsonString($formData);

        if (!$pageId) {
            $pageUrlWithoutGetParams = strtok($pageUrl, '?');
            $pageId = url_to_postid( $pageUrlWithoutGetParams );
        }

        // pass params from PHP to the included stript
        $formInfoData = array(
            'multisiteCrmId'  => (int) $this->getOption('multisiteCrmId'),
            'ClientID'        => $this->getOption('clientId'),
            'TenantID'        => $this->getOption('tenantId'),
            'guid'            => $this->_getCookie('ucoClientUniqId'),
            'blogId'          => $blogId,
            'pageId'          => $pageId,
            'urlFromBrowser'  => $this->_getCookie('fixdigital-url_from_browser'),
            'projectTypeID'   => $this->getPagesType($blogId),
            'pageUrl'         => $pageUrl,
            'referrer'        => $referrer,
            'origin_referrer' => $this->_getCookie('fixdigital-origin_referrer'),
            'channelID'       => $this->_getCookie('fixdigital-origin_channelid'),
            'viewID'          => $this->_getCookie('fixdigital-origin_viewid'),
            'visitorID'       => $this->_getCookie('fixdigital-origin_visitorid'),
            'propertyId'      => $this->getPagesType($blogId) === 2 ? $pageId : $blogId,
            'propertyTypeId'  => $this->getPagesType($blogId),
            'system'          => $this->_utils->isCustomBlog() ? 0 : 1,
            'event'           => 'formSent',
            'formType'        => $this->_getFormType( $formData ),
            'userIp'          => $this->_getClientIpData()
        );

        if ($formInfoData['projectTypeID'] === 2) {
            $formInfoData['projectID'] = $pageId;
        } else {
            $formInfoData['projectID'] = $blogId;
        }

        return array_merge($getParams, $formInfoData, $formData);
    }



    public function sendFormCrm( $data )
    {
        if (!is_array($data)) return;

        $url = $this->getRequestUrlToCrm('form');

        // lead need to be ignored if page id is zero or form has specific fields (can be assigned by options)
        if ( empty($data['pageId']) && !in_array( $data['formType'] , array('cf7', 'pojo', 'elementor', 'vfb', 'wpforms', 'wc_order', 'divi', 'gravity')) ) {
            $this->_leadsLog->log(null, $data, $url, null, 'not_sent_because_page_id_is_zero');
            return;
        } else if ( $this->_leadsLog->_isLeadShouldBeIgnored() && $data['formType'] !== 'wc_order' ) {
            $this->_leadsLog->log(null, $data, $url, null, 'not_sent_because_form_has_specific_fields');
            return;
        } else if ($data['formType'] === 'wc_order' && $data['saleStage'] === null ) {  // order's status in not allowed in settings
            $this->_leadsLog->log(null, $data, $url, null, 'not_sent_because_wc_order_lead_is_ignored_by_settings');
            return;
        } else if ( !empty($data['leads_should_be_ignored_by_fixdigital_integration_settings']) ) {
            $this->_leadsLog->log(null, $data, $url, null, 'not_sent_because_form_is_ignored_by_settings');
            return;
        }

        // make three attempts to send form data to CRM
        $logRowId = null;
        for ($i=0; $i<3; $i++) {
            sleep($i);

            $res = $this->makePostRequest($url, $data);
            $logRowId = $this->_leadsLog->log($res, $data, $url, $logRowId);

            if (isset($res['code']) && $res['code'] == 200) break;
        }
    }



    private function _getFormType( $data = array() )
    {
        if ( empty( $data['formType'] ) && empty( $_POST['form_type_for_uco_crm_integration'] )) return null;

        if ( !empty( $_POST['form_type_for_uco_crm_integration'] )) {
            return $_POST['form_type_for_uco_crm_integration'];
        } else if( !empty( $data['formType'] ) ) {
            return $data['formType'];
        }  else {
            return null;
        }
    }



    public function contactFormSent($mailer)
    {

        if ($this->_leadWasSent) return;

        // only POST-forms will be processed
        if (empty($_POST)) return;

        self::$_mailer = $mailer;

        $formData = $_POST;

        $data = $this->getDataFormCrm($formData);

        $this->sendFormCrm($data);

        $this->_leadWasSent = true;
    }


    /*
     *  Convert json-string which was gotten from submitted form text field to array
     */
    public function formFieldJsonStringToArray($jsonStr)
    {
        // It's necessary to remove slashes before quotes to provide  valid json-string decoding
        $jsonStr = str_replace('\"', '"', $jsonStr);
        $jsonStr = str_replace("\\'",  "'", $jsonStr);

        $formPageData = json_decode($jsonStr, true);

        return $formPageData;
    }


    /*
     * Result is array like: [ ['name' => 'some_field_name', 'type' => 'field_type, 'val' => 'some_val'], ... ]
     */
    private function _getElementorFormFieldsData($formData)
    {
        $formFields = array();

        if ( !(isset($formData['form_fields']) && is_array($formData['form_fields'])) ) return $formFields;

        foreach ($formData['form_fields'] as $idx => $val) {
            $fName = "form_fields[$idx]";
            $fType = isset(self::$_fieldsNamesTypesMap[$fName]['type']) ? self::$_fieldsNamesTypesMap[$fName]['type'] : null;

            // value for checkbox should always be array
            if ($fType === 'checkbox') {
                if ($val && !is_array($val)) {
                        $val = array($val);
                }
            }

            $formFields[] = array(
                'name' => $fName,
                'val' => $val,
                'type' => $fType,
                'placeholder' => isset(self::$_fieldsNamesTypesMap[$fName]['placeholder']) ? self::$_fieldsNamesTypesMap[$fName]['placeholder'] : null,
                'label' => isset(self::$_fieldsNamesTypesMap[$fName]['label']) ? self::$_fieldsNamesTypesMap[$fName]['label'] : null
            );
        }

        if (self::$_mailer) {
            $linkFinder = new UploadedFileLinkFinder(self::$_mailer);

            // try to get uploaded file links
            foreach (self::$_fieldsNamesTypesMap as $fName => $fData) {
                $fieldType = $fData['type'];

                // process the field with type: file. Try to get link for uploader file from mail body
                if ($fieldType !== 'file') continue;

                $formData[$fName] = $linkFinder->getLinksToUploadedFilesByElementor($fName);

                if (empty($formData[$fName])) continue;

                $formFields[] = array(
                    'name' => $fName,
                    'val' => $formData[$fName],
                    'type' => $fieldType,
                    'placeholder' => $fData['placeholder'],
                    'label' => $fData['label']
                );
            }
        }

        return $formFields;
    }


    /*
     *  Get data about fields from 'wpforms' form
     *  Result is array like: [ ['name' => 'some_field_name', 'type' => 'field_type, 'val' => 'some_val'], ... ]
     */
    private function _getWpFormsFieldsData($formData)
    {
        $formFields = array();

        if ( empty($formData['wpforms']['fields']) || !is_array($formData['wpforms']['fields']) ) return $formFields;

        foreach ($formData['wpforms']['fields'] as $idx => $val) {
            $fName = "wpforms[fields][$idx]";
            $fType = isset(self::$_fieldsNamesTypesMap[$fName]['type']) ? self::$_fieldsNamesTypesMap[$fName]['type'] : null;

            // value for checkbox should always be array
            if ($fType === 'checkbox') {
                if ($val && !is_array($val)) {
                    $val = array($val);
                }
            }

            if (is_array($val)) {
                foreach ($val as $key => $value) {
                    $fName = "wpforms[fields][$idx][$key]";
                    $fType = isset(self::$_fieldsNamesTypesMap[$fName]['type']) ? self::$_fieldsNamesTypesMap[$fName]['type'] : null;

                    $formFields[] = array(
                        'name' => $fName,
                        'val' => $value,
                        'type' => $fType,
                        'placeholder' => isset(self::$_fieldsNamesTypesMap[$fName]['placeholder']) ? self::$_fieldsNamesTypesMap[$fName]['placeholder'] : null,
                        'label' => isset(self::$_fieldsNamesTypesMap[$fName]['label']) ? self::$_fieldsNamesTypesMap[$fName]['label'] : null
                    );
                }

            } else {
                $formFields[] = array(
                    'name' => $fName,
                    'val' => $val,
                    'type' => $fType,
                    'placeholder' => isset(self::$_fieldsNamesTypesMap[$fName]['placeholder']) ? self::$_fieldsNamesTypesMap[$fName]['placeholder'] : null,
                    'label' => isset(self::$_fieldsNamesTypesMap[$fName]['label']) ? self::$_fieldsNamesTypesMap[$fName]['label'] : null
                );
            }
        }

        return $formFields;
    }


    /*
     *  Get data about fields from POJO
     *
     *  Result is array like: [ ['name' => 'some_field_name', 'type' => 'field_type, 'val' => 'some_val'], ... ]
     */
    private function _getPojoFormFieldsData($formData)
    {
        $formFields = array();

        $fRegex = '/^form_field_[\d]+(\[\]){0,1}$/';

        if (self::$_mailer) {
            $linkFinder = new UploadedFileLinkFinder(self::$_mailer);
        }

        foreach (self::$_fieldsNamesTypesMap as $fName => $fData) {
            if ( !preg_match($fRegex, $fName) ) continue;

            $fName = str_replace('[]', '', $fName); // for multiselect

            $fieldType = $fData['type'];

            // process the field with type: file. Try to get link for uploader file from mail body
            if ($fieldType === 'file' && isset($linkFinder)) {
                $formData[$fName] = $linkFinder->getLinkToUploadedFile($fName);
            }

            if ( !isset($formData[$fName]) ) continue;

            $formFields[] = array(
                'name' => $fName,
                'val' => $formData[$fName],
                'type' => $fieldType,
                'placeholder' => $fData['placeholder'],
                'label' => $fData['label']
            );
        }

        return $formFields;
    }


    /*
     *  Get data about fields from DIVI
     *
     *  Result is array like: [ ['name' => 'some_field_name', 'type' => 'field_type, 'val' => 'some_val'], ... ]
     */
    private function _getDiviFormFieldsData($formData)
    {
        $formFields = array();

        $fieldRegex = '/^et_pb_contact_[\S]+$/';  // DIVI form field

        foreach (self::$_fieldsNamesTypesMap as $fName => $fData) {
            if (preg_match($fieldRegex, $fName)) {
                $formFields[] = array(
                    'name' => $fName,
                    'val' => $formData[$fName],
                    'type' => $this->_getDiviFieldType($fData),
                    'placeholder' => $fData['placeholder'],
                    'label' => $fData['label']
                );
            }
        }

        return $formFields;
    }



    private function _getDiviFieldType($fieldData)
    {
        $type = $fieldData['type'];
        if ($type !== 'text') return $type;

        $label = $fieldData['label'];
        $placeholder = $fieldData['placeholder'];

        $phoneNames = array('tel', 'phone', 'טלפון');
        foreach ($phoneNames as $pName) {
            if (mb_stristr($label, $pName) !== false || mb_stristr($placeholder, $pName) !== false) {
                $type = 'tel';
                break;
            }
        }

        $emailNames = array( 'email', 'אימייל' );
        foreach ($emailNames as $eName) {
            if (mb_stristr($label, $eName) !== false || mb_stristr($placeholder, $eName) !== false) {
                $type = 'email';
                break;
            }
        }

        return $type;
    }


    /*
     *  Get data about fields from Contact Form 7
     *
     *  Result is array like: [ ['name' => 'some_field_name', 'type' => 'field_type, 'val' => 'some_val'], ... ]
     */
    private function _getContactForm7FieldsData($formData)
    {
        $formFields = array();

        if (self::$_mailer) {
            $linkFinder = new UploadedFileLinkFinder(self::$_mailer);
        }

        // Contact Form 7
        if (!count($formFields)) {
            foreach (self::$_fieldsNamesTypesMap as $fName => $fData) {
                if (preg_match('/^_/', $fName)) continue;
                if ($fName === 'g-recaptcha-response') continue;

                $fName = str_replace('[]', '', $fName); // for multiselect

                $fieldType = $fData['type'];

                // process the field with type: file. Try to get link for uploader file from mail body
                if ($fieldType === 'file' && isset($linkFinder)) {
                    $formData[$fName] = $linkFinder->getLinkToUploadedFile($fName);
                }

                if ( !isset($formData[$fName]) ) continue;

                $formFields[] = array(
                    'name' => $fName,
                    'val' => $formData[$fName],
                    'type' => $fieldType,
                    'placeholder' => $fData['placeholder'],
                    'label' => $fData['label']
                );
            }
        }

        return $formFields;
    }




    private function _getFormFieldsDataAsJsonString($formData)
    {
        $formFields = array();

        $formType = empty($formData['form_type_for_uco_crm_integration']) ? null : $formData['form_type_for_uco_crm_integration'];

        if (self::$_fieldsNamesTypesMap) {
            if ($formType === 'wpforms') {
                $formFields = $this->_getWpFormsFieldsData($formData);
            }

            if ($formType === 'elementor') {
                $formFields = $this->_getElementorFormFieldsData($formData);
            }

            if (!count($formFields)) {
                // assume that form is DIVI
                $formFields = $this->_getDiviFormFieldsData($formData);
            }

            if (!count($formFields)) {
                // assume that form is POJO
                $formFields = $this->_getPojoFormFieldsData($formData);
            }

            if (!count($formFields)) {
                // assume that form is Gravity
                $gfHandler = new GravityFormHandler();
                $formFields = $gfHandler->getFieldsData($formData);
            }

            if (!count($formFields)) {
                // assume that form is Contact Form 7
                $formFields = $this->_getContactForm7FieldsData($formData);
            }

            // try to define 'Name' field is plugin is installed on custom blog
            foreach ($formFields as $idx => $field) {
                if (!in_array($field['type'], ['text', 'textarea'],  true)) continue;

                $fieldName = $field['name'];
                $fieldLabel = self::$_fieldsNamesTypesMap[$fieldName]['label'];
                $fieldPlaceholder = self::$_fieldsNamesTypesMap[$fieldName]['placeholder'];
                $fieldLegend = isset( self::$_fieldsNamesTypesMap[$fieldName]['legend'] ) ? self::$_fieldsNamesTypesMap[$fieldName]['legend']  : '';

                if ($this->isLabelFor($fieldLabel, 'fullname') || $this->isLabelFor($fieldPlaceholder, 'fullname')
                        || $this->isLabelFor($fieldLegend, 'fullname')) {

                    $enableNameMappingForTextareaFields = (bool) $this->getOption('enableNameMappingForTextareaFields');
                    if ($field['type'] === 'text' || ($field['type'] === 'textarea' && $enableNameMappingForTextareaFields)) {
                        $formFields[$idx]['type'] = 'fullname';
                    }

                } else if ($this->isLabelFor($fieldLabel, 'email') || $this->isLabelFor($fieldPlaceholder, 'email')) {
                    if ($field['type'] !== 'text') continue;
                    $formFields[$idx]['type'] = 'email';

                } else if ($this->isLabelFor($fieldLabel, 'tel') || $this->isLabelFor($fieldPlaceholder, 'tel')) {
                        if ($field['type'] !== 'text') continue;
                    $formFields[$idx]['type'] = 'tel';
                }
            }
        }

        $formFields = $this->_stripslashesRec($formFields);

        return json_encode($formFields);
    }


    private function _prepareFieldsNamesTypesMap($data)
    {
        // We should make this replacing because one unique bug for one client. (https://gitlab.uco.co.il/fixdigital/ln.fixdigital.co.il/-/issues/14)
        // At first we should replace 'select' to 'type__DropdownList' by JS on the browser's side, then replace 'type__DropdownList' to 'select' here.
        $data = str_replace('type__DropdownList', 'select', $data);

        $result = $this->formFieldJsonStringToArray($data);

        if (is_array($result)) {
            foreach ($result as $fName => $fData) {
                if (isset($fData['placeholder']) && $fData['placeholder']) {
                    $fData['placeholder'] = urldecode( $fData['placeholder'] );
                }

                if (isset($fData['label']) && $fData['label']) {
                    $fData['label'] = urldecode( $fData['label'] );
                }

                $result[$fName] = $fData;
            }
        }

        return $result;
    }



    private function _prepareFieldsNamesTypesMapIfJsDisabled($data)
    {
        $result = array();

        foreach ($data as $name => $val) {
            if (strpos($name, '_wpcf7') === 0) continue;

            $result[$name] = array(
                'type' => 'unknown',
                'placeholder' => '',
                'label' => ''
            );
        }

        return $result;
    }


    /*
     *  This handler is needed to get data from a form which sent email by outer mail service.
     *  So it should not send email. It should process the gotten data to create the lead and send it to CRM
     */
    public function sendLeadToCrmFromDataGottenByAjax()
    {
        $result = array('status' => 'Ok');
        if (isset($_POST['form_fields_types_for_uco_crm_integration']) && isset($_POST['form_page_data_for_uco_crm_integration'])) {
            $formData = $_POST;
            $data = $this->getDataFormCrm($formData);
            $this->sendFormCrm($data);

            // It's necessary to unset these fields to avoid sending of duplicate leads to CRM
            // (for example if the mail is sending to several recipients
            // then the phpmailer_init hook can be fired several times for one mail)
            unset($_POST['form_fields_types_for_uco_crm_integration']);
            unset($_POST['form_page_data_for_uco_crm_integration']);
            $this->_leadWasSent = true;
        }
        die( json_encode( $result ) );
    }



    private function isLabelFor($label, $field='fullname')
    {
        $result = false;
        $nameLabelsTmpl = $this->_getLabelsFor($field);

        if ($field === 'fullname') {
            $useStrictComparisonForNameMapping = (bool) $this->getOption('useStrictComparisonForNameMapping');
        }

        foreach ($nameLabelsTmpl as $lTmpl) {
            if ($field === 'fullname' && $useStrictComparisonForNameMapping) {
                if ($label === $lTmpl) {  // use strict comparison
                    $result = true;
                    break;
                }

            } else if (mb_stristr($label, $lTmpl) !== false) {  // use partial case insensitive match
                $result = true;
                break;
            }
        }

        return $result;
    }



    private function _getLabelsFor($field)
    {
        $labels = array();

        $labelsStr = $this->getLabelsForMappingField($field, true);
        $labels = explode("\n", $labelsStr);

        $labels = array_map('trim', $labels);
        $labels = array_filter($labels);

        return $labels;
    }



    public function gravityFormEntryCreated($downloadUrl, $uploadFileField)
    {
        UploadedFileLinkFinder::$gravityUploadsData[] = array(
            'fieldId' => $uploadFileField->id,
            'fileUrl' => $downloadUrl
        );

        return $downloadUrl;
    }


}


