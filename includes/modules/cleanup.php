<?php
/**
 * Cleanup & speed (free): database tidy-up, front-end weight trimming,
 * heartbeat control, revision limit and one-click duplicate.
 *
 * @package GhostDashboard
 */

defined( 'ABSPATH' ) || exit;

class GD_Cleanup extends GD_Module {

	public $id   = 'cleanup';
	public $icon = 'dashicons-performance';

	const BATCH = 500;

	public function __construct() {
		$this->title = __( 'Cleanup & speed', 'ghost-dashboard' );
		$this->desc  = __( 'Clear out revisions, spam and expired data, trim front-end bloat, calm the heartbeat and duplicate any post or page in one click.', 'ghost-dashboard' );
	}

	public function fields() {
		return array(
			'disable_emojis'  => array(
				'type'    => 'checkbox',
				'label'   => __( 'Remove the emoji script and styles (browsers show emoji natively)', 'ghost-dashboard' ),
				'default' => true,
			),
			'disable_embeds'  => array(
				'type'    => 'checkbox',
				'label'   => __( 'Remove the oEmbed discovery links and wp-embed script', 'ghost-dashboard' ),
				'default' => false,
			),
			'front_dashicons' => array(
				'type'    => 'checkbox',
				'label'   => __( 'Don’t load Dashicons on the front end for visitors (still loads if a theme or plugin needs it)', 'ghost-dashboard' ),
				'default' => true,
			),
			'heartbeat'       => array(
				'type'    => 'select',
				'label'   => __( 'Heartbeat', 'ghost-dashboard' ),
				'options' => array(
					'default' => __( 'WordPress default (every 15–60s)', 'ghost-dashboard' ),
					'slow'    => __( 'Slow: every 60s', 'ghost-dashboard' ),
					'nofront' => __( 'Slow, and off on the front end', 'ghost-dashboard' ),
				),
				'default' => 'slow',
				'desc'    => __( 'The heartbeat keeps edit locks and autosave alive. Slowing it cuts admin-ajax load on busy or cheap hosting.', 'ghost-dashboard' ),
			),
			'revisions'       => array(
				'type'    => 'number',
				'label'   => __( 'Revisions to keep per post (-1 = WordPress default, unlimited)', 'ghost-dashboard' ),
				'default' => 10,
				'min'     => -1,
				'max'     => 100,
			),
			'duplicate'       => array(
				'type'    => 'checkbox',
				'label'   => __( 'Add a “Duplicate” link to posts, pages and custom post types', 'ghost-dashboard' ),
				'default' => true,
			),
		);
	}

	public function boot() {
		if ( $this->get( 'disable_emojis' ) ) {
			add_action( 'init', array( $this, 'no_emojis' ) );
		}
		if ( $this->get( 'disable_embeds' ) ) {
			remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
			remove_action( 'wp_head', 'wp_oembed_add_host_js' );
			add_action(
				'wp_footer',
				static function () {
					wp_dequeue_script( 'wp-embed' );
				}
			);
		}
		if ( $this->get( 'front_dashicons' ) ) {
			add_action(
				'wp_enqueue_scripts',
				static function () {
					if ( ! is_user_logged_in() ) {
						wp_dequeue_style( 'dashicons' ); // Still printed if another style depends on it.
					}
				},
				100
			);
		}
		$heartbeat = $this->get( 'heartbeat' );
		if ( 'default' !== $heartbeat ) {
			add_filter(
				'heartbeat_settings',
				static function ( $settings ) {
					$settings['interval'] = 60;
					return $settings;
				}
			);
			if ( 'nofront' === $heartbeat ) {
				add_action(
					'wp_enqueue_scripts',
					static function () {
						wp_deregister_script( 'heartbeat' );
					},
					100
				);
			}
		}
		$keep = (int) $this->get( 'revisions' );
		if ( $keep >= 0 ) {
			add_filter(
				'wp_revisions_to_keep',
				static function () use ( $keep ) {
					return $keep;
				}
			);
		}
		if ( $this->get( 'duplicate' ) ) {
			add_filter( 'post_row_actions', array( $this, 'row_action' ), 10, 2 );
			add_filter( 'page_row_actions', array( $this, 'row_action' ), 10, 2 );
			add_action( 'admin_post_gd_duplicate', array( $this, 'duplicate' ) );
		}
		add_action( 'admin_post_gd_clean', array( $this, 'handle_clean' ) );
	}

	public function no_emojis() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter( 'emoji_svg_url', '__return_false' );
	}

	/* ------------------------------------------------------------ duplicate */

	public function row_action( $actions, $post ) {
		if ( current_user_can( 'edit_post', $post->ID ) && 'trash' !== $post->post_status ) {
			$url                    = wp_nonce_url( admin_url( 'admin-post.php?action=gd_duplicate&post=' . $post->ID ), 'gd_duplicate_' . $post->ID );
			$actions['gd_duplicate'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Duplicate', 'ghost-dashboard' ) . '</a>';
		}
		return $actions;
	}

	public function duplicate() {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'gd_duplicate_' . $id );
		$post = get_post( $id );
		if ( ! $post || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'You are not allowed to duplicate this item.', 'ghost-dashboard' ), 403 );
		}
		$type = get_post_type_object( $post->post_type );
		if ( ! $type || ! current_user_can( $type->cap->create_posts ) ) {
			wp_die( esc_html__( 'You are not allowed to create items of this type.', 'ghost-dashboard' ), 403 );
		}

		$new_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => $post->post_type,
					'post_status'    => 'draft',
					'post_author'    => get_current_user_id(),
					/* translators: %s original title */
					'post_title'     => sprintf( __( '%s (copy)', 'ghost-dashboard' ), $post->post_title ),
					'post_content'   => $post->post_content,
					'post_excerpt'   => $post->post_excerpt,
					'post_parent'    => $post->post_parent,
					'menu_order'     => $post->menu_order,
					'comment_status' => $post->comment_status,
					'ping_status'    => $post->ping_status,
					'post_password'  => $post->post_password,
				)
			),
			true
		);
		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ) );
		}

		foreach ( get_object_taxonomies( $post->post_type ) as $tax ) {
			$terms = wp_get_object_terms( $id, $tax, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) && $terms ) {
				wp_set_object_terms( $new_id, $terms, $tax );
			}
		}

		$skip = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date' );
		foreach ( get_post_meta( $id ) as $key => $values ) {
			if ( in_array( $key, $skip, true ) ) {
				continue;
			}
			foreach ( $values as $value ) {
				add_post_meta( $new_id, $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}

		/* translators: %s title */
		do_action( 'ghost_dashboard_log', 'post_duplicated', sprintf( __( 'Duplicated “%s”', 'ghost-dashboard' ), $post->post_title ), $post->post_type, $new_id );
		wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . $new_id ) );
		exit;
	}

	/* ------------------------------------------------------------ database cleanup */

	private function tasks() {
		global $wpdb;
		$day = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		return array(
			'revisions'   => array(
				__( 'Post revisions', 'ghost-dashboard' ),
				$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'revision' ),
				'post',
			),
			'autodrafts'  => array(
				__( 'Auto-drafts older than a day', 'ghost-dashboard' ),
				$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = %s AND post_date_gmt < %s", 'auto-draft', $day ),
				'post',
			),
			'trash'       => array(
				__( 'Posts & pages in the trash', 'ghost-dashboard' ),
				$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = %s", 'trash' ),
				'post',
			),
			'spam'        => array(
				__( 'Spam comments', 'ghost-dashboard' ),
				$wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved = %s", 'spam' ),
				'comment',
			),
			'trashcom'    => array(
				__( 'Comments in the trash', 'ghost-dashboard' ),
				$wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved = %s", 'trash' ),
				'comment',
			),
			'orphanmeta'  => array(
				__( 'Orphaned post meta', 'ghost-dashboard' ),
				"SELECT pm.meta_id FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL",
				'postmeta',
			),
			'transients'  => array(
				__( 'Expired transients', 'ghost-dashboard' ),
				$wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ),
				'transient',
			),
		);
	}

	private function count( $sql ) {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM (' . $sql . ') AS gd_count' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from prepared fragments above.
	}

	public function handle_clean() {
		GD_Admin::guard( 'gd_clean' );
		global $wpdb;
		$tasks = $this->tasks();
		$which = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
		$keys  = 'all' === $which ? array_keys( $tasks ) : ( isset( $tasks[ $which ] ) ? array( $which ) : array() );
		$done  = 0;

		foreach ( $keys as $key ) {
			list( , $sql, $kind ) = $tasks[ $key ];
			if ( 'transient' === $kind ) {
				$before = $this->count( $sql );
				delete_expired_transients( true );
				$done += $before;
				continue;
			}
			$ids = array_map( 'intval', $wpdb->get_col( $sql . ' LIMIT ' . self::BATCH ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			foreach ( $ids as $id ) {
				if ( 'post' === $kind ) {
					'revisions' === $key ? wp_delete_post_revision( $id ) : wp_delete_post( $id, true );
				} elseif ( 'comment' === $kind ) {
					wp_delete_comment( $id, true );
				} elseif ( 'postmeta' === $kind ) {
					$wpdb->delete( $wpdb->postmeta, array( 'meta_id' => $id ), array( '%d' ) );
				}
				++$done;
			}
		}
		if ( in_array( 'orphanmeta', $keys, true ) && function_exists( 'wp_cache_flush_group' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'post_meta' );
		}

		/* translators: %s number of items */
		$msg = sprintf( _n( 'Cleaned %s item.', 'Cleaned %s items.', $done, 'ghost-dashboard' ), number_format_i18n( $done ) );
		do_action( 'ghost_dashboard_log', 'cleanup', $msg );
		GD_Admin::flash( $msg );
		GD_Admin::back();
	}

	public function render_page() {
		GD_Admin::page_open( $this->title, $this->desc, $this );
		$total = 0;
		?>
		<h2 class="gd-section"><?php esc_html_e( 'Database', 'ghost-dashboard' ); ?></h2>
		<p class="gd-lede"><?php esc_html_e( 'Permanent: there is no undo. Take a backup first if you are unsure. Large sites are cleaned 500 items per click.', 'ghost-dashboard' ); ?></p>
		<table class="widefat striped gd-table">
			<thead><tr><th><?php esc_html_e( 'What', 'ghost-dashboard' ); ?></th><th class="num"><?php esc_html_e( 'Items', 'ghost-dashboard' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php
			foreach ( $this->tasks() as $key => $task ) :
				$n      = $this->count( $task[1] );
				$total += $n;
				?>
				<tr>
					<td><?php echo esc_html( $task[0] ); ?></td>
					<td class="num"><strong><?php echo esc_html( number_format_i18n( $n ) ); ?></strong></td>
					<td class="gd-row-act">
						<?php if ( $n ) : ?>
							<?php $this->clean_button( $key, __( 'Clean', 'ghost-dashboard' ) ); ?>
						<?php else : ?>
							<span class="gd-ok">✓ <?php esc_html_e( 'Clean', 'ghost-dashboard' ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $total ) : ?>
			<p class="gd-actions"><?php $this->clean_button( 'all', __( 'Clean everything', 'ghost-dashboard' ), true ); ?></p>
		<?php endif; ?>

		<h2 class="gd-section"><?php esc_html_e( 'Speed', 'ghost-dashboard' ); ?></h2>
		<?php
		$this->render_settings_form();
		GD_Admin::page_close();
	}

	private function clean_button( $task, $label, $primary = false ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gd-inline">
			<input type="hidden" name="action" value="gd_clean" />
			<input type="hidden" name="task" value="<?php echo esc_attr( $task ); ?>" />
			<?php wp_nonce_field( 'gd_clean' ); ?>
			<button type="submit" class="button <?php echo $primary ? 'button-primary' : ''; ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}
}
