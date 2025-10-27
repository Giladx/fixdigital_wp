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

