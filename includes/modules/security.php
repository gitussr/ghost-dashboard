<?php
/**
 * Security pack (Pro): login attempt limits, a private login address,
 * XML-RPC off, version hiding, strong admin passwords and user-enumeration blocking.
 *
 * Locked out? Add define( 'GHOST_DASHBOARD_SAFE_MODE', true ); to wp-config.php:
 * every module stops and wp-login.php works again.
 *
 * @package GhostDashboard
 */

defined( 'ABSPATH' ) || exit;

class GD_Security extends GD_Module {

	public $id      = 'security';
	public $icon    = 'dashicons-shield';
	public $premium = true;

	/** @var bool Request came in through the private login slug. */
	private $via_slug = false;

	public function __construct() {
		$this->title = __( 'Security', 'ghost-dashboard' );
		$this->desc  = __( 'Stops password guessing, hides the login page behind your own address, turns off XML-RPC and the version tag, and enforces strong admin passwords.', 'ghost-dashboard' );
	}

	public function fields() {
		return array(
			'limit_logins'    => array(
				'type'    => 'checkbox',
				'label'   => __( 'Limit failed login attempts per IP address', 'ghost-dashboard' ),
				'default' => true,
			),
			'max_attempts'    => array(
				'type'    => 'number',
				'label'   => __( 'Failed attempts allowed', 'ghost-dashboard' ),
				'default' => 5,
				'min'     => 2,
				'max'     => 50,
			),
			'lockout_minutes' => array(
				'type'    => 'number',
				'label'   => __( 'Lockout length (minutes)', 'ghost-dashboard' ),
				'default' => 20,
				'min'     => 1,
				'max'     => 1440,
			),
			'login_slug'      => array(
				'type'    => 'slug',
				'label'   => __( 'Private login address (leave empty to keep wp-login.php)', 'ghost-dashboard' ),
				'prefix'  => trailingslashit( home_url() ) . ( get_option( 'permalink_structure' ) ? '' : '?' ),
				'default' => '',
				'desc'    => __( 'When set, wp-login.php and /wp-admin show “not found” to logged-out visitors. Bookmark the new address. If you ever lose it, add <code>define( \'GHOST_DASHBOARD_SAFE_MODE\', true );</code> to wp-config.php.', 'ghost-dashboard' ),
			),
			'disable_xmlrpc'  => array(
				'type'    => 'checkbox',
				'label'   => __( 'Turn off XML-RPC and pingbacks (a common brute-force and DDoS target)', 'ghost-dashboard' ),
				'default' => true,
				'desc'    => __( 'Leave on unless you use the old WordPress mobile app or Jetpack.', 'ghost-dashboard' ),
			),
			'hide_version'    => array(
				'type'    => 'checkbox',
				'label'   => __( 'Hide the WordPress version from page source and asset URLs', 'ghost-dashboard' ),
				'default' => true,
			),
			'strong_admin'    => array(
				'type'    => 'checkbox',
				'label'   => __( 'Require strong passwords for administrators (12+ characters, 3 of: upper, lower, number, symbol)', 'ghost-dashboard' ),
				'default' => true,
			),
			'block_enum'      => array(
				'type'    => 'checkbox',
				'label'   => __( 'Block user-name discovery (?author=1 scans and the public REST users list)', 'ghost-dashboard' ),
				'default' => true,
			),
		);
	}

	public function render_page() {
		GD_Admin::page_open( $this->title, $this->desc, $this );
		if ( $this->slug() ) {
			printf(
				'<div class="notice notice-info gd-notice"><p>%1$s <a href="%2$s"><code>%2$s</code></a> — %3$s</p></div>',
				esc_html__( 'Your login address:', 'ghost-dashboard' ),
				esc_url( $this->login_address() ),
				esc_html__( 'bookmark it.', 'ghost-dashboard' )
			);
		}
		$this->render_settings_form();
		GD_Admin::page_close();
	}

	public function validate( $clean ) {
		$slug = $clean['login_slug'];
		if ( '' === $slug ) {
			return $clean;
		}
		$reserved = array( 'wp-admin', 'wp-login', 'wp-login-php', 'admin', 'login', 'dashboard', 'wp-content', 'wp-includes', 'wp-json', 'feed' );
		global $wp;
		$query_vars = isset( $wp->public_query_vars ) ? $wp->public_query_vars : array();
		if ( in_array( $slug, $reserved, true ) || in_array( $slug, $query_vars, true ) || strlen( $slug ) < 4 ) {
			return new WP_Error( 'gd_slug', __( 'Pick a less guessable login address (at least 4 characters, not “login” or “admin”).', 'ghost-dashboard' ) );
		}
		if ( get_page_by_path( $slug, OBJECT, get_post_types( array( 'public' => true ) ) ) ) {
			return new WP_Error( 'gd_slug', __( 'A page or post already uses that address. Choose another.', 'ghost-dashboard' ) );
		}
		return $clean;
	}

	public function boot() {
		if ( $this->get( 'limit_logins' ) ) {
			add_filter( 'authenticate', array( $this, 'check_lock' ), 30 );
			add_action( 'wp_login_failed', array( $this, 'failed' ) );
			add_action( 'wp_login', array( $this, 'succeeded' ) );
		}
		if ( $this->get( 'disable_xmlrpc' ) ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'xmlrpc_methods', '__return_empty_array' );
			add_filter( 'pings_open', '__return_false' );
			add_filter(
				'wp_headers',
				static function ( $headers ) {
					unset( $headers['X-Pingback'] );
					return $headers;
				}
			);
			remove_action( 'wp_head', 'rsd_link' );
			if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
				add_action(
					'init',
					static function () {
						status_header( 403 );
						header( 'Content-Type: text/plain; charset=utf-8' );
						echo 'XML-RPC is disabled on this site.';
						exit;
					},
					0
				);
			}
		}
		if ( $this->get( 'hide_version' ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
			add_filter( 'style_loader_src', array( $this, 'strip_version' ), 999 );
			add_filter( 'script_loader_src', array( $this, 'strip_version' ), 999 );
		}
		if ( $this->get( 'strong_admin' ) ) {
			add_action( 'user_profile_update_errors', array( $this, 'check_profile_password' ), 10, 3 );
			add_action( 'validate_password_reset', array( $this, 'check_reset_password' ), 10, 2 );
		}
		if ( $this->get( 'block_enum' ) ) {
			add_action( 'parse_request', array( $this, 'block_author_scan' ) );
			add_filter( 'rest_pre_dispatch', array( $this, 'block_rest_users' ), 10, 3 );
		}
		if ( $this->slug() ) {
			add_action( 'plugins_loaded', array( $this, 'route_login' ), 9999 );
			add_action( 'wp_loaded', array( $this, 'serve_login' ) );
			add_filter( 'site_url', array( $this, 'filter_url' ), 10, 3 );
			add_filter( 'network_site_url', array( $this, 'filter_url' ), 10, 3 );
			add_filter( 'wp_redirect', array( $this, 'filter_redirect' ) );
			add_filter( 'login_url', array( $this, 'filter_redirect' ) );
			add_filter( 'logout_url', array( $this, 'filter_redirect' ) );
			add_filter( 'lostpassword_url', array( $this, 'filter_redirect' ) );
			add_filter( 'register_url', array( $this, 'filter_redirect' ) );
			remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );
		}
	}

	/* ------------------------------------------------------------ login limits */

	private function key( $prefix ) {
		return 'gd_' . $prefix . '_' . md5( self::ip() );
	}

	public function check_lock( $user ) {
		$until = (int) get_transient( $this->key( 'lock' ) );
		if ( $until > time() ) {
			$mins = (int) ceil( ( $until - time() ) / 60 );
			/* translators: %d minutes */
			return new WP_Error( 'gd_locked', sprintf( _n( '<strong>Locked:</strong> too many failed attempts. Try again in %d minute.', '<strong>Locked:</strong> too many failed attempts. Try again in %d minutes.', $mins, 'ghost-dashboard' ), $mins ) );
		}
		return $user;
	}

	public function failed( $username ) {
		$window = (int) $this->get( 'lockout_minutes' ) * MINUTE_IN_SECONDS;
		$count  = (int) get_transient( $this->key( 'fail' ) ) + 1;
		set_transient( $this->key( 'fail' ), $count, $window );
		if ( $count >= (int) $this->get( 'max_attempts' ) ) {
			set_transient( $this->key( 'lock' ), time() + $window, $window );
			delete_transient( $this->key( 'fail' ) );
			/* translators: 1: IP address, 2: user name tried */
			do_action( 'ghost_dashboard_log', 'lockout', sprintf( __( 'Locked out %1$s after repeated failed logins (last tried “%2$s”)', 'ghost-dashboard' ), self::ip(), $username ), 'ip' );
		}
	}

	public function succeeded() {
		delete_transient( $this->key( 'fail' ) );
	}

	/* ------------------------------------------------------------ hardening */

	public function strip_version( $src ) {
		if ( $src && false !== strpos( $src, 'ver=' . get_bloginfo( 'version' ) ) ) {
			$src = remove_query_arg( 'ver', $src );
		}
		return $src;
	}

	private function weak( $pass ) {
		if ( strlen( $pass ) < 12 ) {
			return true;
		}
		$classes = (int) preg_match( '/[a-z]/', $pass ) + (int) preg_match( '/[A-Z]/', $pass ) + (int) preg_match( '/\d/', $pass ) + (int) preg_match( '/[^a-zA-Z\d]/', $pass );
		return $classes < 3;
	}

	private function message() {
		return __( '<strong>Error:</strong> administrator passwords need at least 12 characters and three of: uppercase, lowercase, numbers, symbols.', 'ghost-dashboard' );
	}

	public function check_profile_password( $errors, $update, $user ) {
		if ( empty( $user->user_pass ) || ! empty( $errors->errors ) ) {
			return;
		}
		$becomes_admin = isset( $user->role ) && 'administrator' === $user->role;
		$is_admin      = ! empty( $user->ID ) && user_can( $user->ID, 'manage_options' );
		if ( ( $becomes_admin || $is_admin ) && $this->weak( $user->user_pass ) ) {
			$errors->add( 'gd_weak_password', $this->message(), array( 'form-field' => 'pass1' ) );
		}
	}

	public function check_reset_password( $errors, $user ) {
		$pass = isset( $_POST['pass1'] ) ? (string) wp_unslash( $_POST['pass1'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- core verified the reset key; passwords are not sanitized.
		if ( '' !== $pass && $user instanceof WP_User && user_can( $user, 'manage_options' ) && $this->weak( $pass ) ) {
			$errors->add( 'gd_weak_password', $this->message() );
		}
	}

	public function block_author_scan( $wp ) {
		if ( ! is_user_logged_in() && isset( $_GET['author'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	public function block_rest_users( $result, $server, $request ) {
		if ( ! is_user_logged_in() && 0 === strpos( $request->get_route(), '/wp/v2/users' ) ) {
			return new WP_Error( 'rest_user_cannot_view', __( 'Sorry, you are not allowed to list users.', 'ghost-dashboard' ), array( 'status' => 401 ) );
		}
		return $result;
	}

	/* ------------------------------------------------------------ private login address */

	private function slug() {
		return is_multisite() ? '' : (string) $this->get( 'login_slug' );
	}

	private function request_path() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? rawurldecode( (string) wp_unslash( $_SERVER['REQUEST_URI'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared.
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$base = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		if ( $base && 0 === strpos( $path, $base ) ) {
			$path = substr( $path, strlen( $base ) );
		}
		return trim( $path, '/' );
	}

	public function route_login() {
		global $pagenow;
		$path = $this->request_path();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
		if ( $path === $this->slug() || ( '' === $path && isset( $_GET[ $this->slug() ] ) ) ) {
			$this->via_slug = true;
			$pagenow        = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			return;
		}
		$file = basename( $path );
		if ( ( 'wp-login.php' === $file || 'wp-register.php' === $file ) && ! is_user_logged_in() ) {
			$this->not_found();
		}
	}

	public function serve_login() {
		global $pagenow;
		if ( $this->via_slug ) {
			// Let core render the real login screen at the private address. wp-login.php
			// expects to run in global scope, so share the globals its functions read.
			global $error, $interim_login, $action, $user_login;
			require_once ABSPATH . 'wp-login.php';
			exit;
		}
		if ( is_admin() && ! is_user_logged_in() && ! wp_doing_ajax() && ! wp_doing_cron() && 'admin-post.php' !== $pagenow ) {
			$this->not_found();
		}
	}

	/** A bare 404, identical on every permalink setup and revealing nothing about the login page. */
	private function not_found() {
		nocache_headers();
		status_header( 404 );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!DOCTYPE html><html><head><meta name="robots" content="noindex"><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL was not found on this server.</p></body></html>';
		exit;
	}

	/** The private login address. Plain-permalink sites can't route /slug/, so they use /?slug. */
	public function login_address() {
		return get_option( 'permalink_structure' ) ? home_url( '/' . $this->slug() . '/' ) : home_url( '/' ) . '?' . $this->slug();
	}

	private function swap( $url ) {
		if ( false === strpos( $url, 'wp-login.php' ) ) {
			return $url;
		}
		$parts = explode( '?', $url, 2 );
		$new   = $this->login_address();
		if ( 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			$new = set_url_scheme( $new, 'https' );
		}
		if ( ! isset( $parts[1] ) || '' === $parts[1] ) {
			return $new;
		}
		return $new . ( false === strpos( $new, '?' ) ? '?' : '&' ) . $parts[1];
	}

	public function filter_url( $url, $path = '', $scheme = null ) {
		return $this->swap( $url );
	}

	public function filter_redirect( $location ) {
		return $this->swap( (string) $location );
	}
}
