// Object of params which should be passed by PHP wp_localize_script()
var formPageDataFromPhp;

jQuery(function(){
    var $ = jQuery;
    var $forms = [];
    var sendLeadsOnlyFromFormsCssSelectors = formPageDataFromPhp.sendLeadsOnlyFromForms;

    delete(formPageDataFromPhp.sendLeadsOnlyFromForms);
    var formPageData  = JSON.stringify( formPageDataFromPhp );

    if (window && window.location && window.location.href) {
        FixdigitalUtils.saveTempParam('fixdigital-url_from_browser', window.location.href, 0);
    }

    $( "body" ).delegate( ".poptin-form-submit-button", "click", function() {
        console.log('click');

        var $form = $(this).closest('form');
        var isSubmitHandlerAdded = $form.attr('data-isSubmitHandlerAdded');

        if( $($form).hasClass('woocommerce-checkout') ) return;

        if (!isSubmitHandlerAdded) {
            prepareForm($form[0]);

            $form.submit(function(){
                console.log("send data to crm started");

                $.post(
                    '/wp-admin/admin-ajax.php?action=sendLeadToCrmFromDataGottenByAjax',
                    $(this).serialize()
                )
                .done(function() {
                    console.log( "send form's data to crm success" );
                }).always(function(res) {
                    console.log( "send form's data to crm finished", res );
                });
            });
            $form.attr('data-isSubmitHandlerAdded', 1);
        }
    });


    function getForms() {
        var $forms;

        // select only POST-forms
        try {
            $forms = $('form[method="post" i]').not('.fixdigitalCrmIgnoring');
        } catch (err) {}


        if (!($forms instanceof jQuery && $forms.length)) {
           $forms = $('form[method="post"]').not('.fixdigitalCrmIgnoring');
        }

        if (!($forms instanceof jQuery && $forms.length)) {
            $forms = $('form[method="POST"]').not('.fixdigitalCrmIgnoring');
        }

        return $forms;
    }


    $forms = getForms();

    function prepareForm(form) {
        var $form = $(form);
        var formType = getFormType($form);
        var fieldsTypes = {};

        $('input, textarea, select, file', $form).each(function(i, el){
            var $field = $(el);

            var name = $field.attr('name');
            var type = $field.attr('type');
            var placeholder = $.trim( $field.attr('placeholder') );
            var id = $field.attr('id');
            var label = '';
            var $form = $field.closest('form');
            var typeViaClass = getTypeByClass($field);

            // check is id exist and it doesn't contain the wrong symbol (Some times the id has hebrew symbols)
            if (id && id.indexOf('%') === -1) {
                var $label = $('label[for=' + id + ']', $form);
                label = $.trim( $label.text() );
            }

            if (!name) return;

            if (!type) {
                type = $field.prop('tagName').toLowerCase();
            }

            // type which was set via class has more priority
            type = typeViaClass ? typeViaClass : type;

            // exclude all CF7 service fields
            if (formType === 'cf7' && type === 'hidden' && name.indexOf('_wpcf7') === 0) return;

            // We cannot use 'select' as type here because it leads to the strange bug which is unique for one client (https://gitlab.uco.co.il/fixdigital/ln.fixdigital.co.il/-/issues/14)
            // So we need to replace 'select' to 'type__DropdownList' on browser's side at first,
            // in order to then replace 'type__DropdownList' to 'select' on server's (PHP) side
            if (type === 'select') type = 'type__DropdownList';

            if (type === 'checkbox') {
                name = name.replace(/\[\]$/, '');
                placeholder = '';
                label = getCheckboxLabel($field, formType);

            } else if (type === 'radio') {
                placeholder = '';
                label = getRadioButtonsLabel($field, formType);

            // In gravity forms, some types of fields (besides checkboxes) have the suffix [] in their names. For ex: multiselect dropdowns, lists etc.
            // It needs to remove this suffix from the name, just like it is done for checkboxes.
            } else if (formType === 'gravity') {
                name = name.replace(/\[\]$/, '');
            }

            fieldsTypes[name] = {
                type : type,
                placeholder : encodeURIComponent(placeholder),
                label : encodeURIComponent(label)
            };

            var legend = getFieldsetLegend($field);
            if (legend) {
                fieldsTypes[name].legend = legend; // it can be used in gravity forms
            }

        });

        fieldsTypes = JSON.stringify(fieldsTypes);

        var $pageDataField = $('<input type="hidden" name="form_page_data_for_uco_crm_integration" value="" />');
        $pageDataField.appendTo($form);
        $pageDataField.val(formPageData);

        var $formTypeField = $('<input type="hidden" name="form_type_for_uco_crm_integration" value="" />');
        $formTypeField.appendTo($form);
        $formTypeField.val(formType);

        var $typesField = $('<input type="hidden" name="form_fields_types_for_uco_crm_integration" value="" />');
        $typesField.appendTo($form);
        $typesField.val(fieldsTypes);

        var $temporaryDataField = $('<input type="hidden" name="local_storage_data_for_fixdigital_integration" value="" />');
        $temporaryDataField.appendTo($form);
        $temporaryDataField.val(FixdigitalUtils.getTemporaryParams());

        var $formTypeField = $('<input type="hidden" name="leads_should_be_ignored_by_fixdigital_integration_settings" value="" />');
        $formTypeField.appendTo($form);
        $formTypeField.val( shouldLeadsBeIgnored($form) ? 1 : '' );
    }



    function getFieldsetLegend($field) {
        var legend = '';
        var $fieldsets = $field.closest('fieldset');

        $($fieldsets).each(function(i, el){
            var $fset = $(el);
            var $legend = $('legend', $fset);
            if ($legend.length && $legend.text()) {
                legend = $legend.text();
            }
        });

        return legend;
    }



    $forms.each(function(i , form){
        if( $(form).hasClass('woocommerce-checkout') ) return true;
        prepareForm(form);
    });

    // reprepare form if event: 'reprepareFixdigitalCrmDataForForm' is fired
    $('body').on('reprepareFixdigitalCrmDataForForm', function(){
        console.log('event: reprepareFixdigitalCrmDataForForm');

        var $forms = getForms();

        $forms.each(function(i , form){
            var $form = $(form);

            $('[name=form_fields_types_for_uco_crm_integration]', $form).remove();
            $('[name=form_type_for_uco_crm_integration]', $form).remove();
            $('[name=form_page_data_for_uco_crm_integration]', $form).remove();
            $('[name=leads_should_be_ignored_by_fixdigital_integration_settings]', $form).remove();
            $('[name=local_storage_data_for_fixdigital_integration]', $form).remove();

            prepareForm(form);
        });
    });

    //  For gravity multi-steps forms we need to reprepare the data of form's fields on every step.
    //  Because form's content is reloaded by ajax on every step, and the prepared specific fixdigital fields are disappeared.
    $( document ).on( 'gform_post_render', function(){
        console.log("Gravity form was rendered. Trigger 'reprepareFixdigitalCrmDataForForm' event.");
        $('body').trigger('reprepareFixdigitalCrmDataForForm');
    } );

    function getFormType($form) {
        var formType = '';

        if ($form.hasClass('elementor-form')) {
            formType = 'elementor';

        } else if ($form.hasClass('pojo-form')) {
            formType = 'pojo';

        } else if ($form.hasClass('wpcf7-form')) {
            formType = 'cf7';

        } else if ( $form.find('.wpcf7[role=form]').length ) {
            formType = 'cf7';

        } else if ($form.hasClass('visual-form-builder')) {
            formType = 'vfb';

        } else if ($form.hasClass('wpforms-form')) {
            formType = 'wpforms';

        } else if ($form.has('.gform_body.gform-body').length && $form.has('input[type=hidden][name=gform_field_values]').length) {
            formType = 'gravity';

        } else {
            formType = 'divi';
        }

        return formType;
    }


    function getCheckboxLabel($field, formType)
    {
        var label = '';
        var $label = [];
        var $chFieldGroup;

        if (formType === 'elementor') {
            $chFieldGroup = $field.closest('.elementor-field-group');
            $label = $chFieldGroup.children('label');

        } else if (formType === 'pojo') {
            $chFieldGroup = $field.closest('.field-group');
            $label = $chFieldGroup.children('label');

        } else if (formType === 'cf7') {
            $chFieldGroup = $field.closest('.checkboxesGroup');
            $label = $chFieldGroup.children('.checkboxesGroupLabel');

        } else if (formType === 'vfb') {
            $chFieldGroup = $field.closest('.vfb-item-checkbox');
            $label = $chFieldGroup.children('.vfb-desc');

        } else if (formType === 'gravity') {
            label = getFieldsetLegend($field);
        }

        if ($label.length) {
            label = $label.text();
        }

        return label;
    }


    function getRadioButtonsLabel($field, formType)
    {
        var label = '';
        var $label = [];
        var $chFieldGroup;

        if (formType === 'elementor') {
            $chFieldGroup = $field.closest('.elementor-field-group');
            $label = $chFieldGroup.children('label');

        } else if (formType === 'pojo') {
            $chFieldGroup = $field.closest('.field-group');
            $label = $chFieldGroup.children('label');

        } else if (formType === 'cf7') {
            $chFieldGroup = $field.closest('.radioGroup');
            $label = $chFieldGroup.children('.radioGroupLabel');

        } else if (formType === 'vfb') {
            $chFieldGroup = $field.closest('.vfb-item-radio');
            $label = $chFieldGroup.children('.vfb-desc');

        } else if (formType === 'gravity') {
            label = getFieldsetLegend($field);

        }

        if ($label.length) {
            label = $label.text();
        }

        return label;
    }


    function getTypeByClass($field) {
        var classesTypesMap = {'fix-crm-field-type__fullname' : 'fullname'};
        var cls;
        var type = null;

        for (cls in classesTypesMap) {
            if ($field.hasClass(cls)) {
                type = classesTypesMap[cls];
                break;
            }
        }

        return type;
    }



    function isValidCssSelector(selector)
    {
        try {
            $(selector);
            return true;
        } catch (error) {
            return false;
        }
    }



    function shouldLeadsBeIgnored($form)
    {
        // is selectors list is empty then leads should be sent from ALL forms
        if (!sendLeadsOnlyFromFormsCssSelectors.length) return false;

        var result = true;
        $form.addClass('leadsToFixdigitalCrmShouldBeIgnored');

        $.each(sendLeadsOnlyFromFormsCssSelectors,function(i, selector) {
            if (!isValidCssSelector(selector)) return true;

            if ($form.closest(selector).length > 0) {
                result = false;
                $form.removeClass('leadsToFixdigitalCrmShouldBeIgnored');
                return false;
            }
        });

        return result;
    }

});
