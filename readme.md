
# Fixdigital integration

**Requires PHP:** 5.6+
**Requires at least:** WordPress 4.7
**This plugin is compatible with** WooCommerce 3.0+


## Description

The plugin is designed to interact with fixdigital.co.il (CRM):
* Sending of form's data on submit
* Replacing phone numbers, depending on Channel ID
* Sending data about pages viewed by users
* Sending of woocommerce-order's data
---

This plugin ensure interaction with next form types
- Elementor forms
- CF7 forms
- Pojo forms
- wpforms
- Gravity forms
- Visual Forms Builder
- Divi forms
- will most likely interact successfully with all forms that send data by POST-method using wp_mail() standard function



## Changelog

### 2.35.1
* Released: August 15, 2025
* Added some changes form Anton to LeadsSender.php. The fields: total_price_with_tax, total_tax, subtotal_price_without_tax, total_price_without_tax were added to order_details for each product

### 2.35.0
* Released: August 5, 2025
* Added fields: 'order_shipping_total', 'order_tax_total', 'order_discount_total', 'order_products_price' to the woocommerce lead (ticket: https://gitlab.uco.co.il/fixdigital/fixdigital.co.il/-/issues/3120)

### 2.34.4
* Released: June 7, 2025
* Made the output of errors during the plugin's activation more informative (on a separate empty page, with a link to return to the plugins list page) for WordPress 5.2+. For older versions of WordPress, such messages are displayed as before in the notices.

### 2.34.3
* Released: April 16, 2025
* fix a syntax error that causes incompatibility with PHP 5.6

### 2.34.2
* Released: November 25, 2024
* Add and init the global variable: window.fxd_viewid to 30_sendPageInfoToCrmOnView.js (task: https://gitlab.uco.co.il/fixdigital/fixdigital.co.il/-/issues/2506)

### 2.34.1
* Released: November 19, 2024
* Fix error in LeadsSender.php  (task: https://gitlab.uco.co.il/fixdigital/fixdigital.co.il/-/issues/2488)
* Change namespace from fix\classes and fix\layout to FixdigitalIntegration
* fix some syntax errors in comments and messages of exceptions

### 2.34.0
* Released: November 17, 2024
* Add 'order_details' field to lead from WooCommerce
* Add 'pluginVersion' field to lead

### 2.33.1
* Released: August 21, 2024
* Fix support of WPForms

### 2.33.0
* Released: August 19, 2024
* Make the name mapping for textarea fields
* Add setting to admin to send leads only from a certain forms and ignore leads sending from all other forms
* Add 'IS NULL' and 'IS NOT NULL' conditions to display the leads log in frontend by GET request

### 2.32.1
* Released: August 1, 2024
* Make all  WooCommerce order's statuses checked by default in the plugin's settings on Admin page
* Get channel ID from previous saved order's lead in the plugin's log.
  This is necessary because the channel ID is present only in the first saved order status. This first status is 'pending' usually. And the lead with the first order's status may be not sent if this status should be ignored according to the plugin's settings

### 2.32.0
* Released: May 17, 2024
* Add ability to select which of WooCommerce orders statuses will be sent to Fixdigital CRM

### 2.31.0
* Released: May 15, 2024
* Add checkbox 'use strict comparison for name mapping' (empty by default) to plugin's options admin page

### 2.30.5
* Released: August 17, 2023
* Provide support to Gravity multi-steps forms: add ability to reprepare specific fixdigital fields on every step.
  Because Gravity form's content is reloaded by ajax on every step, and the prepared specific fixdigital fields are disappeared.

### 2.30.3
* Released: March 8, 2023
* Removed all trailing whitespaces

### 2.30.2
* Released: February 22, 2023
* Fixed method to set cookie for the form's page data

### 2.30.1
* Released: February 22, 2023
* Changed way to get url of current page from browser. Now It is obtained by cookie and localStorage data on the server side

### 2.30.0
* Released: February 21, 2023
* Add ability to ignore sending of WooCommerce orders leads

### 2.29.2
* Released: February 20, 2023
* Fix: leads from gravity and divi forms will not be ignored if page ID is zero

### 2.29.1
* Released: February 17, 2023
* Add difficulty check for AJAX-request token
* Page's URL from browser is added to the form lead's data (by JS).

### 2.29.0
* Released: February 5, 2023
* Add AJAX-endpoint to get a content of log-table by GET-request

### 2.28.0
* Released: December 30, 2022
* Changed endpoints to send leads for views, forms and integration

### 2.27.1
* Released: December 28, 2022
* Made little fix

### 2.27.0
* Released: December 26, 2022
* Add support for Gravity forms

### 2.26.3
* Released: November 30, 2022
* Fixed notice about undefined variable: $referrer

### 2.26.2
* Released: October 24, 2022
* Added a check to see if the php-extension: 'php_curl' is enabled. The check is triggered during plugin activation.

### 2.26.1
* Released: August 23, 2022
* Remove classes autoloading because It was not working for one client (bug: https://gitlab.uco.co.il/fixdigital/fixdigital.co.il/-/issues/872)
* Now all classes are connected by require_once().

### 2.26.0
* Released: August 9, 2022
* Change format of data of woocommerce's lead as separated fields (before they was as JSON-string)
* Add fields: 'Payment method' and 'Shipping' to data of woocommerce's lead.
* Add unique field: 'select_beautican' to woocommerce lead for one client (task: https://gitlab.uco.co.il/fixdigital/fixdigital.co.il/-/issues/765)

### 2.25.1
* Released: July 18, 2022
* Fixed unique bug for client (https://gitlab.uco.co.il/fixdigital/ln.fixdigital.co.il/-/issues/14)

### 2.25.0
* Released: July 13, 2022
* Data of woocommerce-order is sent as separate fields (not as a JSON object as before).



