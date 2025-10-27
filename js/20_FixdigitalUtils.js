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

