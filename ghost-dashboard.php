<?php
/**
 * Plugin Name:       Ghost Dashboard
 * Description:       A calm, pure-white reimagining of wp-admin — a floating dock instead of the left sidebar and a focused home screen — plus switchable modules: maintenance mode, cleanup & speed, a matching login screen, and Pro security, activity log, 404s & redirects and white label. WordPress core is never touched; add ?ghost=off to any admin URL for the classic look.
 * Version:           1.7.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Chiranjit Karmakar
 * Author URI:        https://chiranjitkarmakar.com
 * Plugin URI:        https://chiranjitkarmakar.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ghost-dashboard
 *
 * Copyright (C) 2026 Chiranjit Karmakar (https://chiranjitkarmakar.com).
 * All rights reserved except as granted by the license below.
 *
 * This program is free software; you can redistribute it and/or modify it
 * under the terms of the GNU General Public License as published by the
 * Free Software Foundation; either version 2 of the License, or (at your
 * option) any later version. It is distributed WITHOUT ANY WARRANTY; see
 * LICENSE.txt for details.
 */

defined( 'ABSPATH' ) || exit;

define( 'GHOST_DASHBOARD_FILE', __FILE__ );

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/class-gd-module.php';
require_once __DIR__ . '/includes/class-gd-license.php';
require_once __DIR__ . '/includes/class-gd-modules.php';
require_once __DIR__ . '/includes/class-gd-admin.php';

final class Ghost_Dashboard {

	const VERSION = '1.7.1';
	const META    = 'ghost_dashboard_classic';

	public static function init() {
		add_action( 'admin_head', array( __CLASS__, 'early_flag' ), 1 );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_notices', array( __CLASS__, 'hero' ), 1 );
		add_action( 'show_user_profile', array( __CLASS__, 'profile_field' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'profile_field' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'profile_save' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'profile_save' ) );
	}

	/**
	 * Whether the skin should run on this request. Anything unusual falls back to stock WordPress.
	 */
	public static function is_active() {
		if ( ( defined( 'IFRAME_REQUEST' ) && IFRAME_REQUEST ) || wp_doing_ajax() ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only escape hatch.
		if ( isset( $_GET['ghost'] ) && 'off' === $_GET['ghost'] ) {
			return false;
		}
		if ( get_user_meta( get_current_user_id(), self::META, true ) ) {
			return false;
		}
		global $pagenow;
		if ( 'site-editor.php' === $pagenow ) {
			return false;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			return false; // The block editor has its own full-screen chrome.
		}
		return true;
	}

	private static function is_dashboard() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && 'dashboard' === $screen->id;
	}

	/** Set the html classes before first paint, so the sidebar never flashes. */
	public static function early_flag() {
		if ( self::is_active() ) {
			echo "<script>document.documentElement.classList.add('gw','gw-nav');</script>\n";
		}
	}

	public static function body_class( $classes ) {
		if ( self::is_active() ) {
			$classes .= ' gw';
			if ( self::is_dashboard() ) {
				$classes .= ' gw-home';
			}
		}
		return $classes;
	}

	public static function enqueue() {
		if ( ! self::is_active() ) {
			return;
		}
		$url = plugin_dir_url( __FILE__ ) . 'assets/';
		wp_enqueue_style( 'ghost-dashboard', $url . 'ghost.css', array(), self::VERSION );
		wp_enqueue_script( 'ghost-dashboard', $url . 'ghost.js', array(), self::VERSION, true );
		wp_localize_script(
			'ghost-dashboard',
			'GhostDashboard',
			array(
				'i18n' => array(
					'nav'         => __( 'Admin navigation', 'ghost-dashboard' ),
					'search'      => __( 'Search admin', 'ghost-dashboard' ),
					'placeholder' => __( 'Jump to anything…', 'ghost-dashboard' ),
					'empty'       => __( 'Nothing matches that.', 'ghost-dashboard' ),
					'navigate'    => __( 'navigate', 'ghost-dashboard' ),
					'open'        => __( 'open', 'ghost-dashboard' ),
					'close'       => __( 'close', 'ghost-dashboard' ),
					'site'        => __( 'Site', 'ghost-dashboard' ),
					'account'     => __( 'Account', 'ghost-dashboard' ),
				),
			)
		);
	}

	/** A quiet greeting + numbers that matter, above the dashboard widgets. */
	public static function hero() {
		if ( ! self::is_active() || ! self::is_dashboard() ) {
			return;
		}

		$user  = wp_get_current_user();
		$name  = $user->first_name ? $user->first_name : $user->display_name;
		$hour  = (int) current_time( 'G' );
		$greet = $hour < 12 ? __( 'Good morning', 'ghost-dashboard' ) : ( $hour < 18 ? __( 'Good afternoon', 'ghost-dashboard' ) : __( 'Good evening', 'ghost-dashboard' ) );

		$stats = array();
		if ( current_user_can( 'edit_posts' ) ) {
			$posts   = wp_count_posts( 'post' );
			$stats[] = array( (int) $posts->publish, __( 'Published posts', 'ghost-dashboard' ), admin_url( 'edit.php?post_status=publish' ) );
			$stats[] = array( (int) $posts->draft, __( 'Drafts', 'ghost-dashboard' ), admin_url( 'edit.php?post_status=draft' ) );
		}
		if ( current_user_can( 'edit_pages' ) ) {
			$stats[] = array( (int) wp_count_posts( 'page' )->publish, __( 'Pages', 'ghost-dashboard' ), admin_url( 'edit.php?post_type=page' ) );
		}
		if ( current_user_can( 'moderate_comments' ) ) {
			$stats[] = array( (int) wp_count_comments()->moderated, __( 'Awaiting moderation', 'ghost-dashboard' ), admin_url( 'edit-comments.php?comment_status=moderated' ) );
		}
		if ( current_user_can( 'update_core' ) || current_user_can( 'update_plugins' ) || current_user_can( 'update_themes' ) ) {
			$updates = wp_get_update_data();
			$stats[] = array( (int) $updates['counts']['total'], __( 'Updates available', 'ghost-dashboard' ), admin_url( 'update-core.php' ) );
		}

		$actions = array();
		if ( current_user_can( 'edit_posts' ) ) {
			$actions[] = array( __( 'New post', 'ghost-dashboard' ), admin_url( 'post-new.php' ), true );
		}
		if ( current_user_can( 'edit_pages' ) ) {
			$actions[] = array( __( 'New page', 'ghost-dashboard' ), admin_url( 'post-new.php?post_type=page' ), false );
		}
		if ( current_user_can( 'upload_files' ) ) {
			$actions[] = array( __( 'Upload', 'ghost-dashboard' ), admin_url( 'media-new.php' ), false );
		}
		if ( current_user_can( 'edit_theme_options' ) ) {
			$design    = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ? admin_url( 'site-editor.php' ) : admin_url( 'customize.php' );
			$actions[] = array( __( 'Design', 'ghost-dashboard' ), $design, false );
		}
		?>
		<section class="gw-hero" aria-labelledby="gw-hero-title">
			<div class="gw-hero__top">
				<div>
					<p class="gw-hero__eyebrow"><?php echo esc_html( wp_date( 'l · F j' ) ); ?></p>
					<h1 id="gw-hero-title" class="gw-hero__title"><?php echo esc_html( $greet . ', ' . $name ); ?><span>.</span></h1>
					<p class="gw-hero__sub">
						<?php echo esc_html( get_bloginfo( 'name' ) ); ?>
						<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Visit site', 'ghost-dashboard' ); ?> <span aria-hidden="true">↗</span></a>
					</p>
				</div>
				<?php if ( $actions ) : ?>
					<div class="gw-hero__actions">
						<?php foreach ( $actions as $action ) : ?>
							<a class="gw-chip<?php echo $action[2] ? ' gw-chip--solid' : ''; ?>" href="<?php echo esc_url( $action[1] ); ?>"><?php echo esc_html( $action[0] ); ?></a>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
			<?php if ( $stats ) : ?>
				<ul class="gw-stats">
					<?php foreach ( $stats as $stat ) : ?>
						<li><a href="<?php echo esc_url( $stat[2] ); ?>"<?php echo $stat[0] ? '' : ' class="is-zero"'; ?>>
							<strong><?php echo esc_html( number_format_i18n( $stat[0] ) ); ?></strong>
							<span><?php echo esc_html( $stat[1] ); ?></span>
						</a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<?php
	}

	public static function profile_field( $user ) {
		?>
		<h2><?php esc_html_e( 'Ghost Dashboard', 'ghost-dashboard' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Admin layout', 'ghost-dashboard' ); ?></th>
				<td>
					<label for="ghost_dashboard_classic">
						<input type="checkbox" name="ghost_dashboard_classic" id="ghost_dashboard_classic" value="1" <?php checked( (bool) get_user_meta( $user->ID, self::META, true ) ); ?> />
						<?php esc_html_e( 'Use the classic WordPress admin (sidebar menu) instead of the Ghost dock', 'ghost-dashboard' ); ?>
					</label>
				</td>
			</tr>
		</table>
		<?php
	}

	public static function profile_save( $user_id ) {
		// Core has already verified the profile nonce before firing this hook.
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		if ( ! empty( $_POST['ghost_dashboard_classic'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			update_user_meta( $user_id, self::META, 1 );
		} else {
			delete_user_meta( $user_id, self::META );
		}
	}
}

Ghost_Dashboard::init();

add_action( 'plugins_loaded', array( 'GD_Modules', 'init' ), 1 );
if ( is_admin() ) {
	GD_Admin::init();
}
register_deactivation_hook( __FILE__, array( 'GD_Modules', 'deactivate_plugin' ) );
