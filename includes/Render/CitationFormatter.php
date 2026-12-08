<?php
/**
 * Formats one record as an NLM/Vancouver-style citation in HTML.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Render;

use LabReflist\Model\Record;

/**
 * Example output (tags simplified):
 * Smith J, <strong>Lochmüller H</strong>, et al. Title of the article. <i>J Neuromuscul Dis</i>. 2025;12(3):456-468. DOI · Europe PMC · PubMed
 *
 * Every piece is escaped here; the result is safe to print.
 */
final class CitationFormatter {

	/**
	 * Display options (see ListSettings::display_defaults()).
	 *
	 * @var array<string, mixed>
	 */
	private array $display;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $display     Display options: authors_shown, link_doi, link_europepmc,
	 *                                          link_pubmed, new_tab, show_oa, show_citations.
	 * @param AuthorHighlighter    $highlighter Names to highlight.
	 */
	public function __construct( array $display, private readonly AuthorHighlighter $highlighter ) {
		$this->display = $display;
	}

	/**
	 * The citation's inner HTML (without the surrounding <li> or <p>).
	 *
	 * @param Record $record Record.
	 */
	public function format( Record $record ): string {
		$title_html = TitleHtml::sanitize( $record->title );
		$parts      = array_filter(
			array(
				$this->authors( $record ),
				'' === $title_html ? '' : '<span class="labrl-ref__title">' . TitleHtml::with_full_stop( $title_html ) . '</span>',
				$this->journal( $record ),
				$this->source_details( $record ),
				$record->is_preprint ? '<span class="labrl-ref__label">' . esc_html__( 'Preprint', 'lab-reflist' ) . '</span>' : '',
				$this->badges( $record ),
				$this->links( $record, TitleHtml::text( $title_html ) ),
			)
		);
		return implode( ' ', $parts );
	}

	/**
	 * Authors, truncated with "et al." and with highlighted names in <strong>.
	 *
	 * @param Record $record Record.
	 */
	private function authors( Record $record ): string {
		$authors = $record->authors;
		if ( array() === $authors ) {
			return '';
		}
		$shown  = (int) ( $this->display['authors_shown'] ?? 6 );
		$et_al  = $shown > 0 && count( $authors ) > $shown;
		$names  = array();
		$listed = $et_al ? array_slice( $authors, 0, $shown ) : $authors;
		foreach ( $listed as $author ) {
			$name    = esc_html( $author );
			$names[] = $this->highlighter->matches( $author ) ? '<strong>' . $name . '</strong>' : $name;
		}
		$text = implode( ', ', $names );
		if ( $et_al ) {
			/* translators: Shown after a truncated author list. */
			$text .= ', ' . esc_html__( 'et al.', 'lab-reflist' );
		} elseif ( ! str_ends_with( $text, '.' ) ) {
			$text .= '.';
		}
		return '<span class="labrl-ref__authors">' . $text . '</span>';
	}

	/**
	 * Journal abbreviation (or preprint server) in italics, followed by a full stop.
	 *
	 * @param Record $record Record.
	 */
	private function journal( Record $record ): string {
		$name = '' !== $record->journal_abbrev ? $record->journal_abbrev : $record->journal_full;
		if ( '' === $name ) {
			$name = $record->preprint_server;
		}
		$name = rtrim( trim( $name ), '.' );
		return '' === $name ? '' : '<i class="labrl-ref__journal">' . esc_html( $name ) . '</i>.';
	}

	/**
	 * "Year;Vol(Issue):Pages." with missing parts left out, and no stray punctuation.
	 *
	 * @param Record $record Record.
	 */
	private function source_details( Record $record ): string {
		$text = null === $record->year ? '' : (string) $record->year;
		if ( '' !== $record->volume ) {
			$text .= ( '' === $text ? '' : ';' ) . $record->volume;
			if ( '' !== $record->issue ) {
				$text .= '(' . $record->issue . ')';
			}
		}
		if ( '' !== $record->pages ) {
			$text .= ( '' === $text ? '' : ':' ) . $record->pages;
		}
		return '' === $text ? '' : '<span class="labrl-ref__details">' . esc_html( $text ) . '.</span>';
	}

	/**
	 * Optional open-access badge and citation count.
	 *
	 * @param Record $record Record.
	 */
	private function badges( Record $record ): string {
		$out = array();
		if ( ! empty( $this->display['show_oa'] ) && true === $record->is_open_access ) {
			$out[] = '<span class="labrl-ref__oa">' . esc_html__( 'Open access', 'lab-reflist' ) . '</span>';
		}
		if ( ! empty( $this->display['show_citations'] ) && null !== $record->cited_by_count && $record->cited_by_count > 0 ) {
			$out[] = '<span class="labrl-ref__cited">' . esc_html(
				sprintf(
					/* translators: %s: number of citing articles. */
					_n( 'Cited by %s', 'Cited by %s', $record->cited_by_count, 'lab-reflist' ),
					number_format_i18n( $record->cited_by_count )
				)
			) . '</span>';
		}
		return implode( ' ', $out );
	}

	/**
	 * DOI / Europe PMC / PubMed links (and "Published version" for a preprint), each with an accessible
	 * name that starts with its visible text.
	 *
	 * @param Record $record     Record.
	 * @param string $title_text Plain title, for accessible names.
	 */
	private function links( Record $record, string $title_text ): string {
		$urls   = $record->urls();
		$labels = array(
			'doi'       => __( 'DOI', 'lab-reflist' ),
			'europepmc' => __( 'Europe PMC', 'lab-reflist' ),
			'pubmed'    => __( 'PubMed', 'lab-reflist' ),
		);
		$links  = array();
		foreach ( $labels as $key => $label ) {
			if ( isset( $urls[ $key ] ) && ! empty( $this->display[ 'link_' . $key ] ) ) {
				$links[] = $this->link( $urls[ $key ], $label, $title_text );
			}
		}
		if ( $record->is_preprint && '' !== $record->published_version_uid ) {
			$url = Record::europepmc_url( $record->published_version_uid );
			if ( '' !== $url ) {
				$links[] = $this->link( $url, __( 'Published version', 'lab-reflist' ), $title_text );
			}
		}
		if ( array() === $links ) {
			return '';
		}
		return '<span class="labrl-ref__links">' . implode( '<span class="labrl-ref__sep" aria-hidden="true"> · </span>', $links ) . '</span>';
	}

	/**
	 * One link.
	 *
	 * @param string $url        URL.
	 * @param string $label      Visible text.
	 * @param string $title_text Plain title.
	 */
	private function link( string $url, string $label, string $title_text ): string {
		$aria       = $label;
		$title_text = rtrim( $title_text, '. ' );
		if ( '' !== $title_text ) {
			/* translators: 1: link text such as "DOI", 2: article title. */
			$aria = sprintf( __( '%1$s for %2$s', 'lab-reflist' ), $label, $title_text );
		}

		$new_tab = '';
		if ( ! empty( $this->display['new_tab'] ) ) {
			$new_tab = ' target="_blank" rel="noopener"';
			/* translators: %s: accessible link name, e.g. "DOI for A study of DMD". */
			$aria = sprintf( __( '%s (opens in a new tab)', 'lab-reflist' ), $aria );
		}

		return sprintf(
			'<a class="labrl-ref__link" href="%1$s" aria-label="%2$s"%3$s>%4$s</a>',
			esc_url( $url ),
			esc_attr( $aria ),
			$new_tab,
			esc_html( $label )
		);
	}
}
