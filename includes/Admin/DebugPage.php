<?php
/**
 * Temporary Phase 1 page (Tools → Lab Reflist debug) that runs a live search and prints the
 * normalised records, so the data layer can be checked in a real WordPress. Removed in Phase 2.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Admin;

use LabReflist\Http\HttpError;
use LabReflist\Model\Record;
use LabReflist\Model\SearchOptions;
use LabReflist\Model\SearchResult;
use LabReflist\Sources\SourceError;
use LabReflist\Sources\SourceRegistry;

/**
 * Administrator-only debug screen.
 */
final class DebugPage {

	private const SLUG     = 'labrl-debug';
	private const NONCE    = 'labrl_debug_search';
	private const MAX      = 50;
	private const DEFAULTS = array(
		'europepmc' => 'AUTH:"Lochmuller H"',
		'pubmed'    => 'lochmuller h',
	);

	/**
	 * Hooks the menu item.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
	}

	/**
	 * Adds Tools → Lab Reflist debug.
	 */
	public function add_menu(): void {
		add_management_page(
			__( 'Lab Reflist debug', 'lab-reflist' ),
			__( 'Lab Reflist debug', 'lab-reflist' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Renders the form and, after a submit, the results.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'lab-reflist' ) );
		}

		$registry  = SourceRegistry::create( (string) get_option( 'admin_email' ) );
		$submitted = isset( $_POST['labrl_source'] );
		if ( $submitted ) {
			check_admin_referer( self::NONCE );
		}

		$source_id = $submitted ? sanitize_key( wp_unslash( $_POST['labrl_source'] ) ) : 'europepmc';
		$source    = $registry->get( $source_id );
		$query     = $submitted && isset( $_POST['labrl_query'] )
			? sanitize_textarea_field( wp_unslash( $_POST['labrl_query'] ) )
			: self::DEFAULTS['europepmc'];
		$options   = new SearchOptions(
			year_from: self::int_field( 'labrl_year_from' ),
			year_to: self::int_field( 'labrl_year_to' ),
			include_preprints: ! $submitted || ! empty( $_POST['labrl_preprints'] ),
			hide_published_preprints: ! $submitted || ! empty( $_POST['labrl_hide_published'] ),
			max_results: min( self::MAX, max( 1, self::int_field( 'labrl_max' ) ?? 11 ) ),
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Lab Reflist debug', 'lab-reflist' ); ?></h1>
			<p><?php esc_html_e( 'Temporary developer page: runs a live search and shows the normalised records. Nothing is saved.', 'lab-reflist' ); ?></p>
			<form method="post">
				<?php wp_nonce_field( self::NONCE ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="labrl_source"><?php esc_html_e( 'Source', 'lab-reflist' ); ?></label></th>
						<td>
							<select id="labrl_source" name="labrl_source">
								<?php foreach ( $registry->choices() as $id => $label ) : ?>
									<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $source->id(), $id ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description">
								<?php
								/* translators: 1: example Europe PMC query, 2: example PubMed query. */
								printf( esc_html__( 'Examples: %1$s (Europe PMC), %2$s (PubMed).', 'lab-reflist' ), '<code>' . esc_html( self::DEFAULTS['europepmc'] ) . '</code>', '<code>' . esc_html( self::DEFAULTS['pubmed'] ) . '</code>' );
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="labrl_query"><?php esc_html_e( 'Query', 'lab-reflist' ); ?></label></th>
						<td><textarea id="labrl_query" name="labrl_query" rows="3" class="large-text code"><?php echo esc_textarea( $query ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Years', 'lab-reflist' ); ?></th>
						<td>
							<label for="labrl_year_from"><?php esc_html_e( 'From', 'lab-reflist' ); ?></label>
							<input type="number" id="labrl_year_from" name="labrl_year_from" class="small-text" value="<?php echo esc_attr( (string) $options->year_from ); ?>">
							<label for="labrl_year_to"><?php esc_html_e( 'to', 'lab-reflist' ); ?></label>
							<input type="number" id="labrl_year_to" name="labrl_year_to" class="small-text" value="<?php echo esc_attr( (string) $options->year_to ); ?>">
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Preprints', 'lab-reflist' ); ?></th>
						<td>
							<label><input type="checkbox" name="labrl_preprints" value="1" <?php checked( $options->include_preprints ); ?>> <?php esc_html_e( 'Include preprints', 'lab-reflist' ); ?></label><br>
							<label><input type="checkbox" name="labrl_hide_published" value="1" <?php checked( $options->hide_published_preprints ); ?>> <?php esc_html_e( 'Hide preprints that have since been published', 'lab-reflist' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="labrl_max"><?php esc_html_e( 'Maximum results', 'lab-reflist' ); ?></label></th>
						<td><input type="number" id="labrl_max" name="labrl_max" min="1" max="<?php echo (int) self::MAX; ?>" class="small-text" value="<?php echo (int) $options->max_results; ?>"></td>
					</tr>
				</table>
				<?php submit_button( __( 'Run search', 'lab-reflist' ) ); ?>
			</form>
			<?php
			if ( $submitted ) {
				$started = microtime( true );
				try {
					$result = $source->search( $query, $options );
					$this->render_result( $result, $source->build_web_search_url( $result->query_sent ), microtime( true ) - $started );
				} catch ( HttpError | SourceError $e ) {
					echo '<div class="notice notice-error"><p>' . esc_html( $e->getMessage() ) . '</p></div>';
				}
			}
			?>
		</div>
		<?php
	}

	/**
	 * Prints the search result.
	 *
	 * @param SearchResult $result  Result.
	 * @param string       $web_url Link to the same search on the database website.
	 * @param float        $seconds Elapsed time.
	 */
	private function render_result( SearchResult $result, string $web_url, float $seconds ): void {
		?>
		<h2><?php esc_html_e( 'Result', 'lab-reflist' ); ?></h2>
		<p>
			<?php
			printf(
				/* translators: 1: number of records shown, 2: total hits, 3: seconds. */
				esc_html__( '%1$d records fetched of %2$d total hits, in %3$.1f s.', 'lab-reflist' ),
				count( $result->records ),
				(int) $result->total_hits,
				(float) $seconds
			);
			?>
			<a href="<?php echo esc_url( $web_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open this search on the database website', 'lab-reflist' ); ?></a>
		</p>
		<p><?php esc_html_e( 'Query sent:', 'lab-reflist' ); ?> <code><?php echo esc_html( $result->query_sent ); ?></code></p>
		<?php foreach ( $result->warnings as $warning ) : ?>
			<div class="notice notice-warning inline"><p><?php echo esc_html( $warning ); ?></p></div>
		<?php endforeach; ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'uid', 'lab-reflist' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Citation fields', 'lab-reflist' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Types / flags', 'lab-reflist' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Links', 'lab-reflist' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $result->records as $record ) : ?>
					<tr>
						<td><code><?php echo esc_html( $record->uid ); ?></code><br><?php echo esc_html( $record->pub_date ); ?></td>
						<td><?php $this->render_fields( $record ); ?></td>
						<td>
							<?php echo esc_html( implode( '; ', $record->pub_types ) ); ?>
							<?php if ( $record->is_preprint ) : ?>
								<br><strong><?php esc_html_e( 'Preprint', 'lab-reflist' ); ?></strong> <?php echo esc_html( $record->preprint_server ); ?>
								<?php echo '' !== $record->published_version_uid ? '→ ' . esc_html( $record->published_version_uid ) : ''; ?>
							<?php endif; ?>
						</td>
						<td>
							<?php foreach ( $record->urls() as $label => $url ) : ?>
								<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $label ); ?></a><br>
							<?php endforeach; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( array() !== $result->records ) : ?>
			<h3><?php esc_html_e( 'First record as stored', 'lab-reflist' ); ?></h3>
			<pre style="white-space:pre-wrap"><?php echo esc_html( (string) wp_json_encode( $result->records[0]->to_array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ); ?></pre>
			<?php
		endif;
	}

	/**
	 * Prints the fields of one record in a compact form.
	 *
	 * @param Record $record Record.
	 */
	private function render_fields( Record $record ): void {
		$authors = count( $record->authors ) > 6
			? implode( ', ', array_slice( $record->authors, 0, 6 ) ) . sprintf( ' … (+%d)', count( $record->authors ) - 6 )
			: $record->author_string();
		echo esc_html( $authors ) . '<br>';
		echo '<strong>' . esc_html( $record->title ) . '</strong><br>';
		echo '<em>' . esc_html( $record->journal_abbrev ) . '</em> ';
		echo esc_html( sprintf( 'year=%s vol=%s issue=%s pages=%s', (string) $record->year, $record->volume, $record->issue, $record->pages ) );
		echo '<br>' . esc_html( sprintf( 'doi=%s pmid=%s pmcid=%s', $record->doi, $record->pmid, $record->pmcid ) );
	}

	/**
	 * Reads an integer POST field (nonce already checked in render()).
	 *
	 * @param string $name Field name.
	 */
	private static function int_field( string $name ): ?int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in render() before use.
		$value = isset( $_POST[ $name ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) ) : '';
		return ctype_digit( $value ) ? (int) $value : null;
	}
}
