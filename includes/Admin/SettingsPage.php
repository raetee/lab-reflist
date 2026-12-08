<?php
/**
 * Reference Lists → Settings (Administrators only).
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Admin;

use LabReflist\Support\Options;

/**
 * Uses the Settings API: one option (labrl_settings), sanitised by Options::sanitize().
 */
final class SettingsPage {

	public const SLUG = 'labrl-settings';

	private const GROUP = 'labrl_settings_group';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'register_setting' ) );
	}

	/**
	 * Registers the option.
	 */
	public static function register_setting(): void {
		register_setting(
			self::GROUP,
			Options::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Options::class, 'sanitize' ),
				'default'           => Options::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Adds the submenu page.
	 */
	public static function add_menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostType::NAME,
			__( 'Reference Lists Settings', 'lab-reflist' ),
			__( 'Settings', 'lab-reflist' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Renders the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'lab-reflist' ) );
		}
		$o    = Options::all();
		$name = static fn( string $key ): string => Options::OPTION . '[' . $key . ']';
		$key  = (string) $o['ncbi_api_key'];
		?>
		<div class="wrap labrl-settings">
			<h1><?php esc_html_e( 'Reference Lists Settings', 'lab-reflist' ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<h2><?php esc_html_e( 'Connection to the databases', 'lab-reflist' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="labrl-email"><?php esc_html_e( 'Contact email', 'lab-reflist' ); ?></label></th>
						<td>
							<input type="email" id="labrl-email" class="regular-text" name="<?php echo esc_attr( $name( 'contact_email' ) ); ?>" value="<?php echo esc_attr( (string) $o['contact_email'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>" aria-describedby="labrl-email-help">
							<p class="description" id="labrl-email-help"><?php esc_html_e( 'Sent with each request so the database operators can contact you about a problem. Empty means the site admin email.', 'lab-reflist' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="labrl-api-key"><?php esc_html_e( 'NCBI API key (optional)', 'lab-reflist' ); ?></label></th>
						<td>
							<input type="password" id="labrl-api-key" class="regular-text" name="<?php echo esc_attr( $name( 'ncbi_api_key' ) ); ?>" value="" autocomplete="off" aria-describedby="labrl-api-key-help">
							<p class="description" id="labrl-api-key-help">
								<?php
								if ( '' !== $key ) {
									/* translators: %s: last four characters of the saved key. */
									echo esc_html( sprintf( __( 'A key is saved (ending in %s). Leave the field empty to keep it.', 'lab-reflist' ), substr( $key, -4 ) ) ) . ' ';
								}
								esc_html_e( 'Lets PubMed lists refresh faster (10 instead of 3 requests per second). Get one free from your NCBI account settings.', 'lab-reflist' );
								?>
							</p>
							<?php if ( '' !== $key ) : ?>
								<label><input type="checkbox" name="<?php echo esc_attr( $name( 'ncbi_api_key_clear' ) ); ?>" value="1"> <?php esc_html_e( 'Remove the saved key', 'lab-reflist' ); ?></label>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="labrl-timeout"><?php esc_html_e( 'Request timeout (seconds)', 'lab-reflist' ); ?></label></th>
						<td>
							<input type="number" id="labrl-timeout" class="small-text" min="5" max="120" name="<?php echo esc_attr( $name( 'http_timeout' ) ); ?>" value="<?php echo esc_attr( (string) $o['http_timeout'] ); ?>">
							<p class="description"><?php esc_html_e( 'How long to wait for a database to answer. Europe PMC can take 20 seconds or more for large lists.', 'lab-reflist' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Lists', 'lab-reflist' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="labrl-default-refresh"><?php esc_html_e( 'Default refresh interval', 'lab-reflist' ); ?></label></th>
						<td>
							<select id="labrl-default-refresh" name="<?php echo esc_attr( $name( 'default_refresh' ) ); ?>">
								<?php foreach ( ListEditor::interval_labels() as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $o['default_refresh'], $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="labrl-cap"><?php esc_html_e( 'Maximum results per list', 'lab-reflist' ); ?></label></th>
						<td>
							<input type="number" id="labrl-cap" class="small-text" min="1" max="<?php echo esc_attr( (string) Options::HARD_MAX ); ?>" name="<?php echo esc_attr( $name( 'max_results_cap' ) ); ?>" value="<?php echo esc_attr( (string) $o['max_results_cap'] ); ?>">
							<p class="description"><?php esc_html_e( 'Upper limit for every list\'s "Maximum results" (at most 9,999).', 'lab-reflist' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Stylesheet', 'lab-reflist' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $name( 'load_css' ) ); ?>" value="1" <?php checked( ! empty( $o['load_css'] ) ); ?>> <?php esc_html_e( 'Load the plugin\'s small default stylesheet on pages that show a list', 'lab-reflist' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall', 'lab-reflist' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name( 'delete_on_uninstall' ) ); ?>" value="1" <?php checked( ! empty( $o['delete_on_uninstall'] ) ); ?>> <?php esc_html_e( 'Delete all lists and settings when the plugin is deleted', 'lab-reflist' ); ?></label>
							<p class="description"><?php esc_html_e( 'Off by default, so your lists survive a reinstall.', 'lab-reflist' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Display defaults for new lists', 'lab-reflist' ); ?></h2>
				<p><?php esc_html_e( 'New lists start with these display options. Existing lists keep their own.', 'lab-reflist' ); ?></p>
				<div class="labrl-box">
					<?php ListEditor::display_fields( Options::OPTION . '[display]', $o['display'], 'labrl-s' ); ?>
				</div>

				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Diagnostics', 'lab-reflist' ); ?></h2>
			<?php self::diagnostics(); ?>
		</div>
		<?php
	}

	/**
	 * Small read-only diagnostics table.
	 */
	private static function diagnostics(): void {
		$cron = ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON )
			? __( 'Disabled (DISABLE_WP_CRON). Lists refresh only if a server cron job calls wp-cron.php.', 'lab-reflist' )
			: __( 'Enabled', 'lab-reflist' );
		$rows = array(
			array( __( 'Plugin version', 'lab-reflist' ), LABRL_VERSION ),
			array( __( 'WordPress version', 'lab-reflist' ), get_bloginfo( 'version' ) ),
			array( __( 'PHP version', 'lab-reflist' ), PHP_VERSION ),
			array( __( 'WP-Cron', 'lab-reflist' ), $cron ),
			array( __( 'Contact email used', 'lab-reflist' ), Options::contact_email() ),
		);
		echo '<table class="widefat striped labrl-diagnostics"><tbody>';
		foreach ( $rows as $row ) {
			printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html( $row[0] ), esc_html( (string) $row[1] ) );
		}
		echo '</tbody></table>';
	}
}
