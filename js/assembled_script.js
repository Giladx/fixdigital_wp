
/*
 *  Object to work with temporary data which are kept in the browser local storage
 */
var FixdigitalLocalStorage = {

    get: function(param) {
        if (!window.localStorage) return null;

        var value = null;
        var now =  (new Date()).getTime();
        var data = JSON.parse( window.localStorage.getItem(param) );

        if (jQuery.isPlainObject(data)) {
            if (data.expires > now) {
                value = data.value;
            } else {
                window.localStorage.removeItem(param);
            }
        }

        return value;
    },


    set: function(param, value, lifeInDays) {
        if (!window.localStorage) return;

        var now = new Date();
        var expires = now.getTime() + (lifeInDays * 24*60*60*1000) ;

        var data = {
            value : value,
            expires : expires
        };

        window.localStorage.setItem(param, JSON.stringify(data));
    }


};


/*
 *  This script contains functions which are used by other js-scripts of this plugin
 */
var FixdigitalUtils = {

    /*
     *  Try to get param from cookie at first, if it not found then try to get it from localStorage.
     */
    readTempParam: function(name) {
        var val = this.readCookie(name);

        if (val === null) {
            val = FixdigitalLocalStorage.get(name);
        }

        return val;
    },


    readCookie: function(name) {
        var nameEQ = name + "=";
        var ca = document.cookie.split(';');
        for(var i=0;i < ca.length;i++) {
            var c = ca[i];
            while (c.charAt(0)==' ') c = c.substring(1,c.length);
            if (c.indexOf(nameEQ) == 0) return c.substring(nameEQ.length,c.length);
        }
        return null;
    },


    saveTempParam: function(name, value, days) {
        this.createCookie(name, value, days);
        FixdigitalLocalStorage.set(name, value, days);
    },


    createCookie: function(name, value, days) {
        value = value ? value : '';
        var expires = "";

        if (days) {
            var date = new Date();
            date.setTime(date.getTime()+(days*24*60*60*1000));
            expires = "; expires="+date.toGMTString();
        }
        document.cookie = name+"="+value+expires+"; path=/";
    },


    eraseCookie: function(name) {
        this.saveTempParam(name,"",-1);
    },


    createQueryStringForCrm: function() {
        var hash = this.readTempParam('fixdigital-origin_hashparams');
        var query = this.readTempParam('fixdigital-origin_queryparams');
        var resultQuery = [];

        if (hash) {
            hash = hash.substr(1);
        }

        if (query) {
            query = query.substr(1);
        }

        [hash, query].forEach(function(str){
            if (str) {
                str.split('&').forEach(function(item) {
                    if (item) {
                        resultQuery.push( encodeURI(item) );
                    }
                });
            }
        });

        resultQuery = resultQuery.join('&');
        if (resultQuery) {
            resultQuery = '?' + resultQuery;
        }

        return resultQuery;
    },


    getOriginalChannelIdFromUrl: function() {
        var $ = jQuery;
        var channelId = null;
        var channelIdRegex = /[?#&]{1}channelID=(-?[\d]+)/ig;
        var result;
        var allResults = [];
        var allChannelIds = [];
        var i;

        // at first try to get all channelID params from query string
        result = (location.search).match(channelIdRegex);
        if ($.isArray(result)) {
            for (i=0; i<result.length; i++) {
                allResults.push( result[i] );
            }
        }

        // at second try to get all channelID pamars from hash
        result = (location.hash).match(channelIdRegex);
        if ($.isArray(result)) {
            for (i=0; i<result.length; i++) {
                allResults.push( result[i] );
            }
        }

        // get values of the selected channelID params
        for (i=0; i<allResults.length; i++) {
            result = (allResults[i]).match( /-?[\d]+$/i );
            if ($.isArray(result) && result.length) {
                if (result[0]) {
                    allChannelIds.push( result[0] );
                }
            }
        }

        // get last channelID from the found ones
        if (allChannelIds.length) {
            channelId = allChannelIds[ (allChannelIds.length - 1) ];
        }

        return channelId;
    },


    getTemporaryParams: function() {
        var p;
        var val;
        var result = {};

        var params = [
            'cookie_origin_channelid',
            'ucoClientUniqId',
            'ucoTempReferer',
            'fixdigital-origin_visitorid',
            'fixdigital-origin_viewid',
            'fixdigital-origin_hashparams',
            'fixdigital-origin_queryparams',
            'fixdigital-origin_referrer',
            'fixdigital-origin_query_string_for_crm',
            'fixdigital-origin_channelid'
        ];

        for (var i=0; i<params.length; i++) {
            p = params[i];
            val = this.readTempParam(p);

            if (val !== null) {
                result[p] = val;
            }
        }

        return JSON.stringify(result);
    }

};


// Object of params which should be passed by PHP wp_localize_script()
var pageInfoDataFromPhp;

jQuery(function(){
    var $ = jQuery;
    var utils = FixdigitalUtils;


    function guid() {
        function s4() {
            return Math.floor((1 + Math.random()) * 0x10000).toString(16).substring(1);
        }
        return s4() + s4() +'-' + s4() + '-' + s4() + '-' + s4() + s4();
    }

    function getFormattedDate() {
        function prev0 (val) {
            return val < 10 ? '0' + val : '' + val;
        }

        var date = new Date();

        var str = [
            date.getFullYear(),
            prev0( date.getMonth() + 1 ),
            prev0( date.getDate() ),
            prev0( date.getHours() ),
            prev0( date.getMinutes() ),
            prev0( date.getSeconds() )
        ].join('-');

        return str;
    }

    function isReferrerFromCurrentSite()
    {
        var currDomain = location.hostname;

        var regex = new RegExp('^http[s]{0,1}://' + currDomain + '[^/]*');
        var result = document.referrer.search(regex);

        return result > -1;
    }

    function generateViewId()
    {
        var params = [
            pageInfoDataFromPhp.ClientID ? pageInfoDataFromPhp.ClientID : 0,
            pageInfoDataFromPhp.TenantID ? pageInfoDataFromPhp.TenantID : 0,
            pageInfoDataFromPhp.propertyId,
            pageInfoDataFromPhp.propertyTypeId,
            pageInfoDataFromPhp.system,
            getFormattedDate(),
            clientUniq
        ];

        var viewId = params.join('_');

        return viewId;
    }


    var originalQuery = location.search;
    var originalHash = location.hash;
    var originalChannelId = utils.getOriginalChannelIdFromUrl();
    var originalReferrer = document.referrer;
    var cookieOriginChannelId = utils.readTempParam('cookie_origin_channelid');

    var clientUniq = utils.readTempParam('ucoClientUniqId');
    if (!clientUniq) {
        clientUniq = guid();
        utils.saveTempParam('ucoClientUniqId', clientUniq, 100 * 365);
    }

    var visitorId = 'fix_' + clientUniq;
    utils.saveTempParam('fixdigital-origin_visitorid', visitorId, 100 * 365);

    // Init a global variable. We could do without this variable (as global one) in this script.
    // But this global variable is important when client will click on WhatsUp button. (task: https://gitlab.uco.co.il/fixdigital/fixdigital.co.il/-/issues/2506)
    window.fxd_viewid = generateViewId();
    console.log( 'window.fxd_viewid: ', window.fxd_viewid );

    var tempReferer = utils.readTempParam('ucoTempReferer');
    if (!tempReferer) {
        tempReferer = pageInfoDataFromPhp.currReferer;
        utils.saveTempParam('ucoTempReferer', tempReferer , 30);
    }

    if (originalChannelId === null) {
        if (originalReferrer !== null && !isReferrerFromCurrentSite()) {
            utils.saveTempParam('fixdigital-origin_hashparams', originalHash, 30);
            utils.saveTempParam('fixdigital-origin_queryparams', originalQuery, 30);
            utils.saveTempParam('fixdigital-origin_referrer', originalReferrer, 30);
            utils.saveTempParam('fixdigital-origin_viewid', window.fxd_viewid, 30);
        }

    } else {
        if ( cookieOriginChannelId === null || (cookieOriginChannelId !== null && cookieOriginChannelId !== originalChannelId) ) {
            utils.saveTempParam('fixdigital-origin_hashparams', originalHash, 30);
            utils.saveTempParam('fixdigital-origin_queryparams', originalQuery, 30);
            utils.saveTempParam('fixdigital-origin_referrer', originalReferrer, 30);
            utils.saveTempParam('fixdigital-origin_viewid', window.fxd_viewid, 30);
            utils.saveTempParam('fixdigital-origin_channelid', originalChannelId, 0.5);

        } else if (cookieOriginChannelId !== null && cookieOriginChannelId === originalChannelId) {
            utils.saveTempParam('fixdigital-origin_hashparams', originalHash, 30);
            utils.saveTempParam('fixdigital-origin_queryparams', originalQuery, 30);
            utils.saveTempParam('fixdigital-origin_referrer', originalReferrer, 30);
            utils.saveTempParam('fixdigital-origin_viewid', window.fxd_viewid, 30);
        }
    }

    // it will be used to send form data on server side
    utils.saveTempParam('fixdigital-origin_query_string_for_crm', utils.createQueryStringForCrm(), 30);

    var data = $.extend(
        {
            guid: clientUniq,
            event: 'pageOpened',
            tempReferer: tempReferer,
            referrer : location.referrer,
            origin_referrer : utils.readTempParam('fixdigital-origin_referrer'),
            channelID : utils.readTempParam('fixdigital-origin_channelid'),
            viewID : utils.readTempParam('fixdigital-origin_viewid'),
            visitorID : utils.readTempParam('fixdigital-origin_visitorid'),
            propertyId :  pageInfoDataFromPhp.propertyId,
            propertyTypeId : pageInfoDataFromPhp.propertyTypeId,
            system : pageInfoDataFromPhp.system
        },
        pageInfoDataFromPhp
    );

    delete data.integrationsScriptsUrl;
    delete data.requestUrlToCrm;

    var url = pageInfoDataFromPhp.requestUrlToCrm + utils.createQueryStringForCrm();

    function sendView(){
        $.ajax({
            url: url,
            type: 'POST',
            data: data,
            dataType: 'json',
            success: function() {
                // console.log('success')
            },
            error: function() {
                // console.log('error')
            }
        });
    }

    var viewSended = false;
    var sendViewWithFallback = function() {
        if (!viewSended) {
            viewSended = true;
            sendView();
        }
    };
    setTimeout(sendViewWithFallback, 3000);

    $.ajax({
        url: pageInfoDataFromPhp.integrationsScriptsUrl + '/v2',
        type: 'POST',
        data: data,
        dataType: 'json',
        success: function(response) {
            if(response && response.url){
                var callback = function() {
                    if (typeof gtag !== 'undefined' &&  typeof(fixdigital) != "undefined" &&  typeof(fixdigital.g_a_id) != "undefined") {
                        gtag('get', window.fixdigital.g_a_id, 'client_id', function(client_id){
                            data.googleClientId = client_id;
                            sendViewWithFallback();
                        });
                    }
                    else if(typeof ga !== 'undefined'){
                        ga(function(tracker) {
                            data.googleClientId = tracker.get('clientId');
                            sendViewWithFallback();
                        });
                    }
                    else{
                        sendViewWithFallback();
                    }
                };
                var scriptTag = document.createElement('script');
                scriptTag.src = response.url;

                scriptTag.onload = callback;
                scriptTag.onreadystatechange = callback;

                document.body.appendChild(scriptTag);
            }
            else{
                sendViewWithFallback();
            }
        },
        error: function() {
            sendViewWithFallback();
        }
    });
});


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

let PhoneReplacer = {

    channelId                       : null,
    phoneUrl                        : dataForPhoneReplacingScriptFromPhp.urlToGetPhone,
    phoneSelectorsForLabelsAndLinks : dataForPhoneReplacingScriptFromPhp.listSelectors.labelsAndLinks,
    phoneSelectorsOnlyForLinks      : dataForPhoneReplacingScriptFromPhp.listSelectors.onlyLinks,
    elementorButtonWidgetClass      : 'fixSmartphoneBtn',  // need to find Elementor button with telephone for replacing

    init : function(){
        this.consoleLog('Started.', '');

        this.insertClassIntoElementorButtonWidgets();
        this.findChannelId();
        this.askPhone();
    },


    insertClassIntoElementorButtonWidgets : function(){
        let $ = jQuery;
        let $widgets   = $( '.' + this.elementorButtonWidgetClass );
        let $btnLinks  = $( '.elementor-button-link', $widgets ).addClass( 'fix_smartphone_href' );

        $widgets.each(function(i, el){
            var $el = $(el);

            // if button widget has class: 'changeText' then change button's text
            if ($el.hasClass('changeText')) {
                $( '.elementor-button-link .elementor-button-text', $el ).addClass( 'fix_smartphone' );
            }
        });
    },


    findChannelId : function(){
        this.channelId = FixdigitalUtils.getOriginalChannelIdFromUrl();

        if (!this.channelId) {
            this.channelId = jQuery.trim( FixdigitalUtils.readTempParam( 'fixdigital-origin_channelid' ) );
        }
    },


    createUrlToCrm : function(){
        let urlLastChar = this.phoneUrl.substr( this.phoneUrl.length - 1 );
        if( urlLastChar !== '/' ) this.phoneUrl += '/';
        return this.phoneUrl + this.channelId;
    },

    /*
     *  Replaces phone numbers for labels(text) and links(href) or ONLY for links(href)
     */
    changePhoneNumber : function( selector, phone, forLabelsAndLinks ){
        let $label = jQuery( selector );
        let $link = $label.closest('a[href^="tel:"]');

        $link.attr('href', 'tel:'+phone );

        if (forLabelsAndLinks) {
            $label.html( phone ); // change phone number in label
        }
    },



    askPhone : function(){
        var $ = jQuery;
        var me = this;

        this.findChannelId();

        this.consoleLog('Channed ID is ', this.channelId);

        if (!this.channelId) {
            return;
        }

        let $phoneLabels = $('.fix_smartphone');
        let $links = $('.fix_smartphone_href');

        if ( !(me.phoneSelectorsForLabelsAndLinks.length || me.phoneSelectorsOnlyForLinks.length || $phoneLabels.length || $links.length) ) {
            this.consoleLog('No selectors for phone replacements ', null);
            return;
        }

        jQuery.get( me.createUrlToCrm(), function( response ) {
            me.consoleLog('Phone received from CRM: ', response.phone);

            if (response && response.phone) {
                for( let i = 0; i < me.phoneSelectorsForLabelsAndLinks.length; i++ ){
                    me.changePhoneNumber( me.phoneSelectorsForLabelsAndLinks[i], response.phone, true );
                }

                for( let i = 0; i < me.phoneSelectorsOnlyForLinks.length; i++ ){
                    me.changePhoneNumber( me.phoneSelectorsOnlyForLinks[i], response.phone, false );
                }

                $phoneLabels.text( response.phone );
                $links.attr('href', 'tel:' + response.phone);
            }
        });
    },



    consoleLog: function(msg, param) {
        console.log("PLugin: 'fixdigital-integration'. " + msg, param);
    }

};



jQuery(function($){

    if (dataForPhoneReplacingScriptFromPhp.disableReplacing) {
        console.log('Fix smartphone replacing is disabled.');
        return;
    }

    PhoneReplacer.init();

    $('body').on('replace_fix_smartphone_numbers', function(){
        console.log('Event: "replace_fix_smartphone_numbers" was triggered for body.');
        PhoneReplacer.init();
    });

    jQuery( document ).on( 'elementor/popup/show', function(){
        console.log('elementor/popup/show');
        PhoneReplacer.init();
    } );

});
