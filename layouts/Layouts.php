<?php

namespace FixdigitalIntegration;


if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly.




class Layouts extends FixController
{
    private $cap       = 'manage_options';
    private $capSub    = 'manage_options';
    private $lay_main  = 'main';
    private $lay_name  = '';
    private $lay_sub_names = array();
    private $dir;



    public function __construct()
    {
        parent::__construct();
        $this->dir = plugin_dir_path(__DIR__ );
    }



    public function init()
    {
        if (is_network_admin() && !$this->_utils->isCustomBlog()) {
            add_action( 'network_admin_menu', array( $this, 'add') );
        }
        add_action( 'admin_menu', array( $this, 'add') );
    }


    /**
     *
     */
    public function add()
    {
        $this->_setLayName();
        add_menu_page(
            FIXDIGITAL_INTEGRATION_PLUGIN_NAME,
            '<span>' . FIXDIGITAL_INTEGRATION_PLUGIN_NAME . '</span>',
            $this->cap,
            FIXDIGITAL_INTEGRATION_PLUGIN_ID,
            array($this, 'setLayout')
        );
        $this->addSub();
    }



    /**
     *
     */
    public function addSub()
    {
        if( !empty( $this->lay_sub_names )){
            foreach( $this->lay_sub_names as $lay_name ){
                $this->_setLayName( $lay_name );
                add_submenu_page(FIXDIGITAL_INTEGRATION_PLUGIN_ID, $this->lay_name, $lay_name, $this->capSub , $this->lay_name, array( $this, 'setLayout' ));
            }
        }
    }



    public function setLayout()
    {
        $page = $_GET['page'];
        $path = $this->dir.'layouts/lay-'.$page.'.php';
        if( file_exists( $path )) {
            require $path;
        } else {
            require $this->dir.'layouts/lay-main.php';
        }
    }


    /**
     * @return string
     */
    public function getLayName()
    {
        return $this->lay_name;
    }


    /**
     * @param array $lay_sub_names
     */
    public function setLaySubNames( array $lay_sub_names )
    {
        $this->lay_sub_names = $lay_sub_names;
        $this->lay_sub_names[] = 'main';
    }


    /**
     * @param string $lay_sub_names
     */
    public function setLaySubName( string $lay_sub_names )
    {
        $this->lay_sub_names[] = $lay_sub_names;
    }


    /**
     * @param mixed $lay_name
     */
    private function _setLayName( $lay_name = '' )
    {
        $this->lay_name = !empty( $lay_name ) ?  $lay_name : $this->lay_main;
        $this->lay_name = $this->_namePrepare( $this->lay_name );
    }

    /**
     * @param $name
     *
     * @return mixed|null|string|string[]
     */
    private function _namePrepare( $name )
    {
        $name = mb_strtolower( rtrim( $name ));
        $name = str_replace(' ', '_', $name );
        return $name;
    }


    public function render()
    {
        if (isset($_POST[WEB_GROUP_CRM_OPTIONS])) {
            array_walk_recursive($_POST[WEB_GROUP_CRM_OPTIONS], array( $this, 'filter' ) );

            $isFormDataValid = true;

            if (isset( $_POST[WEB_GROUP_CRM_OPTIONS]['wooOrderStatusesToSend'] )
                    && is_array($_POST[WEB_GROUP_CRM_OPTIONS]['wooOrderStatusesToSend'])) {
                $_POST[WEB_GROUP_CRM_OPTIONS]['wooOrderStatusesToSend'] = array_keys($_POST[WEB_GROUP_CRM_OPTIONS]['wooOrderStatusesToSend']);
            } else {
                // if no checkboxes were checked then save empty array to define whether this group of checkboxes has already been saved at least once.
                $_POST[WEB_GROUP_CRM_OPTIONS]['wooOrderStatusesToSend'] = array();
            }

            if (!empty($_POST[WEB_GROUP_CRM_OPTIONS]['ajax_access_token'])) {
                $token = $_POST[WEB_GROUP_CRM_OPTIONS]['ajax_access_token'];

                try {
                    if (strlen($token) < 6) throw new \Exception('Error: Ajax Access Token length is too short');

                    if (!preg_match('/[0-9]/', $token)) throw new \Exception('Error: Ajax Access Token should contain at least one digital');

                    if (!preg_match('/[a-z]/', $token)) throw new \Exception('Error: Ajax Access Token should contain at least one latin letter in low case');

                    if (!preg_match('/[A-Z]/', $token)) throw new \Exception('Error: Ajax Access Token should contain at least one latin letter in upper case');

                }  catch (\Exception $ex) {
                    $isFormDataValid = false;
                    echo '<div class="notice notice-error"><p>' . $ex->getMessage() . '</p></div>';
                }
            }

            if ($isFormDataValid) {
                if (is_network_admin()) {
                    update_site_option(WEB_GROUP_CRM_OPTIONS, $_POST[WEB_GROUP_CRM_OPTIONS]);
                } else {
                    update_option(WEB_GROUP_CRM_OPTIONS, $_POST[WEB_GROUP_CRM_OPTIONS]);
                }
                    echo '<div id="message" class="updated">Settings saved</div>';
            }
        }

        $html = join('', array(
            '<h1>Fixdigital Integration Settings</h1>',

            '<form method="POST">',
                '<table style="margin-bottom: 40px">',
                    $this->renderFields(),
                '</table>',

                '<input type="submit" value="Save"  style="font-size: 20px">',
                '<br />',
                '<br />',
                '<hr />',

                '<div class="clearfix"style="text-align: end; padding: 0 15px">',
                    "<span style='color: gray'>(Plugin version: ". self::$_version . ")</span>",
                '</div>',
            '</form>'
        ));

        $html .= "
            <style>
                .descr li { margin-bottom: 0px;}
            </style>";

        echo $html;
    }




    function filter(&$value, $opt){
        $value = stripslashes( trim($value) );

        if ($opt === 'ajax_access_token') {
            $value = preg_replace('/[^a-zA-Z0-9]/', '', $value);
        }
    }




    public function renderFields()
    {
        $html = '';
        $fieldsData = array();

        if (is_network_admin()) {
            $fieldsData[] = array(
                'label' => 'Multisite ID for CRM',
                'name'  => WEB_GROUP_CRM_OPTIONS.'[multisiteCrmId]',
                'value' => $this->getOption('multisiteCrmId')
            );

            $formSentRequestUrl = $this->getRequestUrlToCrm('form', false, false);
            $formSentRequestUrlFieldName = WEB_GROUP_CRM_OPTIONS."[formSentRequestUrl]";

            $pageOpenedRequestUrl = $this->getRequestUrlToCrm('page', false, false);
            $pageOpenedRequestUrlFieldName = WEB_GROUP_CRM_OPTIONS."[pageOpenedRequestUrl]";

            $integrationsScriptsUrl = $this->getRequestUrlToCrm('int_scripts', false, false);
            $integrationsScriptsUrlFieldName = WEB_GROUP_CRM_OPTIONS."[integrationsScriptsUrl]";

            $phoneFromCrmUrl = $this->getRequestUrlToCrm('phone', false, false);
            $phoneFromCrmUrlFieldName = WEB_GROUP_CRM_OPTIONS."[phoneFromCrmUrl]";

            $disableWpCron = $this->getOption('disableWpCron');
            $disableWpCronFieldName = WEB_GROUP_CRM_OPTIONS."[disableWpCron]";

            $fieldsData[] = array(
                'label' => 'Request URI to send form data to CRM',
                'name' => $formSentRequestUrlFieldName,
                'value' => $formSentRequestUrl,
                'placeholder' => $this->_defaultCrmUrlForFormsLeads
            );

            $fieldsData[] = array(
                'label' => 'Request URI to send opened page data to CRM',
                'name' => $pageOpenedRequestUrlFieldName,
                'value' => $pageOpenedRequestUrl,
                'placeholder' => $this->_defaultCrmUrlForPagesViews
            );

            $fieldsData[] = array(
                'label' => 'Request URI to get integration scripts',
                'name' => $integrationsScriptsUrlFieldName,
                'value' => $integrationsScriptsUrl,
                'placeholder' => $this->_defaultUrlForIntegrationScripts
            );

            $fieldsData[] = array(
                'label' => 'Request URI to get phone number by channelID from CRM',
                'name' => $phoneFromCrmUrlFieldName,
                'value' => $phoneFromCrmUrl,
                'placeholder' => $this->_defaultCrmUrlForPhoneNumbers
            );

            $fieldsData[] = array(
                'label' => 'Disable WP cron tasks',
                'name'  => $disableWpCronFieldName,
                'type'  => 'checkbox',
                'value' => $disableWpCron,
                'hint'  => ''
            );

        } else {
            $clientId = $this->getOption('clientId');
            $clientIdFieldName = WEB_GROUP_CRM_OPTIONS."[clientId]";

            $tenantId = $this->getOption('tenantId');
            $tenantIdFieldName = WEB_GROUP_CRM_OPTIONS."[tenantId]";

            $labelsForNameFieldName = WEB_GROUP_CRM_OPTIONS."[labelsForNameField]";
            $labelsForEmailFieldName = WEB_GROUP_CRM_OPTIONS."[labelsForEmailField]";
            $labelsForPhoneFieldName = WEB_GROUP_CRM_OPTIONS."[labelsForPhoneField]";

            // for custom sites (including custom multisite blogs) show fields: Client ID and Tenant ID
            if ($this->_utils->isCustomBlog()) {
                $fieldsData[] = array('label' => 'Client ID', 'name' => $clientIdFieldName, 'value' => $clientId);
                $fieldsData[] = array('label' => 'Tenant ID', 'name' => $tenantIdFieldName, 'value' => $tenantId);
            }

            $fieldsData[] = array(
                'label' => 'Labels for "name" field mapping',
                'name'  => $labelsForNameFieldName,
                'value' => $this->getLabelsForMappingField('fullname', false),
                'type'  => 'textarea',
                'placeholder' => $this->_defaultLabelsForNameMapping,
                'style' => 'padding: 7px 7px 0px 7px;'
            );
            $fieldsData[] = array(
                'name'  =>  WEB_GROUP_CRM_OPTIONS."[useStrictComparisonForNameMapping]",
                'type'  => 'checkbox',
                'value' => $this->getOption('useStrictComparisonForNameMapping'),
                'hint'  => 'use strict comparison for name mapping',
                'style' => 'padding: 0 0 0px 7px;'
            );

            $fieldsData[] = array(
                'name'  =>  WEB_GROUP_CRM_OPTIONS."[enableNameMappingForTextareaFields]",
                'type'  => 'checkbox',
                'value' => $this->getOption('enableNameMappingForTextareaFields'),
                'hint'  => 'also enable name mapping for TEXTAREA fields',
                'style' => 'padding: 0 0 20px 7px;'
            );

            $fieldsData[] = array(
                'label' => 'Labels for "email" field mapping',
                'name'  => $labelsForEmailFieldName,
                'value' => $this->getLabelsForMappingField('email', false),
                'type'  => 'textarea',
                'placeholder' => $this->_defaultLabelsForEmailMapping
            );

            $fieldsData[] = array(
                'label' => 'Labels for "phone" field mapping',
                'name'  => $labelsForPhoneFieldName,
                'value' => $this->getLabelsForMappingField('tel', false),
                'type'  => 'textarea',
                'placeholder' => $this->_defaultLabelsForPhoneMapping
            );

            $fieldsData[] = array(
                'label' => "CSS selectors to replace phone numbers for labels and links <br /> (one selector per line)",
                'name' => WEB_GROUP_CRM_OPTIONS.'[listSelectors]',
                'value' => trim( $this->getOption('listSelectors')),
                'placeholder' => '',
                'type' => 'textarea'
            );

            $fieldsData[] = array(
                'label' => 'CSS selectors to replace phone numbers only for links <br /> (one selector per line)',
                'name' => WEB_GROUP_CRM_OPTIONS.'[listOnlyLinksSelectors]',
                'value' => trim( $this->getOption('listOnlyLinksSelectors')),
                'placeholder' => '',
                'type' => 'textarea'
            );
        }

        $formsFieldsToExcludeLeadSending = WEB_GROUP_CRM_OPTIONS."[formsFieldsToExcludeLeadSending]";

        $fieldsData[] = array(
            'label' => 'Forms fields to exclude lead sending',
            'name'  => $formsFieldsToExcludeLeadSending,
            'value' => $this->getFormsFieldsToExcludeLeadSending(false),
            'type'  => 'textarea',
            'placeholder' => $this->_defaultFormsFieldsToExcludeLeadSending
        );

        $fieldsData[] = array(
            'label' => 'Send leads only from forms',
            'name'  => WEB_GROUP_CRM_OPTIONS."[sendLeadsOnlyFromForms]",
            'value' => trim( $this->getOption( 'sendLeadsOnlyFromForms' ) ),
            'type'  => 'textarea',
            'placeholder' => '',
            'descr' => '<ul style="margin: 0 20px; list-style-type: disc"><li>the value can be CSS selectors (one per line) either to the forms themselves or to any elements that enclose forms</li><li>if field is empty then leads will be sent from all forms</li></ul>'
        );

        // $fieldsData[] = array(
        //     'label' => 'Ignore WooCommerce orders leads',
        //     'name'  =>  WEB_GROUP_CRM_OPTIONS."[ignoreWooOrderLead]",
        //     'type'  => 'checkbox',
        //     'value' => $this->getOption('ignoreWooOrderLead'),
        //     'hint'  => ''
        // );

        $fieldsData[] = array(
            'label' => 'Send WooCommerce orders leads on statuses',
            'name'  =>  WEB_GROUP_CRM_OPTIONS."[wooOrderStatusesToSend]",
            'type'  => 'checkboxGroup',
            'value' => $this->getOption('wooOrderStatusesToSend'),
            'options' => [
                ['name' => 'pending',    'label' => 'Pending'],
                ['name' => 'processing', 'label' => 'Processing'],
                ['name' => 'on-hold',    'label' => 'On hold'],
                ['name' => 'completed',  'label' => 'Completed'],

                // ['name' => 'cancelled',  'label' => 'Cancelled'],
                // ['name' => 'refunded',   'label' => 'Refunded'],
                // ['name' => 'failed',     'label' => 'Failed']
            ],
            'hint'  => ''
        );

        $fieldsData[] = array(
            'label' => 'AJAX Access Token. <br /> (Keep this field empty and set It ONLY for development.)',
            'name' => WEB_GROUP_CRM_OPTIONS.'[ajax_access_token]',
            'value' => trim( $this->getOption('ajax_access_token')),
            'placeholder' => '',
            'descr' => '<ul style="margin: 0 20px; list-style-type: disc"><li>only latin alphanumerics are valid</li><li>min length is 6 symbols</li><li>should contain at least one digit, one letter in lower case and one letter in upper case</li></ul>'
        );

        foreach ($fieldsData as $field) {
            $style = 'padding: 7px';
            if (isset($field['style'])) {
                $style = $field['style'];
            }

            $label = isset($field['label']) ? $field['label'] : '';

            $html .= join('', array(
                '<tr>',
                    '<td>',
                        "<label style='font-weight: bold'>$label</label>",
                    '</td>',

                    "<td style='$style' >",
                        $this->getFieldMarkup($field),
                    '</td>',
                '</tr>'
            ));
        }

        return $html;
    }




    public function getFieldMarkup($field)
    {
        if (isset($field['type']) && $field['type'] === 'textarea') {
            $html = sprintf(
                '<textarea rows=5 name="%s" placeholder="%s" style="min-width: 600px">%s</textarea>',
                $field['name'],
                isset($field['placeholder']) ? $field['placeholder'] : '',
                $field['value']
            );

        } else if (isset($field['type']) && $field['type'] === 'checkbox') {
            $hint = '';
            if (!empty($field['hint'])) {
                $hint = '<span style="color: #000; font-size: 0.8em">' . $field['hint'] . '</span>';
            }

            $html = sprintf(
                '<input type="checkbox" name="%s" %s value="1"> %s',
                $field['name'],
                trim($field['value']) ? 'checked="checked"' : '',
                $hint
            );

        } else if (isset($field['type']) && $field['type'] === 'checkboxGroup') {
            $html = '';
            $isIgnore = $this->getOption('ignoreWooOrderLead');
            $defaultValues = empty($isIgnore) ? ['pending', 'on-hold', 'processing', 'completed'] : [];
            // if woocommerce orders statuses have been never selected, use default ones
            $values = isset($field['value']) && is_array($field['value']) ? $field['value'] : $defaultValues;

            foreach ($field['options'] as $option) {
                $name = $field['name'] . '[' . $option['name'] . ']';
                $value = in_array($option['name'], $values) ? 'checked="checked"' : '' ;
                $html .= sprintf(
                    '<input type="checkbox" name="%s" %s value="%s"> %s<br />',
                    $name,
                    $value,
                    'yes',
                    $option['label']
                );
            }

        } else {
            $html = sprintf(
                '<input type="text" name="%s" value="%s" placeholder="%s" style="min-width: 600px">',
                $field['name'],
                $field['value'],
                isset($field['placeholder']) ? $field['placeholder'] : ''
            );
        }

        if (!empty($field['descr'])) {
            $html .= '<div class="descr" style="color: #777; margin: 0 20px">' . $field['descr'] . '</div>';
        }

        if (!empty($field['sub_field'])) {
            $html .= '<div class="descr" style="color: #777; margin: 0 20px">' . $field['descr'] . '</div>';
        }

        return $html;
    }
}
