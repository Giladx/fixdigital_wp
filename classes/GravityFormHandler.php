<?php
/*
 *  To provide preparing of Gravity form's fields data for lead.
 */

namespace FixdigitalIntegration;

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly.




class GravityFormHandler extends FormSender
{
    /*
     *  Get data about the sent fields from Gravity Form
     */
    public function getFieldsData($formData)
    {
        $formFields = array();

        if (empty($formData['form_type_for_uco_crm_integration']) || $formData['form_type_for_uco_crm_integration'] !== 'gravity') return $formFields;

        if (self::$_mailer) {
            $linkFinder = new UploadedFileLinkFinder(self::$_mailer);
        }

        if (!count($formFields)) {
            foreach (self::$_fieldsNamesTypesMap as $fName => $fData) {
                // skip all specific gravity form's fields
                if (preg_match('/^gform_/', $fName)) continue;
                if (in_array( $fName, ['MAX_FILE_SIZE', 'is_submit_1', 'state_1'], true )) continue;

                $fName = str_replace('[]', '', $fName); // for multiselect

                $fieldType = $fData['type'];

                // process the field with type: file.
                if ($fieldType === 'file' && isset($linkFinder)) {
                    $formData[$fName] = $linkFinder->getLinksFromGravityForm($fName);
                }

                //  TODO: add comment
                if ( !isset($formData[$fName]) ) {
                    $originName = $fName;
                    $fName = str_replace('.', '_', $fName);

                    if ( !isset($formData[$fName]) ) continue;

                    self::$_fieldsNamesTypesMap[$fName] = self::$_fieldsNamesTypesMap[$originName];
                }

                $formFields[] = array(
                    'name'        => $fName,
                    'val'         => $formData[$fName],
                    'type'        => $fieldType,
                    'placeholder' => $fData['placeholder'],
                    'label'       => $fData['label'],
                    'legend'      => isset($fData['legend']) ? $fData['legend'] : '',
                );
            }
        }

        $formFields = $this->_processCheckboxesFields($formFields);
        $formFields = $this->_processLegends($formFields);

        return array_values($formFields);
    }



    private function _processLegends($formFields)
    {
        foreach ($formFields as $idx => $fField) {
            if (!$fField['placeholder'] && !$fField['label'] && isset($fField['legend'])) {
                $formFields[$idx]['label'] = $fField['legend'];
            }
        }

        return $formFields;
    }



    /*
     *  Because a gravity form creates checkboxes as several inputs in one fieldset, It's need to group them in one
     *  for lead data.
     */
    private function _processCheckboxesFields($formFields)
    {
        // prepare checkboxes fields data.
        $checkboxesFields = array_reduce($formFields, function($carry, $item){
            if ($item['type'] !== 'checkbox') return $carry;

            $matches = [];
            preg_match('/^input_(\d+)_/', $item['name'], $matches);
            if (!empty($matches[1])) {
                $fieldsetId = $matches[1];

                $item['name'] = 'input_' . $fieldsetId;

                if (!isset($carry[$fieldsetId])) {
                    $carry[$fieldsetId] = $item;
                } else {
                    $carry[$fieldsetId]['val'] .= ', ' . $item['val'];
                }
            }

            return $carry;
        }, array());

        // remove all checkboxes fields data
        $formFields = array_reduce($formFields, function($carry, $item){
            if ($item['type'] === 'checkbox') return $carry;

            $carry[] = $item;

            return $carry;
        }, array());

        // add prepared checkboxes fields data
        $formFields = array_merge($formFields, $checkboxesFields);

        return $formFields;
    }

}


