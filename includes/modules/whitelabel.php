<?php
/**
 * White label (Pro): your brand instead of WordPress' in the admin and on the
 * login screen. Made for agencies handing sites to clients.
 *
 * @package GhostDashboard
 */

defined( 'ABSPATH' ) || exit;

class GD_White_Label extends GD_Module {

	public $id      = 'whitelabel';
	public $icon    = 'dashicons-art';
	public $premium = true;

	public function __construct() {
		$this->title = __( 'White label', 'ghost-dashboard' );
		$this->desc  = __( 'Put your brand on the admin: your logo on the login screen and toolbar, your accent colour, your footer, and no WordPress logo, news or welcome panel.', 'ghost-dashboard' );
	}

	public function fields() {
		return array(
			'brand'        => array(
				'type'    => 'text',
				'label'   => __( 'Brand name (browser tabs and footer)', 'ghost-dashboard' ),
				'default' => '',
			),
			'logo'         => array(
				'type'    => 'image',
				'label'   => __( 'Logo (square or wide, SVG or PNG)', 'ghost-dashboard' ),
				'default' => '',
			),
			'accent'       => array(
				'type'    => 'color',
				'label'   => __( 'Accent colour', 'ghost-dashboard' ),
				'default' => '',
			),
			'footer'       => array(
				'type'    => 'textarea',
				'label'   => __( 'Admin footer text (links allowed)', 'ghost-dashboard' ),
				'default' => '',
			),
			'hide_wp_logo' => array(
				'type'    => 'checkbox',
				'label'   => __( 'Remove the WordPress logo menu from the toolbar', 'ghost-dashboard' ),
				'default' => true,
			),
			'hide_welcome' => array(
				'type'    => 'checkbox',
				'label'   => __( 'Hide the “Welcome to WordPress” panel and the WordPress Events & News widget', 'ghost-dashboard' ),
				'default' => true,
			),
		);
	}

	public function boot() {
		add_action( 'admin_enqueue_scripts', array( $this, 'media' ) );
		add_action( 'admin_head', array( $this, 'accent_css' ) );
		add_action( 'login_head', array( $this, 'login_css' ) );
		add_filter( 'admin_title', array( $this, 'admin_title' ) );
		add_filter( 'login_headertext', array( $this, 'login_text' ), 20 );
		add_filter( 'login_headerurl', static function () {
			return home_url( '/' );
		}, 20 );
		add_filter( 'admin_footer_text', array( $this, 'footer' ), 20 );
		add_filter( 'update_footer', array( $this, 'footer_right' ), 20 );
		add_action( 'admin_bar_menu', array( $this, 'toolbar' ), 999 );
		if ( $this->get( 'hide_welcome' ) ) {
			// Core registers the panel in admin-filters.php, after plugins load.
			add_action(
				'admin_init',
				static function () {
					remove_action( 'welcome_panel', 'wp_welcome_panel' );
				}
			);
			add_action(
				'wp_dashboard_setup',
				static function () {
					remove_meta_box( 'dashboard_primary', 'dashboard', 'side' );
				},
				20
			);
		}
	}

	public function media() {
		if ( GD_Admin::is_ghost_screen() ) {
			wp_enqueue_media();
		}
	}

	public function accent_css() {
		$c = $this->get( 'accent' );
		if ( ! $c ) {
			return;
		}
		printf(
			'<style id="gd-accent">html.gw{--gw-accent:%1$s;--gw-accent-soft:color-mix(in srgb,%1$s 10%%,#fff)}body.gw{--wp-admin-theme-color:%1$s;--wp-admin-theme-color-darker-10:color-mix(in srgb,%1$s 88%%,#000);--wp-admin-theme-color-darker-20:color-mix(in srgb,%1$s 76%%,#000)}</style>',
			esc_attr( $c )
		);
	}

	public function login_css() {
		$logo   = $this->get( 'logo' );
		$accent = $this->get( 'accent' );
		$css    = '';
		if ( $logo ) {
			$css .= sprintf( '.login h1 a{background-image:url(%s)!important;background-size:contain!important;background-position:center!important;width:100%%!important;max-width:240px;height:72px!important;text-indent:-9999px!important;overflow:hidden}', esc_url( $logo ) );
		}
		if ( $accent ) {
			$css .= sprintf( 'body.login{--gw-accent:%1$s}.login .button-primary{background:%1$s!important;border-color:%1$s!important}', esc_attr( $accent ) );
		}
		if ( $css ) {
			echo '<style id="gd-wl-login">' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- values escaped above.
		}
	}

	public function admin_title( $title ) {
		$brand = $this->get( 'brand' );
		return $brand ? str_replace( array( '&#8212; WordPress', '— WordPress' ), '&#8212; ' . esc_html( $brand ), $title ) : $title;
	}

	public function login_text( $text ) {
		$brand = $this->get( 'brand' );
		return $brand ? $brand : $text;
	}

	public function footer( $text ) {
		$footer = $this->get( 'footer' );
		return $footer ? wp_kses_post( $footer ) : $text;
	}

	public function footer_right( $text ) {
		$brand = $this->get( 'brand' );
		return $brand ? esc_html( $brand ) : $text;
	}

	public function toolbar( $bar ) {
		if ( $this->get( 'hide_wp_logo' ) ) {
			$bar->remove_node( 'wp-logo' );
		}
		$logo = $this->get( 'logo' );
		if ( $logo && is_admin() ) {
			$bar->add_node(
				array(
					'id'    => 'gd-brand',
					'title' => '<img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $this->get( 'brand' ) ) . '" style="height:18px;width:auto;vertical-align:middle;margin-top:-3px" />',
					'href'  => admin_url(),
					'meta'  => array( 'title' => $this->get( 'brand' ) ),
				)
			);
		}
	}
}
