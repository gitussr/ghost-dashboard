<?php
/**
 * Ghost Dashboard — store settings for premium licences (Lemon Squeezy).
 *
 * Fill these in once your product exists in Lemon Squeezy:
 *   Store ID   → Lemon Squeezy dashboard → Settings → Stores (the number next to your store)
 *   Product ID → Products → your Ghost Dashboard Pro product → the ID in its URL / API
 * Licence keys from any other store or product are rejected.
 *
 * Every value can also be overridden from wp-config.php with the same constant name.
 *
 * @package GhostDashboard
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'GHOST_DASHBOARD_LS_STORE_ID' ) ) {
	define( 'GHOST_DASHBOARD_LS_STORE_ID', 0 );
}
if ( ! defined( 'GHOST_DASHBOARD_LS_PRODUCT_ID' ) ) {
	define( 'GHOST_DASHBOARD_LS_PRODUCT_ID', 0 );
}
if ( ! defined( 'GHOST_DASHBOARD_BUY_URL' ) ) {
	define( 'GHOST_DASHBOARD_BUY_URL', 'https://chiranjitkarmakar.com' );
}
