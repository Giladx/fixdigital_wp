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
