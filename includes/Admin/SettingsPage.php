<?php
/**
 * Reference Lists → Settings (Administrators only).
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Admin;

use LabReflist\Cache\HtmlCache;
use LabReflist\Cron\Runner;
use LabReflist\Model\ListSettings;
use LabReflist\Refresh\Refresher;
use LabReflist\Support\Options;

/**
 * Uses the Settings API: one option (labrl_settings), sanitised by Options::sanitize().
 */
final class SettingsPage {

	public const SLUG = 'labrl-settings';

	private const GROUP = 'labrl_settings_group';

	private const CLEAR_ACTION = 'labrl_clear_cache';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'register_setting' ) );
		add_action( 'admin_post_' . self::CLEAR_ACTION, array( self::class, 'clear_caches' ) );
		add_action( 'update_option_' . Options::OPTION, array( HtmlCache::class, 'flush_all' ) );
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

				<h2 id="labrl-shared-views"><?php esc_html_e( 'Shared views', 'lab-reflist' ); ?></h2>
				<p><?php esc_html_e( 'Views that every list can use, e.g. a short "Sidebar" view for each scientist\'s profile page: [lab_reflist list="smith-j" view="sidebar"]. Each list still uses its own highlighted names. If a list has its own view with the same slug, the list\'s view is used.', 'lab-reflist' ); ?></p>
				<div class="labrl-box">
					<?php
					$shared = Options::shared_views();
					foreach ( $shared as $i => $view ) :
						?>
						<details class="labrl-view">
							<summary><?php echo esc_html( (string) $view['name'] ); ?> <code><?php echo esc_html( 'view="' . (string) $view['slug'] . '"' ); ?></code></summary>
							<?php ListEditor::view_fields( Options::OPTION . '[shared_views][' . $i . ']', $view, 'labrl-sv' . $i, '', true ); ?>
						</details>
						<?php
					endforeach;
					if ( count( $shared ) < ListSettings::MAX_VIEWS ) :
						$fresh = array_merge(
							ListSettings::view_filter_defaults(),
							$o['display'],
							array(
								'name' => '',
								'slug' => '',
							)
						);
						?>
						<details class="labrl-view">
							<summary><?php esc_html_e( 'Add a shared view', 'lab-reflist' ); ?></summary>
							<?php ListEditor::view_fields( Options::OPTION . '[shared_views][new]', $fresh, 'labrl-svnew', '', false, __( 'Enter a name (e.g. "Sidebar") and click Save Changes to add this view. The slug is suggested from the name if left empty. The settings below start as a copy of the display defaults above.', 'lab-reflist' ) ); ?>
						</details>
					<?php endif; ?>
				</div>

				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Cached pages', 'lab-reflist' ); ?></h2>
			<?php if ( isset( $_GET['labrl_cleared'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only. ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'The cached list HTML was cleared. Lists are rebuilt from their stored results on the next page view.', 'lab-reflist' ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Lists are shown from a cached copy of their HTML. Clearing it is safe: it does not delete stored results or contact the databases.', 'lab-reflist' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::CLEAR_ACTION ); ?>">
				<?php wp_nonce_field( self::CLEAR_ACTION ); ?>
				<?php submit_button( __( 'Clear all caches', 'lab-reflist' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2><?php esc_html_e( 'Diagnostics', 'lab-reflist' ); ?></h2>
			<?php self::diagnostics(); ?>
		</div>
		<?php
	}

	/**
	 * Handles "Clear all caches".
	 */
	public static function clear_caches(): void {
		check_admin_referer( self::CLEAR_ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'lab-reflist' ), 403 );
		}
		HtmlCache::flush_all();
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . PostType::NAME . '&page=' . self::SLUG . '&labrl_cleared=1' ) );
		exit;
	}

	/**
	 * Small read-only diagnostics table.
	 */
	private static function diagnostics(): void {
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$when   = static fn( $time ): string => is_numeric( $time ) && $time > 0 ? (string) wp_date( $format, (int) $time ) : __( 'Never', 'lab-reflist' );

		$cron = ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON )
			? __( 'Disabled (DISABLE_WP_CRON). Lists refresh only if a server cron job calls wp-cron.php.', 'lab-reflist' )
			: __( 'Enabled', 'lab-reflist' );

		$rows = array(
			array( __( 'Plugin version', 'lab-reflist' ), LABRL_VERSION ),
			array( __( 'WordPress version', 'lab-reflist' ), get_bloginfo( 'version' ) ),
			array( __( 'PHP version', 'lab-reflist' ), PHP_VERSION ),
			array( __( 'WP-Cron', 'lab-reflist' ), $cron ),
			array( __( 'Last background check', 'lab-reflist' ), $when( get_option( Runner::LAST_RUN_OPTION ) ) ),
			array( __( 'Next background check', 'lab-reflist' ), $when( wp_next_scheduled( Runner::HOOK ) ) ),
			array( __( 'Contact email used', 'lab-reflist' ), Options::contact_email() ),
		);

		$sources = get_option( Refresher::SOURCE_STATUS_OPTION, array() );
		$labels  = array(
			'europepmc' => __( 'Europe PMC', 'lab-reflist' ),
			'pubmed'    => __( 'PubMed', 'lab-reflist' ),
		);
		foreach ( $labels as $id => $label ) {
			$entry = is_array( $sources ) && is_array( $sources[ $id ] ?? null ) ? $sources[ $id ] : array();
			/* translators: %s: database name. */
			$rows[] = array( sprintf( __( '%s: last successful request', 'lab-reflist' ), $label ), $when( $entry['last_ok'] ?? 0 ) );
			if ( isset( $entry['last_error'] ) ) {
				/* translators: %s: database name. */
				$rows[] = array( sprintf( __( '%s: last error', 'lab-reflist' ), $label ), $when( $entry['last_error_time'] ?? 0 ) . ': ' . (string) $entry['last_error'] );
			}
		}
		echo '<table class="widefat striped labrl-diagnostics"><tbody>';
		foreach ( $rows as $row ) {
			printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html( $row[0] ), esc_html( (string) $row[1] ) );
		}
		echo '</tbody></table>';
	}
}
