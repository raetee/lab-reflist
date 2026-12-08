<?php
/**
 * Reference Lists → Help, and the contextual "Help" tab on the list screens.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Admin;

use LabReflist\Activator;

/**
 * Query examples in both syntaxes. Every field tag here was checked against the official documentation
 * and live searches (see docs/phase0-plan.md). The ORCID iD used is ORCID's own fictional test record.
 */
final class HelpPage {

	public const SLUG = 'labrl-help';

	/**
	 * Adds the submenu page.
	 */
	public static function add_menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostType::NAME,
			__( 'Reference Lists Help', 'lab-reflist' ),
			__( 'Help', 'lab-reflist' ),
			Activator::CAP,
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Adds the contextual help tabs to the list screens. Hooked to current_screen.
	 *
	 * @param \WP_Screen $screen Screen.
	 */
	public static function help_tabs( $screen ): void {
		if ( ! $screen instanceof \WP_Screen || PostType::NAME !== $screen->post_type || ! in_array( $screen->base, array( 'post', 'edit' ), true ) ) {
			return;
		}
		$screen->add_help_tab(
			array(
				'id'      => 'labrl-help-basics',
				'title'   => __( 'Writing a query', 'lab-reflist' ),
				'content' => self::section_html( 'basics' ) . self::section_html( 'orcid' ),
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'labrl-help-precision',
				'title'   => __( 'Namesakes', 'lab-reflist' ),
				'content' => self::section_html( 'affiliation' ) . self::section_html( 'combined' ) . self::section_html( 'curation' ),
			)
		);
		$screen->set_help_sidebar(
			'<p><a href="' . esc_url( admin_url( 'edit.php?post_type=' . PostType::NAME . '&page=' . self::SLUG ) ) . '">' . esc_html__( 'Full help page', 'lab-reflist' ) . '</a></p>'
		);
	}

	/**
	 * Renders the help page.
	 */
	public static function render(): void {
		if ( ! current_user_can( Activator::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'lab-reflist' ) );
		}
		echo '<div class="wrap labrl-help"><h1>' . esc_html__( 'Reference Lists Help', 'lab-reflist' ) . '</h1>';
		echo '<p>' . esc_html__( 'Each list is a saved search in Europe PMC or PubMed. The plugin runs it in the background and shows the results with the shortcode, for example [lab_reflist list="team"]. Only published lists appear on the site.', 'lab-reflist' ) . '</p>';
		foreach ( array_keys( self::sections() ) as $key ) {
			echo self::section_html( $key, 'h2' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
		}
		echo '</div>';
	}

	/**
	 * One section as HTML.
	 *
	 * @param string $key     Section key.
	 * @param string $heading Heading tag.
	 */
	private static function section_html( string $key, string $heading = 'h3' ): string {
		$section = self::sections()[ $key ] ?? null;
		if ( null === $section ) {
			return '';
		}
		$html = sprintf( '<%1$s>%2$s</%1$s>', tag_escape( $heading ), esc_html( $section['title'] ) );
		foreach ( $section['text'] as $paragraph ) {
			$html .= '<p>' . esc_html( $paragraph ) . '</p>';
		}
		if ( array() !== $section['examples'] ) {
			$html .= '<table class="widefat labrl-examples"><thead><tr><th scope="col">' . esc_html__( 'Europe PMC', 'lab-reflist' ) . '</th><th scope="col">' . esc_html__( 'PubMed', 'lab-reflist' ) . '</th></tr></thead><tbody>';
			foreach ( $section['examples'] as $pair ) {
				$html .= '<tr><td><code>' . esc_html( $pair[0] ) . '</code></td><td><code>' . esc_html( $pair[1] ) . '</code></td></tr>';
			}
			$html .= '</tbody></table>';
		}
		return $html;
	}

	/**
	 * The help content.
	 *
	 * @return array<string, array{title: string, text: array<string>, examples: array<array{0: string, 1: string}>}>
	 */
	private static function sections(): array {
		return array(
			'basics'      => array(
				'title'    => __( 'Basic author search', 'lab-reflist' ),
				'text'     => array(
					__( 'Write the author as "Surname Initials", as in a citation. The full-name form finds records that list the first name; older records often have initials only, so combine both.', 'lab-reflist' ),
					__( 'Europe PMC uses FIELD:"value"; PubMed puts a tag in square brackets after the value. Use AND, OR and NOT in capitals, and brackets to group.', 'lab-reflist' ),
				),
				'examples' => array(
					array( 'AUTH:"Lochmuller H"', 'Lochmuller H[au]' ),
					array( 'AUTH:"Lochmuller Hanns"', '"Lochmuller, Hanns"[fau]' ),
					array( 'AUTH:"Lochmuller H" OR AUTH:"Lochmuller Hanns"', 'Lochmuller H[au] OR "Lochmuller, Hanns"[fau]' ),
				),
			),
			'orcid'       => array(
				'title'    => __( 'ORCID iD', 'lab-reflist' ),
				'text'     => array(
					__( 'An ORCID iD identifies one person exactly, but only finds papers that are linked to that ORCID record. Older papers, and papers the person never claimed, are missed. Use it together with a name search (see "Getting the best of both").', 'lab-reflist' ),
				),
				'examples' => array(
					array( 'AUTHORID:"0000-0002-1825-0097"', '0000-0002-1825-0097[auid]' ),
				),
			),
			'affiliation' => array(
				'title'    => __( 'Separating namesakes by affiliation or topic', 'lab-reflist' ),
				'text'     => array(
					__( 'Add affiliation keywords (institution, city) to keep only papers from the right place. Two caveats: older records often list an affiliation for the first author only, and people move, so add every institution the person has worked at.', 'lab-reflist' ),
					__( 'Topic keywords in the title or abstract help when namesakes work in different fields.', 'lab-reflist' ),
				),
				'examples' => array(
					array( 'AUTH:"Smith J" AND AFF:"Ottawa"', 'Smith J[au] AND Ottawa[ad]' ),
					array( 'AUTH:"Smith J" AND (AFF:"Ottawa" OR AFF:"Newcastle")', 'Smith J[au] AND (Ottawa[ad] OR Newcastle[ad])' ),
					array( 'AUTH:"Smith J" AND TITLE_ABS:"muscular dystrophy"', 'Smith J[au] AND "muscular dystrophy"[tiab]' ),
				),
			),
			'combined'    => array(
				'title'    => __( 'Getting the best of both', 'lab-reflist' ),
				'text'     => array(
					__( 'Combine the ORCID iD OR (name AND affiliation). The ORCID part finds linked papers from anywhere; the name-and-affiliation part finds the rest without pulling in namesakes. "Build an author query" on the edit screen writes this for you.', 'lab-reflist' ),
				),
				'examples' => array(
					array(
						'AUTHORID:"0000-0002-1825-0097" OR (AUTH:"Smith J" AND (AFF:"Ottawa" OR AFF:"Newcastle"))',
						'0000-0002-1825-0097[auid] OR (Smith J[au] AND (Ottawa[ad] OR Newcastle[ad]))',
					),
				),
			),
			'diacritics'  => array(
				'title'    => __( 'Accents and name variants', 'lab-reflist' ),
				'text'     => array(
					__( 'Europe PMC ignores accents, so "Lochmüller" and "Lochmuller" find the same papers. For PubMed, and for spellings that differ in more than accents (Lochmueller, maiden names, hyphenated names), add each form joined with OR.', 'lab-reflist' ),
				),
				'examples' => array(
					array( 'AUTH:"Lochmuller H" OR AUTH:"Lochmueller H"', 'Lochmuller H[au] OR Lochmueller H[au]' ),
				),
			),
			'curation'    => array(
				'title'    => __( 'Always exclude and always include', 'lab-reflist' ),
				'text'     => array(
					__( 'No query is perfect. When a namesake\'s paper slips in, click "Exclude" next to it in the test results: its identifier is added to "Always exclude" with room for a comment. When the query misses a paper, add its PMID, PMCID or DOI to "Always include".', 'lab-reflist' ),
					__( 'Check the test results after saving changes to the query, and look at the "new" and "no longer matched" counts.', 'lab-reflist' ),
				),
				'examples' => array(),
			),
			'sources'     => array(
				'title'    => __( 'Why Europe PMC and PubMed differ', 'lab-reflist' ),
				'text'     => array(
					__( 'Europe PMC contains everything in PubMed plus preprints (bioRxiv, medRxiv and others), some books, patents and other sources, so the same search can return more results. New papers can also appear a day or two earlier in one than the other. The two syntaxes are different: switching the source does not translate the query.', 'lab-reflist' ),
					__( 'PubMed quietly ignores words it does not recognise. When that happens, the test results show a warning; check your spelling and field tags.', 'lab-reflist' ),
				),
				'examples' => array(),
			),
			'preprints'   => array(
				'title'    => __( 'Preprints', 'lab-reflist' ),
				'text'     => array(
					__( 'Preprints are included by default and labelled "Preprint". With "Hide preprints that have since been published" on, a preprint is left out when the database links it to a journal article, or when a journal article in the list has the same title (within a year). Turn preprints off entirely with "Include preprints".', 'lab-reflist' ),
				),
				'examples' => array(),
			),
		);
	}
}
