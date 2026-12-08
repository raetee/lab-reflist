<?php
/**
 * Turns a list's stored results into HTML, through an overridable template, with caching.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Render;

use LabReflist\Activator;
use LabReflist\Admin\PostType;
use LabReflist\Cache\HtmlCache;
use LabReflist\Cron\Runner;
use LabReflist\Model\ListSettings;
use LabReflist\Model\Record;
use LabReflist\Model\SearchOptions;
use LabReflist\Storage\ResultStore;
use LabReflist\Support\Options;

/**
 * Never makes an external request: it reads only the stored results. A list without results renders
 * nothing for visitors, a short notice for list editors, and schedules a background refresh.
 *
 * Filters:
 * - labrl_record (Record $record, WP_Post $list): change a record before it is formatted;
 * - labrl_reference_html (string $html, Record $record, WP_Post $list): change one reference's HTML.
 */
final class Renderer {

	public const STYLE = 'labrl-frontend';

	/**
	 * Registers the front-end stylesheet (enqueued only when a list is shown).
	 */
	public static function register_style(): void {
		wp_register_style( self::STYLE, plugin_dir_url( LABRL_FILE ) . 'assets/css/frontend.css', array(), LABRL_VERSION );
	}

	/**
	 * Display options for one view of a list: its own view, else a shared view, else the default view.
	 *
	 * @param ListSettings                     $settings List settings.
	 * @param string                           $view     View slug; '' for the default view.
	 * @param array<int, array<string, mixed>> $shared   Shared views (Options::shared_views()).
	 * @return array<string, mixed>
	 */
	public static function display_options( ListSettings $settings, string $view = '', array $shared = array() ): array {
		$values  = $settings->resolve_view( $view, $shared ) ?? (array) $settings->view( '' );
		$display = array_intersect_key( $values, ListSettings::display_defaults() );
		$from    = $values['years_from'];
		$to      = $values['years_to'];

		$display['search_link_text'] = (string) $settings->get( 'search_link_text' );
		$display['highlight']        = $settings->highlight_names();
		$display['limit']            = (int) $values['limit'];
		$display['years']            = null === $from && null === $to ? null : array( (int) ( $from ?? 0 ), (int) ( $to ?? 9999 ) );

		return $display;
	}

	/**
	 * HTML for a list.
	 *
	 * @param \WP_Post $list_post List post.
	 * @param string   $view      View slug; '' for the default view.
	 */
	public static function render( \WP_Post $list_post, string $view = '' ): string {
		if ( ! ResultStore::has_results( $list_post->ID ) ) {
			Runner::schedule_single( $list_post->ID );
			if ( current_user_can( Activator::CAP ) ) {
				return '<p class="labrl-notice">' . esc_html__( 'This reference list has not been fetched yet. A refresh has been scheduled; reload the page in a minute or two. (Only list editors see this message.)', 'lab-reflist' ) . '</p>';
			}
			return '<!-- lab-reflist: no results yet -->';
		}

		$display = self::display_options( PostType::settings( $list_post->ID ), $view, Options::shared_views() );
		self::enqueue_style();

		$key  = HtmlCache::key( $list_post->ID, $display );
		$html = HtmlCache::get( $key );
		if ( null === $html ) {
			$html = self::build( $list_post, $display );
			HtmlCache::set( $key, $html );
		}
		return $html;
	}

	/**
	 * Builds the HTML (no cache).
	 *
	 * @param \WP_Post             $list_post List post.
	 * @param array<string, mixed> $display   Display options.
	 */
	public static function build( \WP_Post $list_post, array $display ): string {
		$records = ResultStore::records( $list_post->ID );
		if ( ! empty( $display['group_by_year'] ) ) {
			$oldest  = SearchOptions::SORT_OLDEST === PostType::settings( $list_post->ID )->get( 'sort' );
			$records = self::order_by_year( $records, $oldest );
		}

		$records   = self::select( $records, $display );
		$formatter = new CitationFormatter( $display, new AuthorHighlighter( (array) $display['highlight'] ) );

		$items = array();
		foreach ( $records as $record ) {
			$filtered = apply_filters( 'labrl_record', $record, $list_post );
			$record   = $filtered instanceof Record ? $filtered : $record;
			$items[]  = array(
				'year' => $record->year,
				'html' => (string) apply_filters( 'labrl_reference_html', $formatter->format( $record ), $record, $list_post ),
			);
		}

		$initial = (int) $display['initial_show'];
		$split   = $initial > 0 && count( $items ) > $initial ? $initial : count( $items );
		$group   = ! empty( $display['group_by_year'] );
		$meta    = ResultStore::meta( $list_post->ID );

		$args = array(
			'list_id'     => $list_post->ID,
			'slug'        => $list_post->post_name,
			'layout'      => (string) $display['layout'],
			'heading'     => 'h' . min( 6, max( 2, (int) ( $display['heading_level'] ?? 3 ) ) ),
			'total'       => count( $items ),
			'visible'     => self::groups( array_slice( $items, 0, $split ), $group, 1 ),
			'hidden'      => self::groups( array_slice( $items, $split ), $group, $split + 1 ),
			'search_url'  => ! empty( $display['search_link'] ) ? (string) ( $meta['web_url'] ?? '' ) : '',
			'search_text' => self::search_text( (string) $display['search_link_text'], (string) ( $meta['source'] ?? '' ) ),
		);

		ob_start();
		load_template( self::template_path(), false, $args );
		return trim( (string) ob_get_clean() );
	}

	/**
	 * Applies the "years" and "limit" display options.
	 *
	 * @param array<Record>        $records Stored records, in order.
	 * @param array<string, mixed> $display Display options.
	 * @return array<Record>
	 */
	public static function select( array $records, array $display ): array {
		if ( is_array( $display['years'] ) ) {
			[ $from, $to ] = $display['years'];
			$records       = array_values(
				array_filter(
					$records,
					static fn( Record $r ): bool => null !== $r->year && $r->year >= $from && $r->year <= $to
				)
			);
		}
		$limit = (int) $display['limit'];
		return $limit > 0 ? array_slice( $records, 0, $limit ) : $records;
	}

	/**
	 * Puts records in year order for year headings, keeping the stored order within each year, so
	 * every year gets exactly one heading. Records without a year go last.
	 *
	 * @param array<Record> $records      Stored records, in order.
	 * @param bool          $oldest_first Earliest year first (else latest first).
	 * @return array<Record>
	 */
	public static function order_by_year( array $records, bool $oldest_first ): array {
		usort(
			$records,
			static function ( Record $a, Record $b ) use ( $oldest_first ): int {
				if ( null === $a->year || null === $b->year ) {
					return ( null === $a->year ) <=> ( null === $b->year );
				}
				return $oldest_first ? $a->year <=> $b->year : $b->year <=> $a->year;
			}
		);
		return $records;
	}

	/**
	 * Groups items for the template: one group per year when grouping, else one group.
	 *
	 * @param array<array{year: int|null, html: string}> $items  Items.
	 * @param bool                                       $by_year Group by year.
	 * @param int                                        $start  Number of the first item (for <ol start>).
	 * @return array<array{year: int|null, start: int, items: array<string>}>
	 */
	public static function groups( array $items, bool $by_year, int $start ): array {
		$groups = array();
		foreach ( $items as $item ) {
			$year = $by_year ? $item['year'] : null;
			$last = array_key_last( $groups );
			if ( null === $last || ( $by_year && $groups[ $last ]['year'] !== $year ) ) {
				$groups[] = array(
					'year'  => $year,
					'start' => $start,
					'items' => array(),
				);
				$last     = array_key_last( $groups );
			}
			$groups[ $last ]['items'][] = $item['html'];
			++$start;
		}
		return $groups;
	}

	/**
	 * Text of the "View full search" link.
	 *
	 * @param string $custom    Text set for the list.
	 * @param string $source_id Source of the stored results.
	 */
	private static function search_text( string $custom, string $source_id ): string {
		if ( '' !== $custom ) {
			return $custom;
		}
		return 'pubmed' === $source_id ? __( 'View all on PubMed', 'lab-reflist' ) : __( 'View all on Europe PMC', 'lab-reflist' );
	}

	/**
	 * The template file: {theme}/lab-reflist/list.php if it exists, else the plugin's own.
	 */
	public static function template_path(): string {
		$theme = locate_template( array( 'lab-reflist/list.php' ) );
		return '' !== $theme ? $theme : LABRL_DIR . 'templates/list.php';
	}

	/**
	 * Enqueues the stylesheet unless an administrator switched it off.
	 */
	private static function enqueue_style(): void {
		if ( ! empty( Options::get( 'load_css' ) ) ) {
			wp_enqueue_style( self::STYLE );
		}
	}
}
