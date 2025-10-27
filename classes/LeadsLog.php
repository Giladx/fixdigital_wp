<?php

namespace FixdigitalIntegration;

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly.



/**
 * Log leads which are sent to Fixdigital CRM
 *
 * @author satuskam
 */
class LeadsLog extends FixController
{
    protected $_utils;
    private $_tableName;



    public function __construct()
    {
    	parent::__construct();
        global $wpdb;
        $this->_utils = new FixdigitalCrmUtils();
        $this->_tableName = $wpdb->base_prefix . 'fxdl_leads_log';

    }



    public function init()
    {
        add_action('fixdigitalLeadsLogDaily', array($this, 'removeObsoleteRecordsFromLog'));
        add_action('resentFailedLeadsToCrmCron', array($this, 'resentFailedLeadsFromLog'));

        // Init API to run cron-task by ajax request
        add_action('wp_ajax_resentFailedLeadsFromLog', array($this, 'resentFailedLeadsFromLog') );
        add_action('wp_ajax_nopriv_resentFailedLeadsFromLog', array($this, 'resentFailedLeadsFromLog') );

        // Show content of table-log from DB
        add_action('wp_ajax_getFixLeadsLogData', array($this, 'getFixLeadsLogDataAjax') );
        add_action('wp_ajax_nopriv_getFixLeadsLogData', array($this, 'getFixLeadsLogDataAjax') );

        // Init API to reset attempts for all failed leads
        add_action('wp_ajax_resetAttemptsForAllFailedLeads', array($this, 'resetAttemptsForAllFailedLeadsAjax') );
        add_action('wp_ajax_nopriv_resetAttemptsForAllFailedLeads', array($this, 'resetAttemptsForAllFailedLeadsAjax') );
    }



    public function log($response, $formInfoData, $url, $recordId=null, $status='')
    {
        global $wpdb;

        if($wpdb->get_var("SHOW TABLES LIKE '{$this->_tableName}'") !== $this->_tableName) {
            error_log("Plugin 'Fixdigital integration' warning: table: {$this->_tableName} does not exist in DB." );
            return null;
        }

        if (empty($response)) {
            $response = array(
                'code'    => null,
                'message' => null,
                'error'   => null,
            );
        }

        $responseCode = $response['code'];

        if ($recordId === null) {
	    // Get attempts count and DB's current datetime
            $row = $wpdb->get_row(
                "SELECT ( SELECT NOW() ) AS dbNow ;"
            );

            $res = $wpdb->insert(
                $this->_tableName,
                array(
                    'blog_id'                   => isset($formInfoData['blogId']) ? $formInfoData['blogId'] : null,
                    'page_id'                   => isset($formInfoData['pageId']) ? $formInfoData['pageId'] : null,
                    'channel_id'                => isset($formInfoData['channelID']) ? $formInfoData['channelID'] : null,
                    'original_response_code'    => $responseCode,
                    'original_response_message' => $response['message'],
                    'last_response_error'       => $response['error'],
                    'last_response_code'        => $responseCode,
                    'last_response_message'     => $response['message'],
                    'original_response_error'   => $response['error'],
                    'lead'                      => is_array($formInfoData) ? serialize($formInfoData) : null,
                    'status'                    => $status,
                    'url'                       => $url,
                    'created_at'                => $row->dbNow,
                    'updated_at'                => $row->dbNow,
                ),
                array( '%d', '%d', '%d', '%d', '%s', '%s', '%d', '%s', '%s','%s', '%s', '%s', '%s', '%s')
            );

            if ($res) {
                $recordId = $wpdb->insert_id;
            }

        } else {
            // Get attempts count and DB's current datetime
            $row = $wpdb->get_row(
                "SELECT
                    ( SELECT attempts FROM $this->_tableName WHERE id=$recordId ) AS attempts,
                    ( SELECT created_at FROM $this->_tableName WHERE id=$recordId ) AS created_at,
                    ( SELECT NOW() ) AS dbNow ;"
            );
            $wpdb->update(
                $this->_tableName,
                array(
                    'last_response_code'    => $responseCode,
                    'last_response_message' => $response['message'],
                    'last_response_error'   => $response['error'],
                    'status'                => $status,
                    'attempts'              => $row->attempts + 1,
                    'created_at'            => $row->created_at,
                    'updated_at'            => $row->dbNow
                ),
                array('id' => $recordId)
            );
        }

        return $recordId;
    }



    /*
     *   Used for debug
     */
    public function logTestInfo($mailer)
    {
        global $wpdb;

        $res = $wpdb->insert(
            $this->_tableName,
            array(
                'blog_id'                   => 22222222,
                'page_id'                   => 22222222,
                'channel_id'                => 22222222,
                'original_response_code'    => 200,
                'original_response_message' => 'it is test',
                'last_response_error'       =>  serialize($mailer),
                'last_response_code'        => 200,
                'last_response_message'     => 'it is test',
                'original_response_error'   => '',
                'lead'                      => is_array($_POST) ? serialize($_POST) : null,
                'status'                    => '',
                'url'                       => '',
            ),
            array( '%d', '%d', '%d', '%d', '%s', '%s', '%d', '%s', '%s','%s', '%s', '%s')
        );
    }




    public function getFailedLeads($limit=5)
    {
        global $wpdb;

        $rows = array();

        if($wpdb->get_var("SHOW TABLES LIKE '{$this->_tableName}'") !== $this->_tableName) {
            error_log("Plugin 'Fixdigital integration' warning: table: {$this->_tableName} does not exist in DB." );
            return $rows;
        }

        $rows = $wpdb->get_results("
            SELECT * FROM $this->_tableName
                WHERE last_response_code != 200 AND last_response_code IS NOT NULL AND attempts < 100
                ORDER BY RAND()
                LIMIT $limit;
        ");

        return $rows;
    }



    public function removeObsoleteRecordsFromLog()
    {
        global $wpdb;

        if($wpdb->get_var("SHOW TABLES LIKE '{$this->_tableName}'") !== $this->_tableName) {
            error_log("Plugin 'Fixdigital integration' warning: table: {$this->_tableName} does not exist in DB." );
            return;
        }

        // remove all records older then 1 month
        $wpdb->query(
            " DELETE FROM  $this->_tableName WHERE created_at < DATE_SUB(NOW(),INTERVAL 1 MONTH); "
        );
    }




    public function onActivate()
    {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        // create table
        $sql = "CREATE TABLE $this->_tableName (
            `id` bigint(20)  unsigned NOT NULL  AUTO_INCREMENT,
            `blog_id` bigint(20) UNSIGNED DEFAULT NULL,
            `page_id` bigint(20) UNSIGNED DEFAULT NULL,
            `channel_id` bigint(20) UNSIGNED DEFAULT NULL,
            `original_response_code` int(2) DEFAULT NULL,
            `original_response_message` text,
            `original_response_error` text,
            `lead` text COLLATE utf8mb4_unicode_ci,
            `status` text COLLATE utf8mb4_unicode_ci,
            `url` text COLLATE utf8mb4_unicode_ci,
            `last_response_code` int(2) DEFAULT NULL,
            `last_response_message` text,
            `last_response_error` text,
            `attempts` tinyint(1) UNSIGNED DEFAULT '1',
            `created_at` DATETIME,
            `updated_at` DATETIME,
             PRIMARY KEY  (id)
        ) $charset_collate;";

        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
        dbDelta( $sql );

        // register cron-hook
        wp_clear_scheduled_hook( 'fixdigitalLeadsLogDaily' );
        wp_schedule_event( time(), 'daily', 'fixdigitalLeadsLogDaily');

        $this->_resetAttemptsForAllFailedLeads();
    }


    /*
     *  If lead have field 'last_response_code' set other then NULL or 200 then attempts for it will be set to 1.
     */
    public function _resetAttemptsForAllFailedLeads()
    {
        try {
            global $wpdb;
            $result = ['status' => 'ok'];

            $rows = $wpdb->get_results("
                SELECT id FROM $this->_tableName;
            ");

            $result['all_leads_found'] = count($rows);

            $rows = $wpdb->get_results("
                SELECT id FROM $this->_tableName
                    WHERE last_response_code != 200 AND last_response_code IS NOT NULL;
            ");

            $result['failed_leads_found'] = count($rows);

            foreach ( $rows as $row ) {
                $res = $wpdb->update(
                    $this->_tableName,
                    array(
                        'attempts' => 91
                    ),
                    array('id' => (int) $row->id)
                );

                if ($res) {
                    $result['failed_leads_processed'] += (int) $res;
                }
            }

        } catch (\Throwable $th) {
            $result['status'] = 'error';
            $result['err_message'] = $th->getMessage();
        }


        return json_encode( $result );
    }


    public function resetAttemptsForAllFailedLeadsAjax()
    {
        die( $this->_resetAttemptsForAllFailedLeads() );
    }



    public function onDeactivate()
    {
        // remove cron-hook
        wp_clear_scheduled_hook('fixdigitalLeadsLogDaily');
    }



    public function _isLeadShouldBeIgnored()
    {
        $result = false;

        if (!$this->_postDataWasSubmittedViaForm()) return true;
        if ($this->_isLeadShouldBeIgnoredBySpecialFieldAndValue()) return true;

        $allFieldsStr = $this->getFormsFieldsToExcludeLeadSending();
        $allFields = explode("\n", $allFieldsStr);

        foreach ($allFields as $fieldsStr) {
            $fields = explode(',', $fieldsStr);
            $fields = array_map('trim', $fields);
            $fields = array_filter($fields);

            foreach ($fields as $field) {

                if (!isset($_POST[$field])) {
                    // check case when field's name is nested, like: form_fields[field_1]
                    if (strpos($field, '[') !== false) {
                        $matches = array();
                        $pattern = '/(.{1,})\[(.{1,})\]/';
                        // try to parse field's name like: form_fields[field_1] to strings: 'form_fields' and 'field_1'.
                        preg_match($pattern, $field, $matches);

                        if (isset($matches[1]) && isset($matches[2])) {
                            if (isset( $_POST[ $matches[1] ] [ $matches[2] ] )) {
                                continue;
                            }
                        }
                    }

                    continue 2;
                }

            }

            // if all fields is present then lead should be ignored
            $result = true;
            break;
        }

        return $result;
    }


    /*
     *  If form has field: 'fixdigital' and this field has any empty value then the form's lead should NOT be sent.
     */
    private function _isLeadShouldBeIgnoredBySpecialFieldAndValue()
    {
        $result = false;

        if ( isset($_POST['form_fields']['fixdigital']) && empty($_POST['form_fields']['fixdigital']) ) {  // elementor form
            $result = true;
        } else if ( isset($_POST['fixdigital']) && empty($_POST['fixdigital']) ) {  // CF7 form and other forms which send unnested fields
            $result = true;
        }

        return $result;
    }



    private function _postDataWasSubmittedViaForm()
    {
        $result = false;

        if (isset($_POST['form_type_for_uco_crm_integration'])) {
            return true;
        }

        // check is elementor form
        if (isset($_POST['form_fields']) && is_array($_POST['form_fields'])) {
            return true;
        }

        // check is cf7 form
        foreach ($_POST as $param => $val) {
            if (strpos($param, '_wpcf7') === 0) {
                return true;
            }
        }

        // check is pojo form
        if (isset($_POST['action']) && $_POST['action'] === 'pojo_form_contact_submit') {
            return true;
        }


        // check is divi form
        foreach ($_POST as $param => $val) {
            if (strpos($param, 'et_pb_contact_') === 0) {
                return true;
            }
        }

        return $result;
    }



    public function resentFailedLeadsFromLog()
    {
        if (!empty($_GET['action']) && $_GET['action'] === 'resentFailedLeadsFromLog') {
            $status = 'init_by_ajax_success';

            if (defined('UCO_ENABLE_CRON_DEBUG') && UCO_ENABLE_CRON_DEBUG) {
                $this->log(null, '', '', null, $status);
            }

        } else {
            $status = 'init_by_wp_cron_success';

            if (!$this->isWpCronEnabled()) {
                if (defined('UCO_ENABLE_CRON_DEBUG') && UCO_ENABLE_CRON_DEBUG) {
                    $this->log(null, '', '', null, 'init_by_wp_cron_ignored');
                }

                return;
            }

            if (defined('UCO_ENABLE_CRON_DEBUG') && UCO_ENABLE_CRON_DEBUG) {
                $this->log(null, '', '', null, $status);
            }
        }

        $logRecords = $this->getFailedLeads();

        foreach ($logRecords as $rec) {
            $id = $rec->id;
            $url = isset($rec->url) ? $rec->url : $this->getRequestUrlToCrm('form'); // need for compatibility with previous version
            $lead = unserialize( trim($rec->lead) );

            $res = $this->makePostRequest($url, $lead);
            $this->log($res, $lead, $rec->url, $id, $status);
        }

        if ( !get_option('reset_all_failed_leads__2021-07-16', null) ) {
            $this->_resetAttemptsForAllFailedLeads();
            update_option( 'reset_all_failed_leads__2021-07-16', time() );
        }
    }




    public function getFixLeadsLogDataAjax()
    {
        global $wpdb;

        $sqlCondition = '';

        $token = isset($_GET['token']) ?  trim($_GET['token']) : null;
        try {
            if (!$token) throw new \Exception('Token not valid');

            $tokenFromDb = $this->getOption('ajax_access_token');

            if (empty($tokenFromDb)) throw new \Exception('Token not assigned');
            if ($token !== $tokenFromDb) throw new \Exception('Token not valid');

        } catch (\Exception $ex) {
            die ($ex->getMessage() );
        }

        $limit = empty($_GET['limit']) ? 100 : (int) $_GET['limit'];
        if ($limit < 1) {
            $limit = 100;
        }

        $validWhereConds = array(
            'in', 'nin', 'eq', 'neq', 'like', 'nlike', 'gt', 'ls', 'is_null', 'is_not_null'
        );

        $whereCond = isset($_GET['whereCond']) && trim($_GET['whereCond']) ?  strtolower( trim( $_GET['whereCond'] ) ) : null;

        if (!in_array($whereCond, $validWhereConds, true)) {
            $whereCond = null;
        }

        $whereCol = isset($_GET['whereCol']) && trim($_GET['whereCol']) ?  $_GET['whereCol'] : null;
        $whereCol = preg_replace('/[^a-zA-Z0-9_]+/i', '', $whereCol);

        $whereVal = isset($_GET['whereVal']) && trim($_GET['whereVal']) ?  $_GET['whereVal'] : null;
        $whereVal = preg_replace('/[^a-zA-Z0-9_\-, ]+/i', '', $whereVal);

        if ($whereCond && $whereCol) {
            $sqlCondition = ' WHERE ';

            if ($whereVal) {
                switch ($whereCond) {
                    case 'in':
                        $sqlCondition .= "`$whereCol` IN ($whereVal)";
                        break;
                    case 'nin':
                        $sqlCondition .= "`$whereCol` NOT IN ($whereVal)";
                        break;
                    case 'eq':
                        $sqlCondition .= "`$whereCol` = $whereVal";
                        break;
                    case 'gt':
                        $sqlCondition .= "`$whereCol` > $whereVal";
                        break;
                    case 'ls':
                        $sqlCondition .= "`$whereCol` < $whereVal";
                        break;
                    case 'neq':
                        $sqlCondition .= "`$whereCol` != $whereVal";
                        break;
                    case 'like':
                        $sqlCondition .= "`$whereCol` LIKE '%$whereVal%'";
                        break;
                    case 'nlike':
                        $sqlCondition .= "`$whereCol` NOT LIKE '%$whereVal%'";
                        break;

                    default: '';
                }

            } else {
                switch ($whereCond) {
                    case 'is_null':
                        $sqlCondition .= "`$whereCol` IS NULL";
                        break;
                    case 'is_not_null':
                        $sqlCondition .= "`$whereCol` IS NOT NULL";
                        break;

                    default: '';
                }
            }
        }

        $sql = "SELECT * FROM $this->_tableName $sqlCondition  ORDER BY created_at DESC LIMIT $limit;";
        $rows = $wpdb->get_results("$sql");

        if (count($rows) && is_object($rows[0])) {
            $rows[0]->sql = $sql;
        } else {
            $rows[0] = $sql;
        }

        die( json_encode($rows) );
    }



    /*
     * Get channel ID from previous saved order's lead in the plugin's log.
     * Only the first closest order with the same ID and a non-zero channel ID will be used.
     */
    public function getChannelIdFromPreviousSavedLeadForOrder($orderId)
    {
        global $wpdb;
        $channelId = null;

        // Because the field 'lead' stores its value as string of a serialized array, It's need to use unusual conditions
        // to select leads with specific form type and order's ID
        $formTypeCond = '"formType";s:8:"wc_order";';
        $orderIdCond = '"order_id";i:' . $orderId . ';';

        $sql = "SELECT * FROM $this->_tableName
                WHERE `lead` LIKE '%$orderIdCond%' AND `lead` LIKE '%$formTypeCond%' AND channel_id IS NOT NULL
                ORDER BY id DESC ";

        $rows = $wpdb->get_results("$sql");

        foreach ($rows as $row) {
            $currChannelId = $row->channel_id;
            if (!is_numeric($currChannelId)) continue;

            $lead = $row->lead;

            if (!is_serialized( $lead )) continue;
            $lead = unserialize( $lead );

            if (!is_array( $lead )) continue;
            if (!isset( $lead['formType'] ) || $lead['formType'] !== 'wc_order') continue;
            if (!isset( $lead['order_id'] ) || $lead['order_id'] !== $orderId) continue;

            $channelId = (int) $currChannelId;
            break;
        }

        return $channelId;
    }

}
