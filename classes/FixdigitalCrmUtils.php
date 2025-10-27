<?php

namespace FixdigitalIntegration;

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly.




class FixdigitalCrmUtils
{

    public function isCustomBlog()
    {
        $result = true;

        if (is_multisite() && get_site_option('isWebGroupUcoSite')) {
            $result = false;
        }

        return $result;
    }

}
