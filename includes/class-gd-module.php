<?php
/**
 * Base class for a Ghost Dashboard feature module.
 *
 * A module declares its settings as a schema; the registry renders and saves the
 * form. Modules with their own screens (logs, tools) override render_page().
 *
 * @package GhostDashboard
 */

defined( 'ABSPATH' ) || exit;

abstract class GD_Module {

	/** @var string */
	public $id = '';
	/** @var string */
	public $title = '';
	/** @var string */
	public $desc = '';
	/** @var bool */
	public $premium = false;
	/** @var string Dashicon class. */
	public $icon = 'dashicons-admin-generic';

	/** Add the module's hooks. Only called when it is enabled (and licensed, if premium). */
	abstract public function boot();

	/** Settings schema: key => array( type, label, desc, default, options, min, max ). */
	public function fields() {
		return array();
	}

	/** Called when the module is switched on (create tables, schedule jobs …). */
	public function on_enable() {}

	/** Called when the module is switched off. Data is kept. */
	public function on_disable() {}

	/** Daily housekeeping (pruning) while enabled. */
	public function daily() {}

	/** Whether this module has its own admin screen. */
	public function has_page() {
		return (bool) $this->fields();
	}

	public function option_name() {
		return 'ghost_dashboard_' . $this->id;
	}

	public function settings() {
		$saved = get_option( $this->option_name(), array() );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array();
		foreach ( $this->fields() as $key => $field ) {
			$out[ $key ] = array_key_exists( $key, $saved ) ? $saved[ $key ] : ( isset( $field['default'] ) ? $field['default'] : '' );
		}
		return $out;
	}

	public function get( $key ) {
		$settings = $this->settings();
		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/** Clean submitted values against the schema. */
	public function sanitize( $input ) {
		$out = array();
		foreach ( $this->fields() as $key => $field ) {
			$raw = isset( $input[ $key ] ) ? wp_unslash( $input[ $key ] ) : null;
			switch ( $field['type'] ) {
				case 'checkbox':
					$out[ $key ] = ! empty( $raw );
					break;
				case 'number':
					$val = (int) $raw;
					if ( isset( $field['min'] ) ) {
						$val = max( (int) $field['min'], $val );
					}
					if ( isset( $field['max'] ) ) {
						$val = min( (int) $field['max'], $val );
					}
					$out[ $key ] = $val;
					break;
				case 'select':
					$out[ $key ] = isset( $field['options'][ $raw ] ) ? $raw : $field['default'];
					break;
				case 'textarea':
					$out[ $key ] = wp_kses_post( (string) $raw );
					break;
				case 'url':
				case 'image':
					$out[ $key ] = esc_url_raw( (string) $raw );
					break;
				case 'color':
					$out[ $key ] = sanitize_hex_color( (string) $raw ) ? sanitize_hex_color( (string) $raw ) : '';
					break;
				case 'slug':
					$out[ $key ] = sanitize_title( (string) $raw );
					break;
				default:
					$out[ $key ] = sanitize_text_field( (string) $raw );
			}
		}
		return $out;
	}

	/** Hook for extra validation; return a WP_Error to refuse the save. */
	public function validate( $clean ) {
		return $clean;
	}

	public function page_slug() {
		return 'ghost-' . $this->id;
	}

	public function page_url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . $this->page_slug() ) );
	}

	/** Default screen: the settings form. */
	public function render_page() {
		GD_Admin::page_open( $this->title, $this->desc, $this );
		$this->render_settings_form();
		GD_Admin::page_close();
	}

	public function render_settings_form() {
		$values = $this->settings();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gd-form">
			<input type="hidden" name="action" value="gd_save" />
			<input type="hidden" name="module" value="<?php echo esc_attr( $this->id ); ?>" />
			<?php wp_nonce_field( 'gd_save_' . $this->id ); ?>
			<div class="gd-fields">
				<?php
				foreach ( $this->fields() as $key => $field ) {
					GD_Admin::field( $this->option_name(), $key, $field, $values[ $key ] );
				}
				?>
			</div>
			<p class="gd-actions"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'ghost-dashboard' ); ?></button></p>
		</form>
		<?php
	}

	/** Visitor IP, as seen by this server (proxy headers are not trusted: they are trivially forged). */
	public static function ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}
}
