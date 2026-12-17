<?php
/**
 * Activity log (Pro): who did what, when, from where.
 *
 * Other modules (and other plugins) can write to it with:
 *   do_action( 'ghost_dashboard_log', $event, $message, $object_type, $object_id );
 *
 * @package GhostDashboard
 */

defined( 'ABSPATH' ) || exit;

class GD_Activity extends GD_Module {

	public $id      = 'activity';
	public $icon    = 'dashicons-list-view';
	public $premium = true;

	const DB_VERSION = '1';
	const PER_PAGE   = 50;

	/** Settings worth a line in the log when they change. */
	const WATCHED_OPTIONS = array( 'blogname', 'blogdescription', 'siteurl', 'home', 'admin_email', 'new_admin_email', 'users_can_register', 'default_role', 'permalink_structure', 'blog_public', 'WPLANG', 'timezone_string', 'show_on_front', 'page_on_front', 'page_for_posts', 'default_comment_status', 'template', 'stylesheet' );

	public function __construct() {
		$this->title = __( 'Activity log', 'ghost-dashboard' );
		$this->desc  = __( 'A searchable record of logins, failed logins, content changes, plugin and theme changes, user changes and key settings. Export to CSV.', 'ghost-dashboard' );
	}

	public function fields() {
		return array(
			'retention' => array(
				'type'    => 'number',
				'label'   => __( 'Keep entries for (days)', 'ghost-dashboard' ),
				'default' => 90,
				'min'     => 7,
				'max'     => 730,
			),
		);
	}

	public function has_page() {
		return true;
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'ghost_activity';
	}

	public function on_enable() {
		$this->install();
	}

	public function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created datetime NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				user_login varchar(60) NOT NULL DEFAULT '',
				ip varchar(45) NOT NULL DEFAULT '',
				event varchar(40) NOT NULL DEFAULT '',
				object_type varchar(20) NOT NULL DEFAULT '',
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				message text NOT NULL,
				PRIMARY KEY  (id),
				KEY created (created),
				KEY event (event)
			) {$charset};"
		);
		update_option( 'ghost_dashboard_db_activity', self::DB_VERSION );
	}

	public function boot() {
		if ( is_admin() && get_option( 'ghost_dashboard_db_activity' ) !== self::DB_VERSION ) {
			add_action( 'admin_init', array( $this, 'install' ) );
		}
		add_action( 'ghost_dashboard_log', array( $this, 'write' ), 10, 4 );

		add_action( 'wp_login', array( $this, 'on_login' ), 10, 2 );
		add_action( 'wp_login_failed', array( $this, 'on_login_failed' ) );
		add_action( 'wp_logout', array( $this, 'on_logout' ) );
		add_action( 'transition_post_status', array( $this, 'on_status' ), 10, 3 );
		add_action( 'post_updated', array( $this, 'on_update' ), 10, 3 );
		add_action( 'deleted_post', array( $this, 'on_delete' ), 10, 2 );
		add_action( 'activated_plugin', array( $this, 'on_plugin' ) );
		add_action( 'deactivated_plugin', array( $this, 'on_plugin' ) );
		add_action( 'deleted_plugin', array( $this, 'on_plugin_deleted' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( $this, 'on_upgrade' ), 10, 2 );
		add_action( 'switch_theme', array( $this, 'on_theme' ) );
		add_action( 'user_register', array( $this, 'on_user_register' ) );
		add_action( 'deleted_user', array( $this, 'on_user_deleted' ), 10, 3 );
		add_action( 'set_user_role', array( $this, 'on_role' ), 10, 3 );
		add_action( 'updated_option', array( $this, 'on_option' ), 10, 3 );
		add_action( 'admin_post_gd_activity_export', array( $this, 'export' ) );
		add_action( 'admin_post_gd_activity_clear', array( $this, 'clear' ) );
	}

	public function daily() {
		global $wpdb;
		$days = max( 7, (int) $this->get( 'retention' ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE created < %s', gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name.
	}

	/* ------------------------------------------------------------ writing */

	public function write( $event, $message, $object_type = '', $object_id = 0, $user = null ) {
		global $wpdb;
		$user = $user instanceof WP_User ? $user : wp_get_current_user();
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			self::table(),
			array(
				'created'     => current_time( 'mysql', true ),
				'user_id'     => $user ? (int) $user->ID : 0,
				'user_login'  => $user && $user->ID ? $user->user_login : '',
				'ip'          => self::ip(),
				'event'       => substr( sanitize_key( $event ), 0, 40 ),
				'object_type' => substr( sanitize_key( $object_type ), 0, 20 ),
				'object_id'   => (int) $object_id,
				'message'     => wp_strip_all_tags( (string) $message ),
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s' )
		);
	}

	private function post_label( $post ) {
		$type  = get_post_type_object( $post->post_type );
		$title = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'ghost-dashboard' );
		return ( $type ? $type->labels->singular_name : $post->post_type ) . ' “' . $title . '”';
	}

	private function tracked( $post ) {
		if ( ! $post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return false;
		}
		$type = get_post_type_object( $post->post_type );
		return $type && $type->show_ui && ! in_array( $post->post_type, array( 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'wp_global_styles', 'user_request' ), true );
	}

	/* ------------------------------------------------------------ listeners */

	public function on_login( $login, $user ) {
		$this->write( 'login', __( 'Logged in', 'ghost-dashboard' ), 'user', $user->ID, $user );
	}

	public function on_login_failed( $username ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			self::table(),
			array(
				'created'    => current_time( 'mysql', true ),
				'ip'         => self::ip(),
				'event'      => 'login_failed',
				/* translators: %s user name */
				'message'    => sprintf( __( 'Failed login as “%s”', 'ghost-dashboard' ), sanitize_user( $username ) ),
			)
		);
	}

	public function on_logout( $user_id = 0 ) {
		$user = get_userdata( $user_id );
		$this->write( 'logout', __( 'Logged out', 'ghost-dashboard' ), 'user', $user_id, $user ? $user : null );
	}

	public function on_status( $new, $old, $post ) {
		if ( $new === $old || ! $this->tracked( $post ) || 'auto-draft' === $new || ( 'auto-draft' === $old && 'draft' === $new ) ) {
			return;
		}
		$label = $this->post_label( $post );
		if ( 'publish' === $new ) {
			/* translators: %s e.g. Post “Hello” */
			$this->write( 'published', sprintf( __( 'Published %s', 'ghost-dashboard' ), $label ), $post->post_type, $post->ID );
		} elseif ( 'trash' === $new ) {
			/* translators: %s e.g. Post “Hello” */
			$this->write( 'trashed', sprintf( __( 'Trashed %s', 'ghost-dashboard' ), $label ), $post->post_type, $post->ID );
		} elseif ( 'trash' === $old ) {
			/* translators: %s e.g. Post “Hello” */
			$this->write( 'restored', sprintf( __( 'Restored %s from trash', 'ghost-dashboard' ), $label ), $post->post_type, $post->ID );
		} elseif ( 'publish' === $old ) {
			/* translators: 1: e.g. Post “Hello”, 2: new status */
			$this->write( 'unpublished', sprintf( __( 'Unpublished %1$s (now %2$s)', 'ghost-dashboard' ), $label, $new ), $post->post_type, $post->ID );
		} elseif ( 'draft' === $new && 'new' === $old ) {
			/* translators: %s e.g. Post “Hello” */
			$this->write( 'created', sprintf( __( 'Created draft %s', 'ghost-dashboard' ), $label ), $post->post_type, $post->ID );
		}
	}

	public function on_update( $post_id, $after, $before ) {
		if ( ! $this->tracked( $after ) || 'publish' !== $before->post_status || 'publish' !== $after->post_status ) {
			return;
		}
		if ( $after->post_title === $before->post_title && $after->post_content === $before->post_content && $after->post_excerpt === $before->post_excerpt ) {
			return; // Meta-box re-saves and no-op updates.
		}
		/* translators: %s e.g. Post “Hello” */
		$this->write( 'updated', sprintf( __( 'Updated %s', 'ghost-dashboard' ), $this->post_label( $after ) ), $after->post_type, $post_id );
	}

	public function on_delete( $post_id, $post = null ) {
		if ( $post && $this->tracked( $post ) && 'auto-draft' !== $post->post_status ) {
			/* translators: %s e.g. Post “Hello” */
			$this->write( 'deleted', sprintf( __( 'Permanently deleted %s', 'ghost-dashboard' ), $this->post_label( $post ) ), $post->post_type, $post_id );
		}
	}

	private function plugin_name( $file ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugins = get_plugins();
		return isset( $plugins[ $file ]['Name'] ) ? $plugins[ $file ]['Name'] : $file;
	}

	public function on_plugin( $file ) {
		$on = 'activated_plugin' === current_action();
		/* translators: %s plugin name */
		$this->write( $on ? 'plugin_on' : 'plugin_off', sprintf( $on ? __( 'Activated plugin %s', 'ghost-dashboard' ) : __( 'Deactivated plugin %s', 'ghost-dashboard' ), $this->plugin_name( $file ) ), 'plugin' );
	}

	public function on_plugin_deleted( $file, $deleted ) {
		if ( $deleted ) {
			/* translators: %s plugin file */
			$this->write( 'plugin_deleted', sprintf( __( 'Deleted plugin %s', 'ghost-dashboard' ), $file ), 'plugin' );
		}
	}

	public function on_upgrade( $upgrader, $extra ) {
		if ( empty( $extra['type'] ) || empty( $extra['action'] ) ) {
			return;
		}
		$type   = $extra['type'];
		$action = 'install' === $extra['action'] ? __( 'Installed', 'ghost-dashboard' ) : __( 'Updated', 'ghost-dashboard' );
		$names  = array();
		if ( 'plugin' === $type ) {
			$files = ! empty( $extra['plugins'] ) ? $extra['plugins'] : ( ! empty( $extra['plugin'] ) ? array( $extra['plugin'] ) : array() );
			foreach ( $files as $file ) {
				$names[] = $this->plugin_name( $file );
			}
			if ( ! $names && ! empty( $upgrader->new_plugin_data['Name'] ) ) {
				$names[] = $upgrader->new_plugin_data['Name'];
			}
		} elseif ( 'theme' === $type ) {
			$names = ! empty( $extra['themes'] ) ? $extra['themes'] : ( ! empty( $extra['theme'] ) ? array( $extra['theme'] ) : array() );
			if ( ! $names && ! empty( $upgrader->new_theme_data['Name'] ) ) {
				$names[] = $upgrader->new_theme_data['Name'];
			}
		} elseif ( 'core' === $type ) {
			$names[] = 'WordPress ' . get_bloginfo( 'version' );
		} else {
			return;
		}
		/* translators: 1: Installed/Updated, 2: type, 3: names */
		$this->write( $type . '_' . $extra['action'], sprintf( __( '%1$s %2$s %3$s', 'ghost-dashboard' ), $action, $type, implode( ', ', $names ) ), $type );
	}

	public function on_theme( $name ) {
		/* translators: %s theme name */
		$this->write( 'theme_switched', sprintf( __( 'Switched theme to %s', 'ghost-dashboard' ), $name ), 'theme' );
	}

	public function on_user_register( $user_id ) {
		$user = get_userdata( $user_id );
		/* translators: 1: user login, 2: role */
		$this->write( 'user_created', sprintf( __( 'Created user “%1$s” (%2$s)', 'ghost-dashboard' ), $user ? $user->user_login : $user_id, $user ? implode( ', ', $user->roles ) : '' ), 'user', $user_id );
	}

	public function on_user_deleted( $id, $reassign = null, $user = null ) {
		/* translators: %s user login */
		$this->write( 'user_deleted', sprintf( __( 'Deleted user “%s”', 'ghost-dashboard' ), $user instanceof WP_User ? $user->user_login : '#' . $id ), 'user', $id );
	}

	public function on_role( $user_id, $role, $old_roles ) {
		if ( empty( $old_roles ) ) {
			return; // New user; covered by user_created.
		}
		$user = get_userdata( $user_id );
		/* translators: 1: user login, 2: old roles, 3: new role */
		$this->write( 'role_changed', sprintf( __( 'Changed role of “%1$s” from %2$s to %3$s', 'ghost-dashboard' ), $user ? $user->user_login : $user_id, implode( ', ', $old_roles ), $role ), 'user', $user_id );
	}

	public function on_option( $option, $old, $new ) {
		if ( ! in_array( $option, self::WATCHED_OPTIONS, true ) || $old === $new ) {
			return;
		}
		$fmt = static function ( $v ) {
			$v = is_scalar( $v ) ? (string) $v : wp_json_encode( $v );
			return mb_strlen( $v ) > 60 ? mb_substr( $v, 0, 57 ) . '…' : $v;
		};
		/* translators: 1: option name, 2: old value, 3: new value */
		$this->write( 'setting', sprintf( __( 'Changed setting %1$s: “%2$s” → “%3$s”', 'ghost-dashboard' ), $option, $fmt( $old ), $fmt( $new ) ), 'option' );
	}

	/* ------------------------------------------------------------ reading */

	private function query_args() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		return array(
			'event' => isset( $_GET['event'] ) ? sanitize_key( wp_unslash( $_GET['event'] ) ) : '',
			's'     => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'paged' => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
		);
		// phpcs:enable
	}

	private function where( $args ) {
		global $wpdb;
		$sql = ' WHERE 1=1';
		if ( $args['event'] ) {
			$sql .= $wpdb->prepare( ' AND event = %s', $args['event'] );
		}
		if ( $args['s'] ) {
			$like = '%' . $wpdb->esc_like( $args['s'] ) . '%';
			$sql .= $wpdb->prepare( ' AND (message LIKE %s OR user_login LIKE %s OR ip LIKE %s)', $like, $like, $like );
		}
		return $sql;
	}

	public function export() {
		GD_Admin::guard( 'gd_activity_export' );
		global $wpdb;
		$args = array(
			'event' => isset( $_POST['event'] ) ? sanitize_key( wp_unslash( $_POST['event'] ) ) : '',
			's'     => isset( $_POST['s'] ) ? sanitize_text_field( wp_unslash( $_POST['s'] ) ) : '',
		);
		$rows = $wpdb->get_results( 'SELECT created, user_login, ip, event, message FROM ' . self::table() . $this->where( $args ) . ' ORDER BY id DESC LIMIT 50000', ARRAY_N ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared in where().
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=activity-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, array( 'time_utc', 'user', 'ip', 'event', 'message' ) );
		foreach ( $rows as $row ) {
			// Neutralise spreadsheet formulas.
			fputcsv( $out, array_map( static function ( $v ) {
				return preg_match( '/^[=+\-@]/', (string) $v ) ? "'" . $v : $v;
			}, $row ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	public function clear() {
		GD_Admin::guard( 'gd_activity_clear' );
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . self::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$this->write( 'log_cleared', __( 'Cleared the activity log', 'ghost-dashboard' ) );
		GD_Admin::flash( __( 'Activity log cleared.', 'ghost-dashboard' ) );
		GD_Admin::back();
	}

	public function render_page() {
		global $wpdb;
		$args   = $this->query_args();
		$where  = $this->where( $args );
		$total  = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . $where ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$offset = ( $args['paged'] - 1 ) * self::PER_PAGE;
		$rows   = $wpdb->get_results( 'SELECT * FROM ' . self::table() . $where . $wpdb->prepare( ' ORDER BY id DESC LIMIT %d OFFSET %d', self::PER_PAGE, $offset ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$events = $wpdb->get_col( 'SELECT DISTINCT event FROM ' . self::table() . ' ORDER BY event' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		GD_Admin::page_open( $this->title, $this->desc, $this );
		?>
		<div class="gd-toolbar">
			<form method="get" class="gd-inline">
				<input type="hidden" name="page" value="<?php echo esc_attr( $this->page_slug() ); ?>" />
				<select name="event" aria-label="<?php esc_attr_e( 'Event type', 'ghost-dashboard' ); ?>">
					<option value=""><?php esc_html_e( 'All events', 'ghost-dashboard' ); ?></option>
					<?php foreach ( $events as $event ) : ?>
						<option value="<?php echo esc_attr( $event ); ?>" <?php selected( $args['event'], $event ); ?>><?php echo esc_html( str_replace( '_', ' ', $event ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="search" name="s" value="<?php echo esc_attr( $args['s'] ); ?>" placeholder="<?php esc_attr_e( 'User, IP or text…', 'ghost-dashboard' ); ?>" />
				<button class="button"><?php esc_html_e( 'Filter', 'ghost-dashboard' ); ?></button>
			</form>
			<span class="gd-toolbar__end">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gd-inline">
					<input type="hidden" name="action" value="gd_activity_export" />
					<input type="hidden" name="event" value="<?php echo esc_attr( $args['event'] ); ?>" />
					<input type="hidden" name="s" value="<?php echo esc_attr( $args['s'] ); ?>" />
					<?php wp_nonce_field( 'gd_activity_export' ); ?>
					<button class="button"><?php esc_html_e( 'Export CSV', 'ghost-dashboard' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gd-inline" data-gd-confirm="<?php esc_attr_e( 'Delete every entry in the activity log?', 'ghost-dashboard' ); ?>">
					<input type="hidden" name="action" value="gd_activity_clear" />
					<?php wp_nonce_field( 'gd_activity_clear' ); ?>
					<button class="button"><?php esc_html_e( 'Clear log', 'ghost-dashboard' ); ?></button>
				</form>
			</span>
		</div>

		<table class="widefat striped gd-table gd-log">
			<thead><tr>
				<th><?php esc_html_e( 'When', 'ghost-dashboard' ); ?></th>
				<th><?php esc_html_e( 'User', 'ghost-dashboard' ); ?></th>
				<th><?php esc_html_e( 'Event', 'ghost-dashboard' ); ?></th>
				<th><?php esc_html_e( 'Details', 'ghost-dashboard' ); ?></th>
				<th><?php esc_html_e( 'IP', 'ghost-dashboard' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="5" class="gd-empty"><?php esc_html_e( 'Nothing logged yet.', 'ghost-dashboard' ); ?></td></tr>
			<?php endif; ?>
			<?php
			foreach ( $rows as $row ) :
				$ts   = strtotime( $row->created . ' UTC' );
				$bad  = in_array( $row->event, array( 'login_failed', 'lockout', 'deleted', 'user_deleted', 'plugin_deleted' ), true );
				?>
				<tr>
					<td class="gd-nowrap" title="<?php echo esc_attr( wp_date( 'Y-m-d H:i:s', $ts ) ); ?>">
						<?php
						/* translators: %s human time difference */
						printf( esc_html__( '%s ago', 'ghost-dashboard' ), esc_html( human_time_diff( $ts ) ) );
						?>
					</td>
					<td><?php echo $row->user_login ? esc_html( $row->user_login ) : '<span class="gd-dim">—</span>'; ?></td>
					<td><span class="gd-chip <?php echo $bad ? 'is-bad' : ''; ?>"><?php echo esc_html( str_replace( '_', ' ', $row->event ) ); ?></span></td>
					<td><?php echo esc_html( $row->message ); ?></td>
					<td class="gd-nowrap gd-dim"><?php echo esc_html( $row->ip ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		GD_Admin::pagination( $total, self::PER_PAGE, $args['paged'] );
		?>
		<h2 class="gd-section"><?php esc_html_e( 'Settings', 'ghost-dashboard' ); ?></h2>
		<?php
		$this->render_settings_form();
		GD_Admin::page_close();
	}
}
