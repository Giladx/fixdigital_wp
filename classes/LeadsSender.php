<?php

namespace FixdigitalIntegration;

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly.




class LeadsSender extends FixController
{
	public function __construct()
	{
        $this->_leadsLog = new LeadsLog();
		parent::__construct();
	}




	public function init()
	{
		// init API to emulate the leads sending (need for debug)
		add_action( 'wp_ajax_sendLeadDataToCrm', array( $this, 'sendLeadDataToCrmApi' ) );
		add_action( 'wp_ajax_nopriv_sendLeadDataToCrm', array( $this, 'sendLeadDataToCrmApi' ) );
	}




	public function getWooOrderLeadData($orderId)
	{
		$blogId = 0;
		if( is_multisite() ){
			$blogId = get_current_blog_id();
			switch_to_blog( $blogId );
		}

		$page = $this->_get_page_data();

		$order = wc_get_order( $orderId );
		if( ! is_object( $order ) ){
			return false;
		}

        // Total price of all products in the order (without discounts, taxes and shipping)
        $orderProductsPrice = $order->get_subtotal();

        // Total discount of all products in the order
        $discountTotal = $order->get_discount_total();

        //  Tax of the order shipping
        $shippingTax   = $order->get_shipping_tax();

        // Total tax of the order
        $taxTotal = $order->get_cart_tax() + $shippingTax;

        $shippingTotal = $order->get_shipping_total();

		$lead_data     = array();
        $order_data    = array();
		self::$_mailer = null;
		$data          = $order->get_data();
		$items         = $order->get_items();
		$orderStatus   = $data['status'];

        $channelId = $this->_getCookie( 'fixdigital-origin_channelid' );
        if (empty($channelId)) {
            // If channel's ID was not found, try to get it from the previous saved order's lead with same order's ID
            // Only the first closest order with the same ID and a non-zero channel's ID will be used.
            $channelId = $this->_leadsLog->getChannelIdFromPreviousSavedLeadForOrder($orderId);
        }

		// <woocommerce_order_status> => <fixdigital_crm_status_constant>
        $watchedStatuses = $this->getWatchedWooOrderStatuses();
		// if (!in_array( $orderStatus, array_keys($watchedStatuses), true )) return false;

        /**
		 * Order details
		 */
		$order_data['date_created']  = $data['date_created']->date( 'Y-m-d H:i():s' );
		$order_data['date_modified'] = $data['date_modified']->date( 'Y-m-d H:i:s' );
		$order_data['company']       = $data['billing']['company'];
		$order_data['address_1']     = $data['billing']['address_1'];
		$order_data['address_2']     = $data['billing']['address_2'];
		$order_data['city']          = $data['billing']['city'];
		$order_data['state']         = $data['billing']['state'];
		$order_data['postcode']      = $data['billing']['postcode'];
		$order_data['country']       = $data['billing']['country'];
		$order_data['products']      = $this->_getOrderProductsData($items);
		$order_data['billing_email'] = $data['billing']['email'];
		$order_data['billing_phone'] = $data['billing']['phone'];
		$order_data['status']  	     = $data['status'];
		$order_data['shipping']  	 = $this->_getOrderShipping($order->get_shipping_methods());

		$fields_map = array(
			array(
				'name'        => 'billing_first_name',
				'type'        => 'fullname',
				'label'       => 'billing_first_name',
				'placeholder' => 'billing_first_name',
				'val'         => $data['billing']['first_name']
			),
			array(
				'name'        => 'billing_last_name',
				'type'        => 'fullname',
				'label'       => 'billing_last_name',
				'placeholder' => 'billing_last_name',
				'val'         => $data['billing']['last_name']
			),
			array(
				'name'        => 'billing_email',
				'type'        => 'email',
				'label'       => 'billing_email',
				'placeholder' => 'billing_email',
				'val'         => $data['billing']['email']
			),
			array(
				'name'        => 'billing_phone',
				'type'        => 'tel',
				'label'       => 'billing_phone',
				'placeholder' => 'billing_phone',
				'val'         => $data['billing']['phone']
			),
            array(
				'name'        => 'billing_company',
				'type'        => 'text',
				'label'       => 'Company',
				'placeholder' => 'Company',
				'val'         => $data['billing']['company']
			),
            array(
				'name'        => 'billing_address_1',
				'type'        => 'text',
				'label'       => 'Billing address 1',
				'placeholder' => 'Billing address 1',
				'val'         => $data['billing']['address_1']
			),
            array(
				'name'        => 'billing_address_2',
				'type'        => 'text',
				'label'       => 'Billing address 2',
				'placeholder' => 'Billing address 2',
				'val'         => $data['billing']['address_2']
			),
            array(
				'name'        => 'billing_city',
				'type'        => 'text',
				'label'       => 'City',
				'placeholder' => 'City',
				'val'         => $data['billing']['city']
			),
            array(
				'name'        => 'billing_state',
				'type'        => 'text',
				'label'       => 'State',
				'placeholder' => 'State',
				'val'         => $data['billing']['state']
			),
            array(
				'name'        => 'billing_postcode',
				'type'        => 'text',
				'label'       => 'Postcode',
				'placeholder' => 'Postcode',
				'val'         => $data['billing']['postcode']
			),
            array(
				'name'        => 'billing_country',
				'type'        => 'text',
				'label'       => 'Country',
				'placeholder' => 'Country',
				'val'         => $data['billing']['country']
			),
            array(
				'name'        => 'order_status',
				'type'        => 'text',
				'label'       => 'Order status',
				'placeholder' => 'Order status',
				'val'         => $data['status']
			),
            array(
				'name'        => 'date_created',
				'type'        => 'text',
				'label'       => 'Order created at',
				'placeholder' => 'Order created at',
				'val'         => $data['date_created']->date( 'Y-m-d H:i:s' )
			),
            array(
				'name'        => 'date_modified',
				'type'        => 'text',
				'label'       => 'Order modified at',
				'placeholder' => 'Order modified at',
				'val'         => $data['date_modified']->date( 'Y-m-d H:i:s' )
			),
            array(
				'name'        => 'shipping_name',
				'type'        => 'text',
				'label'       => 'Shipping',
				'placeholder' => 'Shipping',
				'val'         => $this->_getOrderShippingMethod($order)
			),
            array(
				'name'        => 'payment_method',
				'type'        => 'text',
				'label'       => 'Payment method',
				'placeholder' => 'Payment method',
				'val'         => $this->_getOrderPaymentMethodTitle($order)
			),
		);

        // this is special field for one client. It's used only on one site (task: https://gitlab.uco.co.il/fixdigital/fixdigital.co.il/-/issues/765)
        $orderBeautican = $this->_getOrderBeautician($order);
        if ($orderBeautican) {
            $fields_map[] = array(
				'name'        => 'select_beautican',
				'type'        => 'text',
				'label'       => 'בחר/י מכון קוסמטיקה קרוב',
				'placeholder' => 'בחר/י מכון קוסמטיקה קרוב',
				'val'         => $this->_getOrderBeautician($order)
			);
        }


        $productsInfo = $this->_getOrderProductsInfo($items);
        $productsInfoCount = count($productsInfo);
        foreach ($productsInfo as $i => $prod) {
            $idx = $i + 1;

            $fields_map[] = array(
                'name'        => "order_product_$idx",
				'type'        => 'text',
				'label'       => ($productsInfoCount === 1) ? 'Product' : "Product $idx",
				'placeholder' => ($productsInfoCount === 1) ? 'Product' : "Product $idx",
				'val'         => $prod
			);
        }

		/**
		 * Lead data
		 */
		$lead_data['multisiteCrmId']        = (int) $this->getOption( 'multisiteCrmId' );
		$lead_data['ClientID']              = $this->getOption( 'clientId' );
		$lead_data['TenantID']              = $this->getOption( 'tenantId' );
		$lead_data['blogId']                = $blogId;
		$lead_data['guid']                  = $this->_getCookie( 'ucoClientUniqId' );
		$lead_data['projectTypeID']         = $this->getPagesType( $blogId );
		$lead_data['referrer']              = $page['link'];
		$lead_data['origin_referrer']       = $this->_getCookie( 'fixdigital-origin_referrer' );
        $lead_data['channelID']             = $channelId;
		$lead_data['viewID']                = $this->_getCookie( 'fixdigital-origin_viewid' );
		$lead_data['visitorID']             = $this->_getCookie( 'fixdigital-origin_visitorid' );
		$lead_data['propertyId']            = $this->getPagesType( $blogId ) === 2 ? $page['ID'] : $blogId;
		$lead_data['propertyTypeId']        = $this->getPagesType( $blogId );
		$lead_data['system']                = $this->_utils->isCustomBlog() ? 0 : 1;
		$lead_data['event']                 = 'formSent';
		$lead_data['userIp']                = $this->_getClientIpData();
		$lead_data['pageId']                = $page['ID'];
		$lead_data['pageUrl']               = $page['link'];
  		$lead_data['order_id']              = $order->get_id();
        $lead_data['order_details']         = json_encode( $order_data );
        $lead_data['order_products_price']  = $orderProductsPrice;
        $lead_data['order_discount_total']  = $discountTotal;
        $lead_data['order_tax_total']       = $taxTotal;
        $lead_data['order_shipping_total']  = $shippingTotal;
		$lead_data['order_amount']          = $order->get_total();
		$lead_data['order_status']          = $orderStatus;
		$lead_data['form_fields']           = $this->_fields_mapping( $fields_map );
		$lead_data['saleStage']             = isset( $watchedStatuses[$orderStatus] ) ? $watchedStatuses[$orderStatus] : null;
		$lead_data['formType']              = 'wc_order';
		$lead_data['pluginVersion']         = FixController::$_version;


		if( ! empty( $_POST['form_page_data_for_uco_crm_integration'] ) ){
			$lead_data['form_page_data_for_uco_crm_integration'] = $_POST['form_page_data_for_uco_crm_integration'];
		}

		return $lead_data;
	}


	public function sendLeadDataToCrmApi()
	{
		$result = array();
		$lead = $_POST['lead'];

		$url = trim( $_POST['url'] );
		$url = $url ? $url : $this->getRequestUrlToCrm( 'form' );

		if( ! is_serialized( $lead ) ){
			return 'Error: Bad unserialized input data';
		}

		$lead = str_replace( '\"', '"', $lead );
		$lead = str_replace( '\\\\', '\\', $lead );

		$leadData = unserialize( trim( $lead ) );
		$result   = $this->makePostRequest( $url, $leadData );

		die( json_encode( $result ) );
	}



	private function _getOrderProductsInfo( array $prods = array() )
	{
        $result = array();

        if (!empty( $prods )) {
            foreach ($prods as $key => $item) {

                if ($item instanceof \WC_Order_Item_LP_Course) {
                    $itemData = $item->get_data();
                } else {
                    $itemData = $item;
                }

                if ($itemData['variation_id'] > 0) {
                    $prodId = $itemData['variation_id'];
                } else {
                    $prodId = $itemData['product_id'];
                }

                $prodObj = wc_get_product( $prodId );

                if (!is_object( $prodObj )) continue;  // the absence of this line resulted in an error according to the ticket: https://gitlab.uco.co.il/fixdigital/fixdigital.co.il/-/issues/2488

                $prodId       = $prodObj->get_id();
                $prodType     = $prodObj->get_type();
                $prodTitle    = $prodObj->get_title();
                $prodQuantity = $item['quantity'];
                $prodPrice    = $prodObj->get_price();

                $prodInfo = "$prodTitle (ID: $prodId; Type: $prodType; Quantity: $prodQuantity; Price: $prodPrice)";

                $result[ $key ] = $prodInfo;

            }
        }

        return array_values( $result );
	}


	/**
	 * @param \WC_Order_Item_Shipping[] $orderShippingMethods
	 *
	 * @return array
	 */
	private function _getOrderShipping($orderShippingMethods) {
		$shippingData = [];
		foreach ( $orderShippingMethods as $shippingItem ) {
			/* @var WC_Order_Item_Shipping $shippingItem */
			$shippingData[] = [
				'method_id'       => $shippingItem->get_method_id(),
				'method_title'    => $shippingItem->get_name(),
				'total_excl_tax'  => floatval( $shippingItem->get_total() ),
				'tax'             => floatval( $shippingItem->get_total_tax() ),
				'total_incl_tax'  => floatval( $shippingItem->get_total() + $shippingItem->get_total_tax() ),
			];
		}
		return $shippingData;
	}

    /**
	 * @param array $orderItems
	 *
	 * @return array
	 */
	private function _getOrderProductsData(array $orderItems = array())
	{
        $result = array();

        if (!empty($orderItems)) {
            foreach ($orderItems as $key => $item) {

                if ($item instanceof \WC_Order_Item_LP_Course) {
                    $itemData = $item->get_data();
                } else {
                    $itemData = $item;
                }

                if ($itemData['variation_id'] > 0) {
                    $prodId = $itemData['variation_id'];
                } else {
                    $prodId = $itemData['product_id'];
                }

                $prodObj = wc_get_product( $prodId );  // the absence of this line resulted in an error according to the ticket: https://gitlab.uco.co.il/fixdigital/fixdigital.co.il/-/issues/2488

                if (!is_object( $prodObj )) continue;

                $result[ $key ]['ID']       = $prodObj->get_id();
                $result[ $key ]['sku']      = $prodObj->get_sku();
                $result[ $key ]['type']     = $prodObj->get_type();
                $result[ $key ]['title']    = $prodObj->get_title();
                $result[ $key ]['quantity'] = $item['quantity'];
                $result[ $key ]['price']    = $prodObj->get_price();

                if (method_exists($item, 'get_subtotal')) {
	                $result[ $key ]['subtotal_price_without_tax'] = $item->get_subtotal();  // summary price without tax and discounts
				}
				if (method_exists($item, 'get_total')) {
	                $result[ $key ]['total_price_without_tax'] = $item->get_total();  // summary price without tax after all available discounts were applied
				}
	            if (method_exists($item, 'get_total_tax')) {
		            $result[ $key ]['total_tax'] = $item->get_total_tax();
	            }
	            if (method_exists($item, 'get_total')) {
		            $result[ $key ]['total_price_with_tax'] = $item->get_total();

                    if (method_exists($item, 'get_total_tax')) {
                        $result[ $key ]['total_price_with_tax'] += $item->get_total_tax();  // summary price withe tax and discounts
                   }
                }
            }
        }

        return array_values( $result );
	}



	private function _get_page_data()
	{
        $result = array();
	    $result['ID']   = wc_get_page_id( 'checkout' );
	    $result['link'] = trim( wc_get_checkout_url() );

        // if page link is empty them return site url
        if (empty( $result['link'] )) {
            $result['link'] = get_site_url(null, '/');
        }

	    return $result;
	}


	private function _fields_mapping( array $fields )
	{
        $result = array();

        foreach ($fields as $field) {
            $obj              = new \stdClass();
            $obj->name        = ! empty( $field['name'] )  ? $field['name'] : '';
            $obj->type        = ! empty( $field['type'] )  ? $field['type'] : '';
            $obj->val         = ! empty( $field['val'] )   ? $field['val'] : '';
            $obj->label       = ! empty( $field['label'] ) ? $field['label'] : '';
            $obj->placeholder = ! empty( $field['placeholder'] ) ? $field['placeholder'] : '';
            $result[]         = $obj;
        }

        return json_encode( $result );
	}


    /*
     *  This method get value of specific field.
     *  This field is only present on checkout page of one site (task: https://gitlab.uco.co.il/fixdigital/fixdigital.co.il/-/issues/765)
     */
    private function _getOrderBeautician($order)
    {
        $orderBeautican = null;
        $beauticans = array();

        // get all posts with type 'beauticians'
        $args = array(
            'post_type'      => 'beauticians',
            'posts_per_page' => -1,
            'order'          => 'asc'
        );
        $query = New \WP_Query($args);

        // compose array: $beauticans, where array's index is the beautican's post ID, and value is beautican's name
        if ( $query->have_posts() ):
            while( $query->have_posts() ):
                $query->the_post();
                $city = get_field('city');
                $beauticans[ (int) $query->post->ID ] = $query->post->post_title." ($city)";
            endwhile;
            wp_reset_postdata();
        endif;

        if (!count($beauticans)) $orderBeautican;

        // if there is element with ID in $beauticans then return its value
        $orderBeauticanId = (int) $order->get_meta('_checkout_beautician');
        if ( !empty($beauticans[$orderBeauticanId]) ) {
            $orderBeautican = $beauticans[$orderBeauticanId];
        }

        return $orderBeautican;
    }




    private function _getOrderPaymentMethodTitle($order)
    {
        $paymentMethod = null;

        if ( defined('WC_VERSION') &&  version_compare( WC_VERSION, '3.0', '>=') ) {
            $paymentMethod = $order->get_payment_method_title();
        }

        return $paymentMethod;
    }




    private function _getOrderShippingMethod($order)
    {
        $shippingMethod = null;

        if ( defined('WC_VERSION') &&  version_compare( WC_VERSION, '3.0', '>=') ) {
            $shippingMethod = $order->get_shipping_method();
        }

        return $shippingMethod;
    }




    public function getWatchedWooOrderStatuses()
    {
        $watchedStatuses = array();

        $isIgnore = $this->getOption('ignoreWooOrderLead');

        $allowedStatuses = $this->getOption('wooOrderStatusesToSend');
        if (!is_array($allowedStatuses)) {
            $allowedStatuses = empty($isIgnore) ? ['pending', 'on-hold', 'processing', 'completed'] : [];
        }

        // <woocommerce_order_status> => <fixdigital_crm_status_constant>
		$statuses = array(
			'pending'    => 0, // Fixdigital CRM status: New
			'on-hold'    => 0, // Fixdigital CRM status: New
			'processing' => 9, // Fixdigital CRM status: Deal
			'completed'  => 9, // Fixdigital CRM status: Deal

            // 'cancelled'  => 9, // Fixdigital CRM status: Deal
            // 'refunded'   => 9, // Fixdigital CRM status: Deal
            // 'failed'     => 9, // Fixdigital CRM status: Deal
		);

        foreach ($statuses as $status => $statusConst) {
            if (in_array($status, $allowedStatuses)) {
                $watchedStatuses[$status] = $statusConst;
            }
        }

        return $watchedStatuses;
    }



}

