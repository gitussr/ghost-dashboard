<?php
/**
 * Ghost login screen (free): the sign-in page in the same white, mono,
 * square-cornered style as the dashboard, with the site's own name on it.
 *
 * @package GhostDashboard
 */

defined( 'ABSPATH' ) || exit;

class GD_Login_Skin extends GD_Module {

	public $id   = 'login';
	public $icon = 'dashicons-admin-network';

	public function __construct() {
		$this->title = __( 'Ghost login screen', 'ghost-dashboard' );
		$this->desc  = __( 'Restyles the sign-in page to match this dashboard and shows your site name instead of the WordPress logo.', 'ghost-dashboard' );
	}

	public function boot() {
		add_action( 'login_enqueue_scripts', array( $this, 'style' ) );
		add_filter( 'login_headerurl', array( $this, 'header_url' ) );
		add_filter( 'login_headertext', array( $this, 'header_text' ) );
		add_filter( 'login_body_class', array( $this, 'body_class' ) );
	}

	public function style() {
		$url = plugin_dir_url( GHOST_DASHBOARD_FILE ) . 'assets/';
		wp_enqueue_style( 'ghost-dashboard-login', $url . 'ghost-login.css', array( 'login' ), Ghost_Dashboard::VERSION );
	}

	public function header_url() {
		return home_url( '/' );
	}

	public function header_text() {
		return get_bloginfo( 'name' );
	}

	public function body_class( $classes ) {
		$classes[] = 'gw-login';
		return $classes;
	}
}
