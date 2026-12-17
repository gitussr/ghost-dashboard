<?php
/**
 * 404 monitor & redirects (Pro).
 *
 * Only requests that would otherwise be a 404 are looked up, so a redirect can
 * never hijack a page that exists. Every 404 is counted so broken links can be
 * fixed with one click.
 *
 * @package GhostDashboard
 */

defined( 'ABSPATH' ) || exit;

class GD_Redirects extends GD_Module {

	public $id      = 'redirects';
	public $icon    = 'dashicons-randomize';
	public $premium = true;

	const DB_VERSION = '1';
	const MAX_404    = 2000;
	const PER_PAGE   = 30;

	public function __construct() {
		$this->title = __( '404s & redirects', 'ghost-dashboard' );
		$this->desc  = __( 'See which missing URLs visitors and search engines hit, and send them to the right page with a 301 in one click.', 'ghost-dashboard' );
	}

	public function fields() {
		return array(
			'log_404'  => array(
				'type'    => 'checkbox',
				'label'   => __( 'Record 404s', 'ghost-dashboard' ),
				'default' => true,
			),
			'skip_bots' => array(
				'type'    => 'checkbox',
				'label'   => __( 'Ignore obvious bots and vulnerability scanners (wp-config, .env, xmlrpc probes…)', 'ghost-dashboard' ),
				'default' => true,
			),
		);
	}

	public function has_page() {
		return true;
	}

	public static function t404() {
		global $wpdb;
		return $wpdb->prefix . 'ghost_404';
	}

	public static function tred() {
		global $wpdb;
		return $wpdb->prefix . 'ghost_redirects';
	}

	public function on_enable() {
		$this->install();
	}

	public function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::t404() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				url varchar(190) NOT NULL,
				hits int(10) unsigned NOT NULL DEFAULT 1,
				referrer varchar(255) NOT NULL DEFAULT '',
				first_seen datetime NOT NULL,
				last_seen datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY url (url),
				KEY last_seen (last_seen)
			) {$charset};"
		);
		dbDelta(
			'CREATE TABLE ' . self::tred() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source varchar(190) NOT NULL,
				target varchar(255) NOT NULL,
				code smallint(3) unsigned NOT NULL DEFAULT 301,
				hits int(10) unsigned NOT NULL DEFAULT 0,
				created datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY source (source)
			) {$charset};"
		);
		update_option( 'ghost_dashboard_db_redirects', self::DB_VERSION );
	}

	public function boot() {
		if ( is_admin() && get_option( 'ghost_dashboard_db_redirects' ) !== self::DB_VERSION ) {
			add_action( 'admin_init', array( $this, 'install' ) );
		}
		add_action( 'template_redirect', array( $this, 'on_404' ), 1 );
		add_action( 'admin_post_gd_redirect_add', array( $this, 'add' ) );
		add_action( 'admin_post_gd_redirect_delete', array( $this, 'delete' ) );
		add_action( 'admin_post_gd_404_clear', array( $this, 'clear_404' ) );
	}

	public function daily() {
		global $wpdb;
		$count = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t404() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( $count > self::MAX_404 ) {
			$cut = $wpdb->get_var( $wpdb->prepare( 'SELECT last_seen FROM ' . self::t404() . ' ORDER BY last_seen DESC LIMIT 1 OFFSET %d', self::MAX_404 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( $cut ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t404() . ' WHERE last_seen <= %s', $cut ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			}
		}
	}

	/**
	 * Site-relative path, e.g. "/old-page". The query string is ignored, except on
	 * sites with plain permalinks, where it is the address (e.g. "/?p=123").
	 */
	public static function normalize( $url ) {
		$url  = trim( (string) $url );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$base = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( $base && ( $path === $base || 0 === strpos( $path, $base . '/' ) ) ) {
			$path = substr( $path, strlen( $base ) );
		}
		$path = '/' . trim( rawurldecode( $path ), '/' );
		if ( ! get_option( 'permalink_structure' ) ) {
			$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
			if ( '' !== $query ) {
				$path = untrailingslashit( $path ) . ( '/' === $path ? '/' : '' ) . '?' . rawurldecode( $query );
			}
		}
		return substr( $path, 0, 190 );
	}

	private function looks_like_probe( $path ) {
		if ( preg_match( '~(wp-config|\.env|\.git|xmlrpc|phpmyadmin|\.sql|\.bak|\.zip|cgi-bin|/vendor/|eval-stdin|wlwmanifest|\.aspx?$)~i', $path ) ) {
			return true;
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';
		return '' === $ua || preg_match( '~(curl|wget|python-requests|go-http|masscan|zgrab|nikto|sqlmap)~', $ua );
	}

	public function on_404() {
		if ( ! is_404() ) {
			return;
		}
		global $wpdb;
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- normalised below and only stored as text.
		$path = self::normalize( $uri );

		$redirect = $wpdb->get_row( $wpdb->prepare( 'SELECT id, target, code FROM ' . self::tred() . ' WHERE source = %s', $path ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( $redirect ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::tred() . ' SET hits = hits + 1 WHERE id = %d', $redirect->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( 410 === (int) $redirect->code ) {
				status_header( 410 );
				return; // Theme renders its 404 template with a "Gone" status.
			}
			$target = 0 === strpos( $redirect->target, '/' ) ? home_url( $redirect->target ) : $redirect->target;
			wp_redirect( $target, (int) $redirect->code, 'Ghost Dashboard' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- admin-defined target, may be external.
			exit;
		}

		if ( ! $this->get( 'log_404' ) || ( $this->get( 'skip_bots' ) && $this->looks_like_probe( $path ) ) ) {
			return;
		}
		$ref = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$now = current_time( 'mysql', true );
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->prepare(
				'INSERT INTO ' . self::t404() . ' (url, hits, referrer, first_seen, last_seen) VALUES (%s, 1, %s, %s, %s)
				ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referrer = IF(VALUES(referrer) = \'\', referrer, VALUES(referrer))', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$path,
				substr( $ref, 0, 255 ),
				$now,
				$now
			)
		);
	}

	/* ------------------------------------------------------------ admin actions */

	public function add() {
		GD_Admin::guard( 'gd_redirect_add' );
		global $wpdb;
		$source = self::normalize( isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : '' );
		$target = isset( $_POST['target'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['target'] ) ) ) : '';
		$code   = isset( $_POST['code'] ) ? absint( $_POST['code'] ) : 301;
		$code   = in_array( $code, array( 301, 302, 307, 410 ), true ) ? $code : 301;

		if ( '/' === $source ) {
			GD_Admin::flash( __( 'Enter the old address to redirect from (not the home page).', 'ghost-dashboard' ), 'error' );
			GD_Admin::back();
		}
		if ( 410 !== $code ) {
			$target = 0 === strpos( $target, '/' ) ? '/' . ltrim( $target, '/' ) : esc_url_raw( $target );
			if ( '' === $target || self::normalize( $target ) === $source && 0 === strpos( $target, '/' ) ) {
				GD_Admin::flash( __( 'Enter a different target: a path like /new-page or a full URL.', 'ghost-dashboard' ), 'error' );
				GD_Admin::back();
			}
		} else {
			$target = '';
		}

		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			self::tred(),
			array(
				'source'  => $source,
				'target'  => $target,
				'code'    => $code,
				'hits'    => 0,
				'created' => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%d', '%d', '%s' )
		);
		$wpdb->delete( self::t404(), array( 'url' => $source ) ); // Fixed: stop listing it.
		/* translators: 1: source, 2: target */
		do_action( 'ghost_dashboard_log', 'redirect_added', sprintf( __( 'Added redirect %1$s → %2$s', 'ghost-dashboard' ), $source, 410 === $code ? '410 Gone' : $target ) );
		GD_Admin::flash( __( 'Redirect saved.', 'ghost-dashboard' ) );
		wp_safe_redirect( $this->page_url() );
		exit;
	}

	public function delete() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		GD_Admin::guard( 'gd_redirect_delete_' . $id );
		global $wpdb;
		$wpdb->delete( self::tred(), array( 'id' => $id ), array( '%d' ) );
		GD_Admin::flash( __( 'Redirect removed.', 'ghost-dashboard' ) );
		GD_Admin::back();
	}

	public function clear_404() {
		GD_Admin::guard( 'gd_404_clear' );
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . self::t404() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		GD_Admin::flash( __( '404 list cleared.', 'ghost-dashboard' ) );
		GD_Admin::back();
	}

	public function render_page() {
		global $wpdb;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- prefill only.
		$prefill   = isset( $_GET['source'] ) ? self::normalize( sanitize_text_field( wp_unslash( $_GET['source'] ) ) ) : '';
		$redirects = $wpdb->get_results( 'SELECT * FROM ' . self::tred() . ' ORDER BY id DESC' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$paged     = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$total     = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t404() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$misses    = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t404() . ' ORDER BY hits DESC, last_seen DESC LIMIT %d OFFSET %d', self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		GD_Admin::page_open( $this->title, $this->desc, $this );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gd-redirect-form" id="gd-add">
			<input type="hidden" name="action" value="gd_redirect_add" />
			<?php wp_nonce_field( 'gd_redirect_add' ); ?>
			<label><span><?php esc_html_e( 'From', 'ghost-dashboard' ); ?></span><input type="text" name="source" value="<?php echo esc_attr( $prefill ); ?>" placeholder="/old-page" required /></label>
			<label><span><?php esc_html_e( 'To', 'ghost-dashboard' ); ?></span><input type="text" name="target" placeholder="/new-page or https://…" <?php echo $prefill ? 'autofocus' : ''; ?> /></label>
			<label><span><?php esc_html_e( 'Type', 'ghost-dashboard' ); ?></span>
				<select name="code">
					<option value="301"><?php esc_html_e( '301 permanent', 'ghost-dashboard' ); ?></option>
					<option value="302"><?php esc_html_e( '302 temporary', 'ghost-dashboard' ); ?></option>
					<option value="307"><?php esc_html_e( '307 temporary (keep method)', 'ghost-dashboard' ); ?></option>
					<option value="410"><?php esc_html_e( '410 gone (no target)', 'ghost-dashboard' ); ?></option>
				</select>
			</label>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Add redirect', 'ghost-dashboard' ); ?></button>
		</form>

		<h2 class="gd-section"><?php esc_html_e( 'Redirects', 'ghost-dashboard' ); ?></h2>
		<table class="widefat striped gd-table">
			<thead><tr><th><?php esc_html_e( 'From', 'ghost-dashboard' ); ?></th><th><?php esc_html_e( 'To', 'ghost-dashboard' ); ?></th><th><?php esc_html_e( 'Type', 'ghost-dashboard' ); ?></th><th class="num"><?php esc_html_e( 'Hits', 'ghost-dashboard' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php if ( ! $redirects ) : ?>
				<tr><td colspan="5" class="gd-empty"><?php esc_html_e( 'No redirects yet.', 'ghost-dashboard' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $redirects as $r ) : ?>
				<tr>
					<td><code><?php echo esc_html( $r->source ); ?></code></td>
					<td><?php echo 410 === (int) $r->code ? '<span class="gd-dim">—</span>' : '<code>' . esc_html( $r->target ) . '</code>'; ?></td>
					<td><span class="gd-chip"><?php echo esc_html( $r->code ); ?></span></td>
					<td class="num"><?php echo esc_html( number_format_i18n( $r->hits ) ); ?></td>
					<td class="gd-row-act">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gd-inline">
							<input type="hidden" name="action" value="gd_redirect_delete" />
							<input type="hidden" name="id" value="<?php echo esc_attr( $r->id ); ?>" />
							<?php wp_nonce_field( 'gd_redirect_delete_' . $r->id ); ?>
							<button class="button-link gd-danger"><?php esc_html_e( 'Remove', 'ghost-dashboard' ); ?></button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<div class="gd-section-row">
			<h2 class="gd-section"><?php esc_html_e( 'Recent 404s', 'ghost-dashboard' ); ?></h2>
			<?php if ( $total ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gd-inline" data-gd-confirm="<?php esc_attr_e( 'Clear the whole 404 list?', 'ghost-dashboard' ); ?>">
					<input type="hidden" name="action" value="gd_404_clear" />
					<?php wp_nonce_field( 'gd_404_clear' ); ?>
					<button class="button"><?php esc_html_e( 'Clear list', 'ghost-dashboard' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
		<table class="widefat striped gd-table">
			<thead><tr><th><?php esc_html_e( 'Missing URL', 'ghost-dashboard' ); ?></th><th class="num"><?php esc_html_e( 'Hits', 'ghost-dashboard' ); ?></th><th><?php esc_html_e( 'Last seen', 'ghost-dashboard' ); ?></th><th><?php esc_html_e( 'Came from', 'ghost-dashboard' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php if ( ! $misses ) : ?>
				<tr><td colspan="5" class="gd-empty"><?php esc_html_e( 'No 404s recorded. Nice.', 'ghost-dashboard' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $misses as $m ) : ?>
				<tr>
					<td><code><?php echo esc_html( $m->url ); ?></code></td>
					<td class="num"><strong><?php echo esc_html( number_format_i18n( $m->hits ) ); ?></strong></td>
					<td class="gd-nowrap">
						<?php
						/* translators: %s human time difference */
						printf( esc_html__( '%s ago', 'ghost-dashboard' ), esc_html( human_time_diff( strtotime( $m->last_seen . ' UTC' ) ) ) );
						?>
					</td>
					<td class="gd-dim gd-trunc"><?php echo $m->referrer ? esc_html( $m->referrer ) : '—'; ?></td>
					<td class="gd-row-act"><a class="button" href="<?php echo esc_url( $this->page_url( array( 'source' => $m->url ) ) . '#gd-add' ); ?>"><?php esc_html_e( 'Redirect →', 'ghost-dashboard' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		GD_Admin::pagination( $total, self::PER_PAGE, $paged );
		?>
		<h2 class="gd-section"><?php esc_html_e( 'Settings', 'ghost-dashboard' ); ?></h2>
		<?php
		$this->render_settings_form();
		GD_Admin::page_close();
	}
}
