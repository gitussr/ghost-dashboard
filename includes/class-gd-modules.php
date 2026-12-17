<?php
/**
 * Module registry: which modules exist, which are on, and booting them.
 *
 * Safety: every module starts switched off. define( 'GHOST_DASHBOARD_SAFE_MODE', true )
 * in wp-config.php stops all modules from loading (the dashboard skin keeps working),
 * which is the way back in if a setting ever locks you out.
 *
 * @package GhostDashboard
 */

defined( 'ABSPATH' ) || exit;

final class GD_Modules {

	const OPTION = 'ghost_dashboard_modules';
	const CRON   = 'ghost_dashboard_daily';

	/** @var GD_Module[] */
	private static $modules = array();

	public static function init() {
		$dir = __DIR__ . '/modules/';
		$map = array(
			'maintenance' => 'GD_Maintenance',
			'cleanup'     => 'GD_Cleanup',
			'login'       => 'GD_Login_Skin',
			'security'    => 'GD_Security',
			'activity'    => 'GD_Activity',
			'redirects'   => 'GD_Redirects',
			'whitelabel'  => 'GD_White_Label',
		);
		foreach ( $map as $file => $class ) {
			require_once $dir . $file . '.php';
			$module                        = new $class();
			self::$modules[ $module->id ] = $module;
		}

		if ( ! self::safe_mode() ) {
			foreach ( self::$modules as $module ) {
				if ( self::is_running( $module->id ) ) {
					$module->boot();
				}
			}
		}

		add_action( self::CRON, array( __CLASS__, 'daily' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	public static function safe_mode() {
		return defined( 'GHOST_DASHBOARD_SAFE_MODE' ) && GHOST_DASHBOARD_SAFE_MODE;
	}

	/** @return GD_Module[] */
	public static function all() {
		return self::$modules;
	}

	/** @return GD_Module|null */
	public static function get( $id ) {
		return isset( self::$modules[ $id ] ) ? self::$modules[ $id ] : null;
	}

	public static function enabled_ids() {
		$ids = get_option( self::OPTION, array() );
		return is_array( $ids ) ? $ids : array();
	}

	public static function is_enabled( $id ) {
		return in_array( $id, self::enabled_ids(), true );
	}

	public static function is_locked( $id ) {
		$module = self::get( $id );
		return $module && $module->premium && ! GD_License::is_valid();
	}

	/** Switched on, licensed if it needs to be, and not in safe mode. */
	public static function is_running( $id ) {
		return ! self::safe_mode() && self::is_enabled( $id ) && ! self::is_locked( $id );
	}

	public static function set_enabled( $id, $on ) {
		$module = self::get( $id );
		if ( ! $module ) {
			return;
		}
		$ids = array_diff( self::enabled_ids(), array( $id ) );
		if ( $on ) {
			$ids[] = $id;
			$module->on_enable();
		} else {
			$module->on_disable();
		}
		update_option( self::OPTION, array_values( $ids ) );
		do_action( 'ghost_dashboard_log', 'module', sprintf( /* translators: %s module name */ $on ? __( 'Switched on module “%s”', 'ghost-dashboard' ) : __( 'Switched off module “%s”', 'ghost-dashboard' ), $module->title ) );
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	public static function daily() {
		GD_License::validate();
		foreach ( self::$modules as $module ) {
			if ( self::is_running( $module->id ) ) {
				$module->daily();
			}
		}
	}

	public static function deactivate_plugin() {
		wp_clear_scheduled_hook( self::CRON );
	}
}
