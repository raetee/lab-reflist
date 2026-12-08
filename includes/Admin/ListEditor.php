<?php
/**
 * The list edit screen: meta boxes, saving, slug handling and validation notices.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Admin;

use LabReflist\Activator;
use LabReflist\Cache\HtmlCache;
use LabReflist\Cron\Runner;
use LabReflist\Model\ListSettings;
use LabReflist\Model\SearchOptions;
use LabReflist\Refresh\Schedule;
use LabReflist\Storage\ResultStore;
use LabReflist\Support\Options;
use LabReflist\Support\PubTypes;

/**
 * All form fields are named labrl[...] (settings) or labrl_slug, and protected by one nonce.
 */
final class ListEditor {

	private const NONCE        = 'labrl_list_nonce';
	private const NONCE_ACTION = 'labrl_save_list';
	private const NOTICE_KEY   = 'labrl_notices_';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes_' . PostType::NAME, array( self::class, 'add_meta_boxes' ) );
		add_action( 'save_post_' . PostType::NAME, array( self::class, 'save' ) );
		add_filter( 'wp_insert_post_data', array( self::class, 'filter_slug' ), 10, 2 );
		add_action( 'admin_notices', array( self::class, 'show_notices' ) );
		add_filter( 'enter_title_here', array( self::class, 'title_placeholder' ), 10, 2 );
		add_filter( 'post_updated_messages', array( self::class, 'updated_messages' ) );
	}

	/**
	 * "Reference list updated." instead of "Post updated." (no "View post" link: lists have no page).
	 *
	 * @param mixed $messages Messages by post type.
	 * @return array<string, array<int, string>>
	 */
	public static function updated_messages( $messages ): array {
		$messages                   = is_array( $messages ) ? $messages : array();
		$updated                    = __( 'Reference list updated.', 'lab-reflist' );
		$messages[ PostType::NAME ] = array(
			0  => '',
			1  => $updated,
			4  => $updated,
			5  => __( 'Reference list restored from a revision.', 'lab-reflist' ),
			6  => __( 'Reference list published. It now appears wherever its shortcode is used.', 'lab-reflist' ),
			7  => __( 'Reference list saved.', 'lab-reflist' ),
			8  => __( 'Reference list submitted.', 'lab-reflist' ),
			9  => __( 'Reference list scheduled.', 'lab-reflist' ),
			10 => __( 'Reference list draft updated.', 'lab-reflist' ),
		);
		return $messages;
	}

	/**
	 * Placeholder for the title field.
	 *
	 * @param string   $text Default text.
	 * @param \WP_Post $post Post.
	 */
	public static function title_placeholder( $text, $post ): string {
		return PostType::NAME === $post->post_type ? __( 'List name, e.g. "Team publications"', 'lab-reflist' ) : (string) $text;
	}

	/**
	 * Adds the meta boxes.
	 */
	public static function add_meta_boxes(): void {
		$boxes = array(
			'labrl_identification' => array( __( 'Identification', 'lab-reflist' ), 'box_identification', 'normal' ),
			'labrl_query'          => array( __( 'Query', 'lab-reflist' ), 'box_query', 'normal' ),
			'labrl_preview'        => array( __( 'Test query', 'lab-reflist' ), 'box_preview', 'normal' ),
			'labrl_curation'       => array( __( 'Manual curation', 'lab-reflist' ), 'box_curation', 'normal' ),
			'labrl_display'        => array( __( 'Display', 'lab-reflist' ), 'box_display', 'normal' ),
			'labrl_refresh'        => array( __( 'Refresh', 'lab-reflist' ), 'box_refresh', 'side' ),
		);
		foreach ( $boxes as $id => $box ) {
			add_meta_box( $id, $box[0], array( self::class, $box[1] ), PostType::NAME, $box[2] );
		}
		remove_meta_box( 'slugdiv', PostType::NAME, 'normal' );
		remove_meta_box( 'authordiv', PostType::NAME, 'normal' );
	}

	/**
	 * Identification box: slug, shortcode and notes.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function box_identification( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE );
		$s    = PostType::settings( $post->ID );
		$slug = $post->post_name;
		?>
		<div class="labrl-field">
			<label for="labrl-slug"><?php esc_html_e( 'Slug', 'lab-reflist' ); ?></label>
			<input type="text" id="labrl-slug" name="labrl_slug" class="regular-text code" value="<?php echo esc_attr( $slug ); ?>"
				data-original="<?php echo esc_attr( 'publish' === $post->post_status ? $slug : '' ); ?>"
				pattern="[a-z0-9\-]+" aria-describedby="labrl-slug-help labrl-slug-warning" autocomplete="off">
			<p class="description" id="labrl-slug-help"><?php esc_html_e( 'Short name used in the shortcode: lower-case letters, digits and hyphens. Suggested from the title; must be unique.', 'lab-reflist' ); ?></p>
			<p class="labrl-warning" id="labrl-slug-warning" hidden><?php esc_html_e( 'This list is published. Pages that use the old slug will stop showing it until you update their shortcodes.', 'lab-reflist' ); ?></p>
		</div>
		<?php if ( '' !== $slug ) : ?>
			<div class="labrl-field">
				<span class="labrl-label"><?php esc_html_e( 'Shortcode', 'lab-reflist' ); ?></span>
				<?php ListTable::shortcode_html( $slug ); ?>
				<p class="description"><?php esc_html_e( 'Paste this into a page, post or page-builder text module.', 'lab-reflist' ); ?></p>
			</div>
		<?php endif; ?>
		<div class="labrl-field">
			<label for="labrl-notes"><?php esc_html_e( 'Internal notes', 'lab-reflist' ); ?></label>
			<textarea id="labrl-notes" name="labrl[notes]" rows="3" class="large-text" aria-describedby="labrl-notes-help"><?php echo esc_textarea( (string) $s->get( 'notes' ) ); ?></textarea>
			<p class="description" id="labrl-notes-help"><?php esc_html_e( 'For other editors only, never shown on the site (e.g. "Excludes the other J. Smith at Toronto").', 'lab-reflist' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Query box.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function box_query( \WP_Post $post ): void {
		$s = PostType::settings( $post->ID );
		?>
		<div class="labrl-field">
			<label for="labrl-source"><?php esc_html_e( 'Source', 'lab-reflist' ); ?></label>
			<select id="labrl-source" name="labrl[source]" aria-describedby="labrl-source-help">
				<option value="europepmc" <?php selected( $s->get( 'source' ), 'europepmc' ); ?>><?php esc_html_e( 'Europe PMC', 'lab-reflist' ); ?></option>
				<option value="pubmed" <?php selected( $s->get( 'source' ), 'pubmed' ); ?>><?php esc_html_e( 'PubMed', 'lab-reflist' ); ?></option>
			</select>
			<p class="description" id="labrl-source-help"><?php esc_html_e( 'The database to search. Europe PMC also includes preprints. Each has its own query syntax.', 'lab-reflist' ); ?></p>
		</div>
		<div class="labrl-field">
			<label for="labrl-query"><?php esc_html_e( 'Query', 'lab-reflist' ); ?></label>
			<textarea id="labrl-query" name="labrl[query]" rows="6" class="large-text code labrl-query" spellcheck="false" aria-describedby="labrl-query-help"><?php echo esc_textarea( (string) $s->get( 'query' ) ); ?></textarea>
			<p class="description" id="labrl-query-help">
				<?php esc_html_e( 'Stored exactly as typed. Do not add years or preprint filters here; use the options below.', 'lab-reflist' ); ?>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . PostType::NAME . '&page=' . HelpPage::SLUG ) ); ?>"><?php esc_html_e( 'Query examples and tips', 'lab-reflist' ); ?></a>
			</p>
		</div>
		<?php self::query_helper(); ?>
		<fieldset class="labrl-field">
			<legend><?php esc_html_e( 'Publication years (optional)', 'lab-reflist' ); ?></legend>
			<label for="labrl-year-from"><?php esc_html_e( 'From', 'lab-reflist' ); ?></label>
			<input type="number" id="labrl-year-from" name="labrl[year_from]" min="1800" max="2200" class="small-text" value="<?php echo esc_attr( (string) $s->get( 'year_from' ) ); ?>">
			<label for="labrl-year-to"><?php esc_html_e( 'To', 'lab-reflist' ); ?></label>
			<input type="number" id="labrl-year-to" name="labrl[year_to]" min="1800" max="2200" class="small-text" value="<?php echo esc_attr( (string) $s->get( 'year_to' ) ); ?>">
			<p class="description"><?php esc_html_e( 'Leave both empty for all years. The plugin adds the year filter in the right syntax for the source.', 'lab-reflist' ); ?></p>
		</fieldset>
		<fieldset class="labrl-field">
			<legend><?php esc_html_e( 'Preprints', 'lab-reflist' ); ?></legend>
			<?php
			self::checkbox( 'include_preprints', __( 'Include preprints', 'lab-reflist' ), (bool) $s->get( 'include_preprints' ) );
			self::checkbox( 'hide_published_preprints', __( 'Hide preprints that have since been published in a journal', 'lab-reflist' ), (bool) $s->get( 'hide_published_preprints' ) );
			?>
			<p class="description"><?php esc_html_e( 'Uses the databases\' links between a preprint and its journal version, plus a title match as a fallback.', 'lab-reflist' ); ?></p>
		</fieldset>
		<fieldset class="labrl-field">
			<legend><?php esc_html_e( 'Leave out these publication types', 'lab-reflist' ); ?></legend>
			<div class="labrl-columns">
				<?php
				$excluded = (array) $s->get( 'exclude_types' );
				foreach ( PubTypes::labels() as $group => $label ) {
					printf(
						'<label><input type="checkbox" name="labrl[exclude_types][]" value="%1$s" %2$s> %3$s</label>',
						esc_attr( $group ),
						checked( in_array( $group, $excluded, true ), true, false ),
						esc_html( $label )
					);
				}
				?>
			</div>
			<label for="labrl-types-other"><?php esc_html_e( 'Other types to leave out (comma-separated)', 'lab-reflist' ); ?></label>
			<input type="text" id="labrl-types-other" name="labrl[exclude_types_other]" class="regular-text" value="<?php echo esc_attr( (string) $s->get( 'exclude_types_other' ) ); ?>" aria-describedby="labrl-types-other-help">
			<p class="description" id="labrl-types-other-help"><?php esc_html_e( 'Exact publication type names as the database uses them, e.g. "Clinical Trial Protocol". "Always include" items are never left out.', 'lab-reflist' ); ?></p>
		</fieldset>
		<div class="labrl-field labrl-inline">
			<span>
				<label for="labrl-max"><?php esc_html_e( 'Maximum results', 'lab-reflist' ); ?></label>
				<input type="number" id="labrl-max" name="labrl[max_results]" min="1" max="<?php echo esc_attr( (string) Options::max_results_cap() ); ?>" class="small-text" value="<?php echo esc_attr( (string) $s->get( 'max_results' ) ); ?>">
			</span>
			<span>
				<label for="labrl-sort"><?php esc_html_e( 'Sort', 'lab-reflist' ); ?></label>
				<select id="labrl-sort" name="labrl[sort]">
					<option value="<?php echo esc_attr( SearchOptions::SORT_NEWEST ); ?>" <?php selected( $s->get( 'sort' ), SearchOptions::SORT_NEWEST ); ?>><?php esc_html_e( 'Publication date, newest first', 'lab-reflist' ); ?></option>
					<option value="<?php echo esc_attr( SearchOptions::SORT_OLDEST ); ?>" <?php selected( $s->get( 'sort' ), SearchOptions::SORT_OLDEST ); ?>><?php esc_html_e( 'Publication date, oldest first', 'lab-reflist' ); ?></option>
					<option value="<?php echo esc_attr( SearchOptions::SORT_ADDED ); ?>" <?php selected( $s->get( 'sort' ), SearchOptions::SORT_ADDED ); ?>><?php esc_html_e( 'Date added to the database, newest first', 'lab-reflist' ); ?></option>
				</select>
			</span>
			<?php /* translators: %s: maximum number of results allowed in Settings. */ ?>
			<p class="description"><?php echo esc_html( sprintf( __( 'Up to %s (set by an administrator in Settings).', 'lab-reflist' ), number_format_i18n( Options::max_results_cap() ) ) ); ?></p>
			<p class="description"><?php esc_html_e( 'The sort also decides which papers are kept when the database finds more than "Maximum results". With "Publication date, newest first" you keep the most recent papers. "Date added to the database" keeps the papers the database added most recently, which can include older papers and leave gaps in recent years.', 'lab-reflist' ); ?></p>
		</div>
		<?php
	}

	/**
	 * The collapsible "Build an author query" helper.
	 */
	private static function query_helper(): void {
		$fields = array(
			'surname'      => array( __( 'Surname', 'lab-reflist' ), 'text', __( 'e.g. Lochmüller', 'lab-reflist' ) ),
			'initials'     => array( __( 'Initials', 'lab-reflist' ), 'text', __( 'e.g. H', 'lab-reflist' ) ),
			'first_name'   => array( __( 'First name (optional)', 'lab-reflist' ), 'text', __( 'e.g. Hanns', 'lab-reflist' ) ),
			'variants'     => array( __( 'Other name forms (one per line)', 'lab-reflist' ), 'textarea', __( 'e.g. Lochmuller H', 'lab-reflist' ) ),
			'orcid'        => array( __( 'ORCID iD (optional)', 'lab-reflist' ), 'text', '0000-0002-1825-0097' ),
			'affiliations' => array( __( 'Affiliation keywords (one per line)', 'lab-reflist' ), 'textarea', __( 'e.g. Ottawa', 'lab-reflist' ) ),
			'topics'       => array( __( 'Topic keywords (one per line)', 'lab-reflist' ), 'textarea', __( 'e.g. muscular dystrophy', 'lab-reflist' ) ),
			'start_year'   => array( __( 'Start year (optional)', 'lab-reflist' ), 'number', '' ),
		);
		?>
		<details class="labrl-helper" id="labrl-helper">
			<summary><?php esc_html_e( 'Build an author query', 'lab-reflist' ); ?></summary>
			<p class="description"><?php esc_html_e( 'Fill in what you know. The helper suggests a query in the selected source\'s syntax: the ORCID iD, OR the name forms combined with any affiliation or topic keywords. You can edit it afterwards.', 'lab-reflist' ); ?></p>
			<div class="labrl-helper__grid">
				<?php foreach ( $fields as $key => $field ) : ?>
					<div class="labrl-field">
						<label for="labrl-qh-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field[0] ); ?></label>
						<?php if ( 'textarea' === $field[1] ) : ?>
							<textarea id="labrl-qh-<?php echo esc_attr( $key ); ?>" data-qh="<?php echo esc_attr( $key ); ?>" rows="2" class="large-text" placeholder="<?php echo esc_attr( $field[2] ); ?>"></textarea>
						<?php else : ?>
							<input type="<?php echo esc_attr( $field[1] ); ?>" id="labrl-qh-<?php echo esc_attr( $key ); ?>" data-qh="<?php echo esc_attr( $key ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $field[2] ); ?>">
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
			<p><button type="button" class="button" id="labrl-qh-build"><?php esc_html_e( 'Suggest a query', 'lab-reflist' ); ?></button></p>
			<div id="labrl-qh-result" hidden>
				<label for="labrl-qh-output"><?php esc_html_e( 'Suggested query', 'lab-reflist' ); ?></label>
				<textarea id="labrl-qh-output" rows="3" class="large-text code" readonly></textarea>
				<div id="labrl-qh-warnings" class="labrl-messages" role="status"></div>
				<p>
					<button type="button" class="button button-primary" id="labrl-qh-insert"><?php esc_html_e( 'Use this query', 'lab-reflist' ); ?></button>
				</p>
			</div>
		</details>
		<?php
	}

	/**
	 * Test query box.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function box_preview( \WP_Post $post ): void {
		?>
		<p class="description"><?php esc_html_e( 'Runs the query and settings on this screen, including unsaved changes, and shows the first 25 results. Nothing is saved.', 'lab-reflist' ); ?></p>
		<p>
			<button type="button" class="button button-secondary" id="labrl-test" data-post="<?php echo esc_attr( (string) $post->ID ); ?>"><?php esc_html_e( 'Test query', 'lab-reflist' ); ?></button>
			<span class="spinner" id="labrl-test-spinner"></span>
		</p>
		<div id="labrl-preview" class="labrl-preview" aria-live="polite"></div>
		<?php
	}

	/**
	 * Manual curation box.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function box_curation( \WP_Post $post ): void {
		$s = PostType::settings( $post->ID );
		?>
		<p class="description"><?php esc_html_e( 'One identifier per line: a PMID (12345678), PMCID (PMC1234567), DOI (10.1000/xyz) or Europe PMC preprint id (PPR123456). Add a comment after #, e.g. "12345678 # different J Smith".', 'lab-reflist' ); ?></p>
		<div class="labrl-columns-2">
			<div class="labrl-field">
				<label for="labrl-exclude"><?php esc_html_e( 'Always exclude', 'lab-reflist' ); ?></label>
				<textarea id="labrl-exclude" name="labrl[exclude_ids]" rows="8" class="large-text code" spellcheck="false" aria-describedby="labrl-exclude-help"><?php echo esc_textarea( (string) $s->get( 'exclude_ids' ) ); ?></textarea>
				<p class="description" id="labrl-exclude-help"><?php esc_html_e( 'Never shown, even if the query finds them. Use "Exclude" in the test results to add items here.', 'lab-reflist' ); ?></p>
			</div>
			<div class="labrl-field">
				<label for="labrl-include"><?php esc_html_e( 'Always include', 'lab-reflist' ); ?></label>
				<textarea id="labrl-include" name="labrl[include_ids]" rows="8" class="large-text code" spellcheck="false" aria-describedby="labrl-include-help"><?php echo esc_textarea( (string) $s->get( 'include_ids' ) ); ?></textarea>
				<p class="description" id="labrl-include-help"><?php esc_html_e( 'Fetched by identifier and added, even if the query misses them.', 'lab-reflist' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Display box.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function box_display( \WP_Post $post ): void {
		$s     = PostType::settings( $post->ID );
		$slug  = $post->post_name;
		$views = $s->views();
		?>
		<p class="description labrl-intro"><?php esc_html_e( 'How the list looks on your pages. The default view is used by the plain shortcode. Add more views for other pages, e.g. a short list for the home page: each view has its own shortcode, and all views share the same search results.', 'lab-reflist' ); ?></p>

		<h3 class="labrl-subhead"><?php esc_html_e( 'Default view', 'lab-reflist' ); ?></h3>
		<?php if ( '' !== $slug ) : ?>
			<div class="labrl-field">
				<span class="labrl-label"><?php esc_html_e( 'Shortcode', 'lab-reflist' ); ?></span>
				<?php ListTable::shortcode_html( $slug ); ?>
			</div>
		<?php endif; ?>
		<?php
		self::display_fields( 'labrl', $s->to_array(), 'labrl-d' );
		self::view_filter_fields( 'labrl', $s->to_array(), 'labrl-d' );
		?>

		<h3 class="labrl-subhead"><?php esc_html_e( 'Other views', 'lab-reflist' ); ?></h3>
		<?php if ( array() === $views ) : ?>
			<p class="description"><?php esc_html_e( 'No other views yet.', 'lab-reflist' ); ?></p>
		<?php endif; ?>
		<?php foreach ( $views as $i => $view ) : ?>
			<details class="labrl-view">
				<summary>
					<?php echo esc_html( (string) $view['name'] ); ?>
					<?php if ( '' !== $slug ) : ?>
						<code><?php echo esc_html( PostType::shortcode( $slug, (string) $view['slug'] ) ); ?></code>
					<?php endif; ?>
				</summary>
				<?php self::view_fields( 'labrl[views][' . $i . ']', $view, 'labrl-v' . $i, $slug, true ); ?>
			</details>
		<?php endforeach; ?>
		<?php if ( count( $views ) < ListSettings::MAX_VIEWS ) : ?>
			<details class="labrl-view">
				<summary><?php esc_html_e( 'Add a view', 'lab-reflist' ); ?></summary>
				<?php
				$fresh = array_merge(
					(array) $s->view( '' ),
					array(
						'name' => '',
						'slug' => '',
					)
				);

				self::view_fields( 'labrl[views][new]', $fresh, 'labrl-vnew', $slug, false );
				?>
			</details>
		<?php endif; ?>

		<h3 class="labrl-subhead"><?php esc_html_e( 'Shared views', 'lab-reflist' ); ?></h3>
		<?php self::shared_views_html( $slug, $views ); ?>

		<h3 class="labrl-subhead"><?php esc_html_e( 'Shared by all views', 'lab-reflist' ); ?></h3>
		<div class="labrl-field">
			<label for="labrl-highlight"><?php esc_html_e( 'Highlight author names (one per line)', 'lab-reflist' ); ?></label>
			<textarea id="labrl-highlight" name="labrl[highlight]" rows="3" class="regular-text" aria-describedby="labrl-highlight-help"><?php echo esc_textarea( (string) $s->get( 'highlight' ) ); ?></textarea>
			<p class="description" id="labrl-highlight-help"><?php esc_html_e( 'Shown in bold. Write names as they appear in citations, e.g. "Lochmüller H". Case and accents are ignored; "Lochmuller H" does not match "Lochmuller HM", so add each form you need.', 'lab-reflist' ); ?></p>
		</div>
		<div class="labrl-field">
			<label for="labrl-search-text"><?php esc_html_e( '"View full search" link text', 'lab-reflist' ); ?></label>
			<input type="text" id="labrl-search-text" name="labrl[search_link_text]" class="regular-text" value="<?php echo esc_attr( (string) $s->get( 'search_link_text' ) ); ?>" placeholder="<?php esc_attr_e( 'View all on Europe PMC', 'lab-reflist' ); ?>">
			<p class="description"><?php esc_html_e( 'Leave empty for "View all on Europe PMC" or "View all on PubMed", matching the source.', 'lab-reflist' ); ?></p>
		</div>
		<?php
	}

	/**
	 * "Stored results" text for the status panel. Says when the database found more papers than the
	 * list keeps, because then the oldest year shown (or, sorted by date added, any year) is incomplete.
	 *
	 * @param int $stored      Records stored.
	 * @param int $total_hits  Records the database found for the query.
	 * @param int $max_results The list's "Maximum results".
	 */
	public static function stored_text( int $stored, int $total_hits, int $max_results ): string {
		$text = number_format_i18n( $stored );
		if ( $total_hits > $max_results ) {
			$text .= ' ' . sprintf(
				/* translators: 1: maximum results, 2: number of papers the database found. */
				__( '(the first %1$s of %2$s found; raise "Maximum results" to keep more)', 'lab-reflist' ),
				number_format_i18n( $max_results ),
				number_format_i18n( $total_hits )
			);
		}
		return $text;
	}

	/**
	 * The shared views (set in Settings) that this list can use, with their shortcodes.
	 *
	 * @param string                           $slug  The list's slug ('' before the first save).
	 * @param array<int, array<string, mixed>> $views The list's own views.
	 */
	private static function shared_views_html( string $slug, array $views ): void {
		$shared   = Options::shared_views();
		$own      = array_column( $views, 'slug' );
		$settings = current_user_can( 'manage_options' ) ? admin_url( 'edit.php?post_type=' . PostType::NAME . '&page=' . SettingsPage::SLUG . '#labrl-shared-views' ) : '';
		if ( array() === $shared ) {
			echo '<p class="description">';
			esc_html_e( 'No shared views yet. Administrators can add views that every list can use in Reference Lists → Settings.', 'lab-reflist' );
			echo '</p>';
		}
		if ( array() !== $shared ) {
			echo '<p class="description">';
			esc_html_e( 'Set once in Reference Lists → Settings and available to every list. This list\'s highlighted names are used.', 'lab-reflist' );
			echo '</p><ul class="labrl-shared-views">';
			foreach ( $shared as $view ) {
				echo '<li><strong>' . esc_html( (string) $view['name'] ) . '</strong> ';
				if ( '' !== $slug ) {
					ListTable::shortcode_html( $slug, (string) $view['slug'] );
				}
				if ( in_array( $view['slug'], $own, true ) ) {
					echo ' <em>' . esc_html__( '(this list has its own view with this slug, which is used instead)', 'lab-reflist' ) . '</em>';
				}
				echo '</li>';
			}
			echo '</ul>';
		}
		if ( '' !== $settings ) {
			printf( '<p><a href="%1$s">%2$s</a></p>', esc_url( $settings ), esc_html__( 'Manage shared views in Settings', 'lab-reflist' ) );
		}
	}

	/**
	 * Fields of one named view: name, slug, display options, item cap and years, and (for an existing
	 * view) its shortcode and a delete checkbox.
	 *
	 * @param string               $name_prefix Form name prefix, e.g. "labrl[views][0]".
	 * @param array<string, mixed> $view        The view's values.
	 * @param string               $id_prefix   HTML id prefix.
	 * @param string               $list_slug   The list's slug ('' before the first save).
	 * @param bool                 $existing    Whether the view exists (else this is the "Add a view" form).
	 * @param string               $add_help    Help text for the "Add a view" form; '' for the list edit screen's text.
	 */
	public static function view_fields( string $name_prefix, array $view, string $id_prefix, string $list_slug, bool $existing, string $add_help = '' ): void {
		?>
		<div class="labrl-field labrl-inline">
			<span>
				<label for="<?php echo esc_attr( $id_prefix . '-name' ); ?>"><?php esc_html_e( 'View name', 'lab-reflist' ); ?></label>
				<input type="text" class="regular-text" maxlength="100" id="<?php echo esc_attr( $id_prefix . '-name' ); ?>" name="<?php echo esc_attr( $name_prefix . '[name]' ); ?>" value="<?php echo esc_attr( (string) $view['name'] ); ?>">
			</span>
			<span>
				<label for="<?php echo esc_attr( $id_prefix . '-slug' ); ?>"><?php esc_html_e( 'View slug', 'lab-reflist' ); ?></label>
				<input type="text" class="code" pattern="[a-z0-9\-]+" autocomplete="off" id="<?php echo esc_attr( $id_prefix . '-slug' ); ?>" name="<?php echo esc_attr( $name_prefix . '[slug]' ); ?>" value="<?php echo esc_attr( (string) $view['slug'] ); ?>">
			</span>
			<p class="description">
				<?php
				if ( $existing ) {
					esc_html_e( 'The slug is used in the shortcode. If you change it, pages using the old slug show the default view until you update them.', 'lab-reflist' );
				} elseif ( '' !== $add_help ) {
					echo esc_html( $add_help );
				} else {
					esc_html_e( 'Enter a name (e.g. "Home page") and click Update to add this view. The slug is suggested from the name if left empty. The settings below start as a copy of the default view.', 'lab-reflist' );
				}
				?>
			</p>
		</div>
		<?php if ( $existing && '' !== $list_slug ) : ?>
			<div class="labrl-field">
				<span class="labrl-label"><?php esc_html_e( 'Shortcode', 'lab-reflist' ); ?></span>
				<?php ListTable::shortcode_html( $list_slug, (string) $view['slug'] ); ?>
			</div>
		<?php endif; ?>
		<?php
		self::display_fields( $name_prefix, $view, $id_prefix );
		self::view_filter_fields( $name_prefix, $view, $id_prefix );
		if ( $existing ) {
			printf(
				'<p class="labrl-field"><label><input type="checkbox" name="%1$s" value="1"> %2$s</label></p>',
				esc_attr( $name_prefix . '[delete]' ),
				esc_html__( 'Delete this view when I click Update', 'lab-reflist' )
			);
		}
	}

	/**
	 * A view's item cap and year filter.
	 *
	 * @param string               $name_prefix Form name prefix.
	 * @param array<string, mixed> $values      Current values.
	 * @param string               $id_prefix   HTML id prefix.
	 */
	private static function view_filter_fields( string $name_prefix, array $values, string $id_prefix ): void {
		$fields = array(
			'limit'      => array( __( 'Show at most', 'lab-reflist' ), 0, 10000 ),
			'years_from' => array( __( 'Only show years from', 'lab-reflist' ), 1800, 2200 ),
			'years_to'   => array( __( 'Only show years up to', 'lab-reflist' ), 1800, 2200 ),
		);
		?>
		<div class="labrl-field labrl-inline">
			<?php foreach ( $fields as $key => $field ) : ?>
				<span>
					<label for="<?php echo esc_attr( $id_prefix . '-' . str_replace( '_', '-', $key ) ); ?>"><?php echo esc_html( $field[0] ); ?></label>
					<input type="number" class="small-text" min="<?php echo esc_attr( (string) $field[1] ); ?>" max="<?php echo esc_attr( (string) $field[2] ); ?>"
						id="<?php echo esc_attr( $id_prefix . '-' . str_replace( '_', '-', $key ) ); ?>" name="<?php echo esc_attr( $name_prefix . '[' . $key . ']' ); ?>"
						value="<?php echo esc_attr( (string) ( $values[ $key ] ?? '' ) ); ?>">
				</span>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( '"Show at most": 0 shows all stored results. The years only filter what this view shows; to change which papers are fetched, use the year range in the Query box.', 'lab-reflist' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Display fields shared by the edit screen and the global settings page.
	 *
	 * @param string               $name_prefix Form name prefix, e.g. "labrl" or "labrl_settings[display]".
	 * @param array<string, mixed> $values      Current values.
	 * @param string               $id_prefix   HTML id prefix.
	 */
	public static function display_fields( string $name_prefix, array $values, string $id_prefix ): void {
		$name = static fn( string $key ): string => $name_prefix . '[' . $key . ']';
		$id   = static fn( string $key ): string => $id_prefix . '-' . str_replace( '_', '-', $key );
		?>
		<div class="labrl-field labrl-inline">
			<span>
				<label for="<?php echo esc_attr( $id( 'authors_shown' ) ); ?>"><?php esc_html_e( 'Authors shown before "et al."', 'lab-reflist' ); ?></label>
				<input type="number" min="0" max="100" class="small-text" id="<?php echo esc_attr( $id( 'authors_shown' ) ); ?>" name="<?php echo esc_attr( $name( 'authors_shown' ) ); ?>" value="<?php echo esc_attr( (string) $values['authors_shown'] ); ?>">
			</span>
			<span>
				<label for="<?php echo esc_attr( $id( 'layout' ) ); ?>"><?php esc_html_e( 'Layout', 'lab-reflist' ); ?></label>
				<select id="<?php echo esc_attr( $id( 'layout' ) ); ?>" name="<?php echo esc_attr( $name( 'layout' ) ); ?>">
					<option value="ol" <?php selected( $values['layout'], 'ol' ); ?>><?php esc_html_e( 'Numbered list', 'lab-reflist' ); ?></option>
					<option value="ul" <?php selected( $values['layout'], 'ul' ); ?>><?php esc_html_e( 'Bulleted list', 'lab-reflist' ); ?></option>
					<option value="p" <?php selected( $values['layout'], 'p' ); ?>><?php esc_html_e( 'Paragraphs', 'lab-reflist' ); ?></option>
				</select>
			</span>
			<span>
				<label for="<?php echo esc_attr( $id( 'initial_show' ) ); ?>"><?php esc_html_e( 'Initially show', 'lab-reflist' ); ?></label>
				<input type="number" min="0" class="small-text" id="<?php echo esc_attr( $id( 'initial_show' ) ); ?>" name="<?php echo esc_attr( $name( 'initial_show' ) ); ?>" value="<?php echo esc_attr( (string) $values['initial_show'] ); ?>">
			</span>
			<span>
				<label for="<?php echo esc_attr( $id( 'heading_level' ) ); ?>"><?php esc_html_e( 'Year headings', 'lab-reflist' ); ?></label>
				<select id="<?php echo esc_attr( $id( 'heading_level' ) ); ?>" name="<?php echo esc_attr( $name( 'heading_level' ) ); ?>">
					<?php for ( $level = 2; $level <= 6; $level++ ) : ?>
						<?php /* translators: %d: HTML heading level, 2 to 6. */ ?>
						<option value="<?php echo esc_attr( (string) $level ); ?>" <?php selected( (int) ( $values['heading_level'] ?? 3 ), $level ); ?>><?php echo esc_html( sprintf( __( 'Heading %d', 'lab-reflist' ), $level ) ); ?></option>
					<?php endfor; ?>
				</select>
			</span>
			<p class="description"><?php esc_html_e( '"Authors shown": 0 shows all authors. "Initially show": the rest go behind a "Show all" toggle; 0 shows everything. "Year headings": pick one level below the heading above the list (for example Heading 3 under a Heading 2), so screen readers can navigate the page.', 'lab-reflist' ); ?></p>
		</div>
		<fieldset class="labrl-field">
			<legend><?php esc_html_e( 'Options', 'lab-reflist' ); ?></legend>
			<div class="labrl-columns">
				<?php
				$boxes = array(
					'group_by_year'  => __( 'Group under year headings', 'lab-reflist' ),
					'link_doi'       => __( 'DOI link', 'lab-reflist' ),
					'link_europepmc' => __( 'Europe PMC link', 'lab-reflist' ),
					'link_pubmed'    => __( 'PubMed link (when a PMID exists)', 'lab-reflist' ),
					'new_tab'        => __( 'Open links in a new tab', 'lab-reflist' ),
					'show_oa'        => __( 'Open-access badge', 'lab-reflist' ),
					'show_citations' => __( 'Citation count (Europe PMC only)', 'lab-reflist' ),
					'search_link'    => __( '"View full search" link under the list', 'lab-reflist' ),
				);
				foreach ( $boxes as $key => $label ) {
					printf(
						'<label><input type="checkbox" name="%1$s" value="1" %2$s> %3$s</label>',
						esc_attr( $name( $key ) ),
						checked( ! empty( $values[ $key ] ), true, false ),
						esc_html( $label )
					);
				}
				?>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * Refresh box: interval and status.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function box_refresh( \WP_Post $post ): void {
		$s       = PostType::settings( $post->ID );
		$default = (string) Options::get( 'default_refresh' );
		$labels  = self::interval_labels();
		?>
		<div class="labrl-field">
			<label for="labrl-refresh"><?php esc_html_e( 'Refresh interval', 'lab-reflist' ); ?></label>
			<select id="labrl-refresh" name="labrl[refresh]">
				<?php /* translators: %s: the site-wide default interval, e.g. "Daily". */ ?>
				<option value="inherit" <?php selected( $s->get( 'refresh' ), 'inherit' ); ?>><?php echo esc_html( sprintf( __( 'Site default (%s)', 'lab-reflist' ), $labels[ $default ] ?? $default ) ); ?></option>
				<?php foreach ( $labels as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $s->get( 'refresh' ), $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div id="labrl-status-panel">
			<?php echo self::status_panel_html( $post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built. ?>
		</div>
		<?php
		$is_new    = 'auto-draft' === $post->post_status;
		$saved_now = isset( $_GET['message'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only: set by WordPress after a save.
		$auto      = ! $is_new && $saved_now && '' !== trim( (string) $s->get( 'query' ) )
			&& Schedule::needs_refresh( ResultStore::meta( $post->ID ), $s->fetch_hash() );
		?>
		<p>
			<button type="button" class="button" id="labrl-refresh-now" data-post="<?php echo esc_attr( (string) $post->ID ); ?>" data-auto="<?php echo $auto ? '1' : ''; ?>" <?php disabled( $is_new ); ?>><?php esc_html_e( 'Refresh now', 'lab-reflist' ); ?></button>
			<span class="spinner" id="labrl-refresh-spinner"></span>
		</p>
		<div id="labrl-refresh-message" class="labrl-messages" role="status"></div>
		<?php if ( $is_new ) : ?>
			<p class="description"><?php esc_html_e( 'Save the list first. It is then fetched straight away.', 'lab-reflist' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Read-only status of the stored results, as escaped HTML.
	 *
	 * @param int $post_id Post id.
	 */
	public static function status_panel_html( int $post_id ): string {
		$meta   = ResultStore::meta( $post_id );
		$status = ResultStore::status( $post_id );
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$rows   = array();

		$rows[] = array(
			__( 'Last successful refresh', 'lab-reflist' ),
			isset( $meta['time'] ) ? esc_html( wp_date( $format, (int) $meta['time'] ) ) : esc_html__( 'Never', 'lab-reflist' ),
		);
		$rows[] = array(
			__( 'Stored results', 'lab-reflist' ),
			esc_html( ResultStore::has_results( $post_id ) ? self::stored_text( count( ResultStore::records( $post_id ) ), (int) ( $meta['total_hits'] ?? 0 ), (int) PostType::settings( $post_id )->get( 'max_results' ) ) : '—' ),
		);

		$next = Runner::next_refresh( $post_id );
		if ( null === $next ) {
			$next_text = __( 'None: only published lists are refreshed automatically.', 'lab-reflist' );
		} elseif ( $next <= time() ) {
			$next_text = __( 'Due now (within the next hour)', 'lab-reflist' );
		} else {
			$next_text = wp_date( $format, $next );
		}
		$rows[] = array( __( 'Next automatic refresh', 'lab-reflist' ), esc_html( (string) $next_text ) );

		if ( 'error' === ( $status['state'] ?? '' ) ) {
			/* translators: 1: date and time, 2: error message. */
			$error  = sprintf( __( '%1$s: %2$s', 'lab-reflist' ), wp_date( $format, (int) ( $status['time'] ?? 0 ) ), (string) ( $status['message'] ?? '' ) );
			$rows[] = array( __( 'Last attempt failed', 'lab-reflist' ), '<span class="labrl-error-text">' . esc_html( $error ) . '</span>' );
		}
		$warnings = array_filter( (array) ( $status['warnings'] ?? array() ), 'is_string' );
		if ( array() !== $warnings ) {
			$rows[] = array(
				__( 'Warnings', 'lab-reflist' ),
				'<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $warnings ) ) . '</li></ul>',
			);
		}

		$html = '<dl class="labrl-status">';
		foreach ( $rows as $row ) {
			$html .= '<dt>' . esc_html( $row[0] ) . '</dt><dd>' . $row[1] . '</dd>';
		}
		return $html . '</dl>';
	}

	/**
	 * Interval value => label.
	 *
	 * @return array<string, string>
	 */
	public static function interval_labels(): array {
		return array(
			'6h'     => __( 'Every 6 hours', 'lab-reflist' ),
			'12h'    => __( 'Every 12 hours', 'lab-reflist' ),
			'daily'  => __( 'Daily', 'lab-reflist' ),
			'weekly' => __( 'Weekly', 'lab-reflist' ),
		);
	}

	/**
	 * A labelled checkbox named labrl[$key].
	 *
	 * @param string $key     Setting key.
	 * @param string $label   Label.
	 * @param bool   $checked State.
	 */
	private static function checkbox( string $key, string $label, bool $checked ): void {
		printf(
			'<label class="labrl-check"><input type="checkbox" name="labrl[%1$s]" value="1" %2$s> %3$s</label>',
			esc_attr( $key ),
			checked( $checked, true, false ),
			esc_html( $label )
		);
	}

	/**
	 * Whether this request is a valid submission of our edit form.
	 */
	private static function is_our_submit(): bool {
		return isset( $_POST[ self::NONCE ] )
			&& false !== wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE_ACTION );
	}

	/**
	 * Sets post_name from the slug field (or the title), unique among lists, even for drafts.
	 * Records a notice when a published list's slug changes and pages still use the old one.
	 *
	 * @param array<string, mixed> $data    Slashed post data about to be saved.
	 * @param array<string, mixed> $postarr Raw input.
	 * @return array<string, mixed>
	 */
	public static function filter_slug( $data, $postarr ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in is_our_submit().
		if ( PostType::NAME !== ( $data['post_type'] ?? '' ) || ! self::is_our_submit() || ! isset( $_POST['labrl_slug'] ) ) {
			return $data;
		}
		$post_id = (int) ( $postarr['ID'] ?? 0 );
		$slug    = sanitize_title( sanitize_text_field( wp_unslash( $_POST['labrl_slug'] ) ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( '' === $slug ) {
			$slug = sanitize_title( wp_unslash( (string) ( $data['post_title'] ?? '' ) ) );
		}
		if ( '' === $slug ) {
			return $data;
		}
		$slug = wp_unique_post_slug( $slug, $post_id, 'publish', PostType::NAME, 0 );

		$old = $post_id > 0 ? get_post( $post_id ) : null;
		if ( $old instanceof \WP_Post && 'publish' === $old->post_status && '' !== $old->post_name && $old->post_name !== $slug ) {
			$uses = self::slug_uses( $old->post_name );
			if ( $uses > 0 ) {
				self::add_notice(
					$post_id,
					'warning',
					sprintf(
						/* translators: 1: old shortcode, 2: number of pages, 3: new shortcode. */
						_n(
							'The slug changed. %2$d page or post still contains %1$s; change it to %3$s.',
							'The slug changed. %2$d pages or posts still contain %1$s; change them to %3$s.',
							$uses,
							'lab-reflist'
						),
						PostType::shortcode( $old->post_name ),
						$uses,
						PostType::shortcode( $slug )
					)
				);
			}
		}
		$data['post_name'] = $slug;
		return $data;
	}

	/**
	 * Number of posts (any type except lists and revisions) whose content uses the shortcode for $slug.
	 *
	 * @param string $slug Slug.
	 */
	public static function slug_uses( string $slug ): int {
		$query   = new \WP_Query(
			array(
				's'                      => 'lab_reflist',
				'post_type'              => 'any',
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'         => 100,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		$pattern = '/\[lab_reflist\b[^\]]*\blist\s*=\s*["\']?' . preg_quote( $slug, '/' ) . '(?:["\'\s\]])/';
		$count   = 0;
		foreach ( $query->posts as $found ) {
			if ( $found instanceof \WP_Post && preg_match( $pattern, $found->post_content ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Saves the list settings.
	 *
	 * @param int $post_id Post id.
	 */
	public static function save( int $post_id ): void {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! self::is_our_submit() ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// The nonce was verified in is_our_submit(); values are sanitised by ListSettings.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$input    = isset( $_POST['labrl'] ) && is_array( $_POST['labrl'] ) ? wp_unslash( $_POST['labrl'] ) : array();
		$settings = ListSettings::from_input( $input, Options::max_results_cap() );
		update_post_meta( $post_id, ListSettings::META_KEY, $settings->to_array() );
		HtmlCache::flush_list( $post_id );

		// The edit screen starts the refresh straight after this save (admin.js). If that does not happen
		// or does not finish, this background refresh takes over (it skips itself if no longer needed).
		if ( '' !== trim( (string) $settings->get( 'query' ) ) && Schedule::needs_refresh( ResultStore::meta( $post_id ), $settings->fetch_hash() ) ) {
			Runner::schedule_single( $post_id, 3 * MINUTE_IN_SECONDS );
		}

		foreach ( $settings->errors() as $message ) {
			self::add_notice( $post_id, 'error', $message );
		}
		foreach ( $settings->warnings() as $message ) {
			self::add_notice( $post_id, 'warning', $message );
		}
		$requested = isset( $input['max_results'] ) && is_numeric( $input['max_results'] ) ? (int) $input['max_results'] : 0;
		if ( $requested > Options::max_results_cap() ) {
			self::add_notice(
				$post_id,
				'warning',
				/* translators: %s: maximum allowed. */
				sprintf( __( 'Maximum results was reduced to %s, the limit set in Settings.', 'lab-reflist' ), number_format_i18n( Options::max_results_cap() ) )
			);
		}
	}

	/**
	 * Queues a notice for the current user, shown on the next load of the edit screen.
	 *
	 * @param int    $post_id Post id.
	 * @param string $type    error|warning|info.
	 * @param string $message Plain-text message.
	 */
	private static function add_notice( int $post_id, string $type, string $message ): void {
		$key       = self::NOTICE_KEY . get_current_user_id() . '_' . $post_id;
		$notices   = get_transient( $key );
		$notices   = is_array( $notices ) ? $notices : array();
		$notices[] = array(
			'type'    => $type,
			'message' => $message,
		);
		set_transient( $key, $notices, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Prints queued notices on the list edit screen.
	 */
	public static function show_notices(): void {
		$screen = get_current_screen();
		if ( null === $screen || PostType::NAME !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( 0 === $post_id ) {
			return;
		}
		$key     = self::NOTICE_KEY . get_current_user_id() . '_' . $post_id;
		$notices = get_transient( $key );
		if ( ! is_array( $notices ) ) {
			return;
		}
		delete_transient( $key );
		foreach ( $notices as $notice ) {
			printf(
				'<div class="notice notice-%1$s"><p>%2$s</p></div>',
				esc_attr( in_array( $notice['type'] ?? '', array( 'error', 'warning', 'info' ), true ) ? $notice['type'] : 'info' ),
				esc_html( (string) ( $notice['message'] ?? '' ) )
			);
		}
	}
}
