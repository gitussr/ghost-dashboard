<?php
/**
 * Maintenance / coming-soon mode (free).
 *
 * Visitors get a styled holding page; anyone who can edit posts sees the real
 * site. Admin, login, REST, AJAX and cron are never blocked. Maintenance sends a
 * 503 + Retry-After so search engines don't index the holding page.
 *
 * @package GhostDashboard
 */

defined( 'ABSPATH' ) || exit;

class GD_Maintenance extends GD_Module {

	public $id   = 'maintenance';
	public $icon = 'dashicons-hammer';

	public function __construct() {
		$this->title = __( 'Maintenance mode', 'ghost-dashboard' );
		$this->desc  = __( 'Show visitors a clean “back soon” or “coming soon” page while you work. Logged-in editors still see the live site.', 'ghost-dashboard' );
	}

	public function fields() {
		return array(
			'active'   => array(
				'type'    => 'checkbox',
				'label'   => __( 'Show the holding page to visitors now', 'ghost-dashboard' ),
				'default' => false,
			),
			'mode'     => array(
				'type'    => 'select',
				'label'   => __( 'Mode', 'ghost-dashboard' ),
				'options' => array(
					'maintenance' => __( 'Maintenance (503: search engines come back later)', 'ghost-dashboard' ),
					'coming_soon' => __( 'Coming soon (200: new site not launched yet)', 'ghost-dashboard' ),
				),
				'default' => 'maintenance',
			),
			'headline' => array(
				'type'    => 'text',
				'label'   => __( 'Headline', 'ghost-dashboard' ),
				'default' => __( 'Back in a moment.', 'ghost-dashboard' ),
			),
			'message'  => array(
				'type'    => 'textarea',
				'label'   => __( 'Message', 'ghost-dashboard' ),
				'default' => __( 'We are making a few improvements. Please check back shortly.', 'ghost-dashboard' ),
			),
		);
	}

	public function boot() {
		if ( ! $this->get( 'active' ) ) {
			return;
		}
		add_action( 'template_redirect', array( $this, 'intercept' ), 0 );
		add_action( 'admin_bar_menu', array( $this, 'bar_flag' ), 5 );
		add_action( 'wp_head', array( $this, 'bar_style' ) );
		add_action( 'admin_head', array( $this, 'bar_style' ) );
	}

	public function intercept() {
		if ( current_user_can( 'edit_posts' ) || is_robots() || is_favicon() ) {
			return;
		}
		$maintenance = 'maintenance' === $this->get( 'mode' );
		nocache_headers();
		status_header( $maintenance ? 503 : 200 );
		if ( $maintenance ) {
			header( 'Retry-After: 3600' );
		}
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );

		$headline = $this->get( 'headline' );
		$message  = $this->get( 'message' );
		$fonts    = plugin_dir_url( GHOST_DASHBOARD_FILE ) . 'assets/fonts/';
		include dirname( GHOST_DASHBOARD_FILE ) . '/templates/maintenance.php';
		exit;
	}

	public function bar_flag( $bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'     => 'gd-maintenance',
				'parent' => 'top-secondary',
				'title'  => 'coming_soon' === $this->get( 'mode' ) ? __( 'Coming soon ON', 'ghost-dashboard' ) : __( 'Maintenance ON', 'ghost-dashboard' ),
				'href'   => $this->page_url(),
			)
		);
	}

	public function bar_style() {
		if ( is_admin_bar_showing() ) {
			echo '<style>#wpadminbar #wp-admin-bar-gd-maintenance>.ab-item{background:#B42318!important;color:#fff!important;font-weight:600;letter-spacing:.06em;text-transform:uppercase}</style>';
		}
	}
}
