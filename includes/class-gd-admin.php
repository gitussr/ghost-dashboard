<?php
/**
 * Admin screens: the Ghost menu, the Modules & licence page, generic settings
 * saving, and small shared UI helpers.
 *
 * @package GhostDashboard
 */

defined( 'ABSPATH' ) || exit;

final class GD_Admin {

	const SLUG = 'ghost-dashboard';
	const CAP  = 'manage_options';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_gd_toggle', array( __CLASS__, 'handle_toggle' ) );
		add_action( 'admin_post_gd_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_gd_license', array( __CLASS__, 'handle_license' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( GHOST_DASHBOARD_FILE ), array( __CLASS__, 'plugin_links' ) );
	}

	private static function icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M10 2a6 6 0 0 0-6 6v9.2l2-1.4 2 1.4 2-1.4 2 1.4 2-1.4 2 1.4V8a6 6 0 0 0-6-6Zm-2.2 5a1.2 1.2 0 1 1 0 2.4 1.2 1.2 0 0 1 0-2.4Zm4.4 0a1.2 1.2 0 1 1 0 2.4 1.2 1.2 0 0 1 0-2.4Z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon.
	}

	public static function menu() {
		add_menu_page( __( 'Ghost', 'ghost-dashboard' ), __( 'Ghost', 'ghost-dashboard' ), self::CAP, self::SLUG, array( __CLASS__, 'render_modules' ), self::icon(), 3 );
		add_submenu_page( self::SLUG, __( 'Modules & licence', 'ghost-dashboard' ), __( 'Modules', 'ghost-dashboard' ), self::CAP, self::SLUG, array( __CLASS__, 'render_modules' ) );

		foreach ( GD_Modules::all() as $module ) {
			if ( $module->has_page() && GD_Modules::is_running( $module->id ) ) {
				add_submenu_page( self::SLUG, $module->title, $module->title, self::CAP, $module->page_slug(), array( $module, 'render_page' ) );
			}
		}
	}

	public static function is_ghost_screen() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return 0 === strpos( $page, 'ghost' );
	}

	public static function assets() {
		if ( ! self::is_ghost_screen() ) {
			return;
		}
		$url = plugin_dir_url( GHOST_DASHBOARD_FILE ) . 'assets/';
		wp_enqueue_style( 'ghost-dashboard-admin', $url . 'ghost-admin.css', array(), Ghost_Dashboard::VERSION );
		wp_enqueue_script( 'ghost-dashboard-admin', $url . 'ghost-admin.js', array(), Ghost_Dashboard::VERSION, true );
	}

	public static function plugin_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Modules', 'ghost-dashboard' ) . '</a>' );
		if ( ! GD_License::is_valid() ) {
			$links[] = '<a href="' . esc_url( GHOST_DASHBOARD_BUY_URL ) . '" target="_blank" rel="noopener" style="font-weight:600">' . esc_html__( 'Get Pro', 'ghost-dashboard' ) . '</a>';
		}
		return $links;
	}

	/* ------------------------------------------------------------ flash messages */

	public static function flash( $message, $type = 'success' ) {
		set_transient( 'gd_flash_' . get_current_user_id(), array( $message, $type ), 60 );
	}

	private static function show_flash() {
		$key   = 'gd_flash_' . get_current_user_id();
		$flash = get_transient( $key );
		if ( $flash ) {
			delete_transient( $key );
			printf( '<div class="notice notice-%1$s is-dismissible gd-notice"><p>%2$s</p></div>', esc_attr( $flash[1] ), wp_kses_post( $flash[0] ) );
		}
	}

	public static function back( $fallback = '' ) {
		$to = wp_get_referer();
		wp_safe_redirect( $to ? $to : ( $fallback ? $fallback : admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}

	public static function guard( $nonce_action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'ghost-dashboard' ), 403 );
		}
		check_admin_referer( $nonce_action );
	}

	/* ------------------------------------------------------------ page chrome */

	public static function page_open( $title, $desc = '', $module = null ) {
		?>
		<div class="wrap gd-page">
			<header class="gd-head">
				<p class="gd-eyebrow">ghost / <?php echo esc_html( $module ? $module->id : 'modules' ); ?></p>
				<h1><?php echo esc_html( $title ); ?></h1>
				<?php if ( $desc ) : ?>
					<p class="gd-lede"><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</header>
			<hr class="wp-header-end" />
			<?php
			self::show_flash();
			if ( GD_Modules::safe_mode() ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Safe mode is on (GHOST_DASHBOARD_SAFE_MODE in wp-config.php): no modules are running.', 'ghost-dashboard' ) . '</p></div>';
			}
	}

	public static function page_close() {
		echo '<footer class="gd-credit"><span class="gd-brand">Ghost Dashboard</span><span>' . esc_html__( 'by', 'ghost-dashboard' ) . ' <a href="https://chiranjitkarmakar.com" target="_blank" rel="noopener">Chiranjit Karmakar</a></span></footer></div>';
	}

	public static function pagination( $total, $per_page, $current ) {
		$pages = (int) ceil( $total / $per_page );
		echo '<div class="tablenav bottom"><div class="tablenav-pages"><span class="displaying-num">';
		/* translators: %s number of items */
		echo esc_html( sprintf( _n( '%s item', '%s items', $total, 'ghost-dashboard' ), number_format_i18n( $total ) ) );
		echo '</span>';
		if ( $pages > 1 ) {
			echo ' ' . wp_kses_post(
				paginate_links(
					array(
						'base'      => add_query_arg( 'paged', '%#%' ),
						'format'    => '',
						'current'   => $current,
						'total'     => $pages,
						'prev_text' => '‹',
						'next_text' => '›',
					)
				)
			);
		}
		echo '</div></div>';
	}

	public static function field( $option, $key, $field, $value ) {
		$id   = 'gd-' . $option . '-' . $key;
		$name = $option . '[' . $key . ']';
		$type = $field['type'];
		echo '<div class="gd-field gd-field--' . esc_attr( $type ) . '">';
		if ( 'checkbox' === $type ) {
			printf(
				'<label class="gd-switch" for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s /><span class="gd-switch__ui" aria-hidden="true"></span><span class="gd-field__label">%4$s</span></label>',
				esc_attr( $id ),
				esc_attr( $name ),
				checked( (bool) $value, true, false ),
				esc_html( $field['label'] )
			);
		} else {
			printf( '<label class="gd-field__label" for="%1$s">%2$s</label>', esc_attr( $id ), esc_html( $field['label'] ) );
			switch ( $type ) {
				case 'textarea':
					printf( '<textarea id="%1$s" name="%2$s" rows="4" class="large-text">%3$s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( (string) $value ) );
					break;
				case 'select':
					printf( '<select id="%1$s" name="%2$s">', esc_attr( $id ), esc_attr( $name ) );
					foreach ( $field['options'] as $opt => $label ) {
						printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $opt ), selected( $value, $opt, false ), esc_html( $label ) );
					}
					echo '</select>';
					break;
				case 'number':
					printf(
						'<input type="number" id="%1$s" name="%2$s" value="%3$s" class="small-text" %4$s %5$s />',
						esc_attr( $id ),
						esc_attr( $name ),
						esc_attr( (string) $value ),
						isset( $field['min'] ) ? 'min="' . esc_attr( $field['min'] ) . '"' : '',
						isset( $field['max'] ) ? 'max="' . esc_attr( $field['max'] ) . '"' : ''
					);
					break;
				case 'color':
					printf( '<input type="color" id="%1$s" name="%2$s" value="%3$s" />', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ? $value : '#1B7462' ) );
					break;
				case 'image':
					printf(
						'<span class="gd-image"><input type="url" id="%1$s" name="%2$s" value="%3$s" class="regular-text" placeholder="https://" /> <button type="button" class="button gd-media" data-target="%1$s">%4$s</button></span>',
						esc_attr( $id ),
						esc_attr( $name ),
						esc_attr( (string) $value ),
						esc_html__( 'Choose', 'ghost-dashboard' )
					);
					break;
				default:
					$prefix = isset( $field['prefix'] ) ? '<span class="gd-prefix">' . esc_html( $field['prefix'] ) . '</span>' : '';
					printf(
						'<span class="gd-input">%5$s<input type="%4$s" id="%1$s" name="%2$s" value="%3$s" class="regular-text" /></span>',
						esc_attr( $id ),
						esc_attr( $name ),
						esc_attr( (string) $value ),
						'url' === $type ? 'url' : 'text',
						$prefix // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
					);
			}
		}
		if ( ! empty( $field['desc'] ) ) {
			echo '<p class="description">' . wp_kses_post( $field['desc'] ) . '</p>';
		}
		echo '</div>';
	}

	/* ------------------------------------------------------------ handlers */

	public static function handle_toggle() {
		$id = isset( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		self::guard( 'gd_toggle_' . $id );
		$module = GD_Modules::get( $id );
		if ( ! $module ) {
			self::back();
		}
		$on = ! empty( $_POST['on'] );
		if ( $on && GD_Modules::is_locked( $id ) ) {
			self::flash( __( 'That module is part of Ghost Dashboard Pro. Activate a licence to switch it on.', 'ghost-dashboard' ), 'warning' );
			self::back();
		}
		GD_Modules::set_enabled( $id, $on );
		if ( $on && $module->has_page() ) {
			/* translators: %s module name */
			self::flash( sprintf( __( '%s is on. Review its settings below.', 'ghost-dashboard' ), $module->title ) );
			wp_safe_redirect( $module->page_url() );
			exit;
		}
		/* translators: %s module name */
		self::flash( sprintf( $on ? __( '%s is on.', 'ghost-dashboard' ) : __( '%s is off. Its settings are kept.', 'ghost-dashboard' ), $module->title ) );
		self::back();
	}

	public static function handle_save() {
		$id = isset( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		self::guard( 'gd_save_' . $id );
		$module = GD_Modules::get( $id );
		if ( ! $module || ! GD_Modules::is_running( $id ) ) {
			self::back();
		}
		$input = isset( $_POST[ $module->option_name() ] ) && is_array( $_POST[ $module->option_name() ] ) ? $_POST[ $module->option_name() ] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field by the schema.
		$clean = $module->validate( $module->sanitize( $input ) );
		if ( is_wp_error( $clean ) ) {
			self::flash( $clean->get_error_message(), 'error' );
			self::back();
		}
		update_option( $module->option_name(), $clean );
		/* translators: %s module name */
		do_action( 'ghost_dashboard_log', 'settings', sprintf( __( 'Saved %s settings', 'ghost-dashboard' ), $module->title ) );
		self::flash( __( 'Settings saved.', 'ghost-dashboard' ) );
		self::back();
	}

	public static function handle_license() {
		self::guard( 'gd_license' );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'activate' === $do ) {
			$key = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';
			$res = GD_License::activate( $key );
			if ( is_wp_error( $res ) ) {
				self::flash( $res->get_error_message(), 'error' );
			} else {
				self::flash( __( 'Pro is active. Premium modules are unlocked.', 'ghost-dashboard' ) );
				do_action( 'ghost_dashboard_log', 'license', __( 'Activated Pro licence', 'ghost-dashboard' ) );
			}
		} elseif ( 'deactivate' === $do ) {
			$res = GD_License::deactivate();
			if ( is_wp_error( $res ) ) {
				self::flash( $res->get_error_message(), 'error' );
			} else {
				self::flash( __( 'Licence removed from this site. Premium modules have stopped; their settings are kept.', 'ghost-dashboard' ) );
			}
		} elseif ( 'recheck' === $do ) {
			GD_License::validate();
			self::flash( __( 'Licence re-checked.', 'ghost-dashboard' ) );
		}
		self::back();
	}

	/* ------------------------------------------------------------ modules page */

	public static function render_modules() {
		self::page_open( __( 'Modules', 'ghost-dashboard' ), __( 'Switch on only what this site needs. Everything starts off, and switching a module off keeps its settings.', 'ghost-dashboard' ) );
		self::render_license_card();
		$pro = GD_License::is_valid();
		?>
		<div class="gd-grid">
			<?php
			foreach ( GD_Modules::all() as $module ) :
				$on     = GD_Modules::is_enabled( $module->id );
				$locked = GD_Modules::is_locked( $module->id );
				$state  = $locked ? 'locked' : ( $on ? 'on' : 'off' );
				?>
				<article class="gd-card is-<?php echo esc_attr( $state ); ?>">
					<header class="gd-card__head">
						<span class="dashicons <?php echo esc_attr( $module->icon ); ?>" aria-hidden="true"></span>
						<span class="gd-tag <?php echo $module->premium ? 'gd-tag--pro' : ''; ?>"><?php echo $module->premium ? 'PRO' : 'FREE'; ?></span>
					</header>
					<h2 class="gd-card__title"><?php echo esc_html( $module->title ); ?></h2>
					<p class="gd-card__desc"><?php echo esc_html( $module->desc ); ?></p>
					<footer class="gd-card__foot">
						<?php if ( $locked ) : ?>
							<span class="gd-state"><?php echo $on ? esc_html__( 'Paused · needs Pro', 'ghost-dashboard' ) : esc_html__( 'Locked', 'ghost-dashboard' ); ?></span>
							<a class="button" href="<?php echo esc_url( GHOST_DASHBOARD_BUY_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Unlock with Pro', 'ghost-dashboard' ); ?></a>
						<?php else : ?>
							<span class="gd-state"><?php echo $on ? esc_html__( 'On', 'ghost-dashboard' ) : esc_html__( 'Off', 'ghost-dashboard' ); ?></span>
							<span class="gd-card__btns">
								<?php if ( $on && $module->has_page() && ! GD_Modules::safe_mode() ) : ?>
									<a class="button" href="<?php echo esc_url( $module->page_url() ); ?>"><?php esc_html_e( 'Open', 'ghost-dashboard' ); ?></a>
								<?php endif; ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="gd_toggle" />
									<input type="hidden" name="module" value="<?php echo esc_attr( $module->id ); ?>" />
									<input type="hidden" name="on" value="<?php echo $on ? '' : '1'; ?>" />
									<?php wp_nonce_field( 'gd_toggle_' . $module->id ); ?>
									<button type="submit" class="button <?php echo $on ? '' : 'button-primary'; ?>"><?php echo $on ? esc_html__( 'Switch off', 'ghost-dashboard' ) : esc_html__( 'Switch on', 'ghost-dashboard' ); ?></button>
								</form>
							</span>
						<?php endif; ?>
					</footer>
				</article>
			<?php endforeach; ?>
		</div>
		<?php if ( ! $pro ) : ?>
			<p class="gd-note"><?php esc_html_e( 'Ghost Dashboard is GPL software. Pro licences unlock the premium modules on this site and fund their development and support.', 'ghost-dashboard' ); ?></p>
		<?php endif; ?>
		<?php
		self::page_close();
	}

	private static function render_license_card() {
		$d     = GD_License::data();
		$valid = GD_License::is_valid();
		?>
		<section class="gd-license <?php echo $valid ? 'is-pro' : ''; ?>">
			<div>
				<p class="gd-brand gd-brand--lg">Ghost Dashboard</p>
				<h2>
					<?php
					if ( GD_License::is_dev() ) {
						esc_html_e( 'Pro · developer mode', 'ghost-dashboard' );
					} elseif ( $valid ) {
						esc_html_e( 'Pro · active', 'ghost-dashboard' );
					} elseif ( $d['key'] ) {
						/* translators: %s licence status, e.g. expired */
						printf( esc_html__( 'Pro · %s', 'ghost-dashboard' ), esc_html( $d['status'] ? $d['status'] : 'inactive' ) );
					} else {
						esc_html_e( 'Free', 'ghost-dashboard' );
					}
					?>
				</h2>
				<?php if ( $valid && $d['key'] ) : ?>
					<p class="gd-meta">
						<?php echo esc_html( GD_License::masked_key() ); ?>
						<?php if ( $d['customer'] ) : ?> · <?php echo esc_html( $d['customer'] ); ?><?php endif; ?>
						<?php if ( $d['expires'] ) : ?> · <?php /* translators: %s date */ printf( esc_html__( 'renews %s', 'ghost-dashboard' ), esc_html( mysql2date( get_option( 'date_format' ), $d['expires'] ) ) ); ?><?php endif; ?>
					</p>
				<?php elseif ( ! $valid ) : ?>
					<p class="gd-meta"><?php esc_html_e( 'Unlock Security, Activity log, 404s & redirects and White label.', 'ghost-dashboard' ); ?></p>
				<?php endif; ?>
				<?php if ( $d['error'] ) : ?>
					<p class="gd-meta gd-meta--warn"><?php echo esc_html( $d['error'] ); ?></p>
				<?php endif; ?>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gd-license__form">
				<input type="hidden" name="action" value="gd_license" />
				<?php wp_nonce_field( 'gd_license' ); ?>
				<?php if ( $d['key'] ) : ?>
					<button type="submit" name="do" value="recheck" class="button"><?php esc_html_e( 'Re-check', 'ghost-dashboard' ); ?></button>
					<button type="submit" name="do" value="deactivate" class="button"><?php esc_html_e( 'Remove from this site', 'ghost-dashboard' ); ?></button>
				<?php elseif ( ! GD_License::is_dev() ) : ?>
					<label class="screen-reader-text" for="gd-license-key"><?php esc_html_e( 'Licence key', 'ghost-dashboard' ); ?></label>
					<input type="text" id="gd-license-key" name="license_key" class="regular-text" placeholder="XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX" autocomplete="off" spellcheck="false" />
					<button type="submit" name="do" value="activate" class="button button-primary"><?php esc_html_e( 'Activate', 'ghost-dashboard' ); ?></button>
					<a class="button" href="<?php echo esc_url( GHOST_DASHBOARD_BUY_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro ↗', 'ghost-dashboard' ); ?></a>
				<?php endif; ?>
			</form>
		</section>
		<?php
	}
}
