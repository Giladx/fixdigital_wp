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

