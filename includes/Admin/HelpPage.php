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
	 * @param mixed $screen Screen.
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
		echo '<p>' . esc_html__( 'Each list is a saved search in Europe PMC or PubMed. The plugin runs it in the background and shows the results with the shortcode, for example [lab_reflist list="team"], or the "Reference list" block. Only published lists appear on the site.', 'lab-reflist' ) . '</p>';
		$parts = array(
			__( 'Using reference lists', 'lab-reflist' ) => array_keys( self::guide() ),
			__( 'Writing queries', 'lab-reflist' )       => array_keys( self::sections() ),
		);
		echo '<nav aria-label="' . esc_attr__( 'Help topics', 'lab-reflist' ) . '"><ul class="labrl-help-toc">';
		foreach ( $parts as $part => $keys ) {
			echo '<li>' . esc_html( $part ) . '<ul>';
			foreach ( $keys as $key ) {
				echo '<li><a href="#labrl-help-' . esc_attr( $key ) . '">' . esc_html( self::all_sections()[ $key ]['title'] ) . '</a></li>';
			}
			echo '</ul></li>';
		}
		echo '</ul></nav>';
		foreach ( $parts as $part => $keys ) {
			echo '<h2>' . esc_html( $part ) . '</h2>';
			foreach ( $keys as $key ) {
				echo self::section_html( $key, 'h3', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
			}
		}
		echo '</div>';
	}

	/**
	 * One section as HTML.
	 *
	 * @param string $key     Section key.
	 * @param string $heading Heading tag.
	 * @param bool   $anchor  Whether to give the heading an id for the table of contents.
	 */
	private static function section_html( string $key, string $heading = 'h3', bool $anchor = false ): string {
		$section = self::all_sections()[ $key ] ?? null;
		if ( null === $section ) {
			return '';
		}
		$html = sprintf(
			'<%1$s%2$s>%3$s</%1$s>',
			tag_escape( $heading ),
			$anchor ? ' id="labrl-help-' . esc_attr( $key ) . '"' : '',
			esc_html( $section['title'] )
		);
		foreach ( $section['text'] as $paragraph ) {
			$html .= '<p>' . esc_html( $paragraph ) . '</p>';
		}
		if ( array() !== ( $section['steps'] ?? array() ) ) {
			$html .= '<ol>';
			foreach ( $section['steps'] as $step ) {
				$html .= '<li>' . esc_html( $step ) . '</li>';
			}
			$html .= '</ol>';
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
	 * Every section, guide first.
	 *
	 * @return array<string, array{title: string, text: array<string>, steps?: array<string>, examples: array<array{0: string, 1: string}>}>
	 */
	private static function all_sections(): array {
		return array_merge( self::guide(), self::sections() );
	}

	/**
	 * The user guide for list editors: tasks, in the order people meet them.
	 *
	 * @return array<string, array{title: string, text: array<string>, steps: array<string>, examples: array<array{0: string, 1: string}>}>
	 */
	public static function guide(): array {
		return array(
			'start'   => array(
				'title'    => __( 'Create a list', 'lab-reflist' ),
				'text'     => array(),
				'steps'    => array(
					__( 'Go to Reference Lists → Add New and give the list a name, e.g. "Team publications". A slug (the short name used in the shortcode) is suggested from the name.', 'lab-reflist' ),
					__( 'In the Query box, choose the source: Europe PMC (includes preprints) or PubMed.', 'lab-reflist' ),
					__( 'Enter a query, or open "Build an author query", fill in the name, ORCID iD and affiliations you know, click "Suggest a query" and then "Use this query".', 'lab-reflist' ),
					__( 'Set the optional year range, preprint options, publication types to leave out, "Maximum results" and the sort order.', 'lab-reflist' ),
					__( 'Click "Test query" to see the first 25 results with the settings on screen. Nothing is saved yet.', 'lab-reflist' ),
					__( 'Click "Exclude" next to any wrong paper (for example by a namesake). It is added to "Always exclude"; you can add a comment after #.', 'lab-reflist' ),
					__( 'Click Publish. The list is fetched straight away; the Refresh box shows the result.', 'lab-reflist' ),
				),
				'examples' => array(),
			),
			'show'    => array(
				'title'    => __( 'Show a list on a page', 'lab-reflist' ),
				'text'     => array(
					__( 'Copy the shortcode from the list\'s edit screen (Identification box) or from the Reference Lists screen, e.g. [lab_reflist list="team"], and paste it into the page.', 'lab-reflist' ),
					__( 'Block editor: add a "Reference list" block instead, and choose the list and view in the block\'s settings. Page builders such as Beaver Builder: paste the shortcode into a Text or HTML module. Classic editor: paste the shortcode into the text.', 'lab-reflist' ),
					__( 'Only you and other list editors see a message when a shortcode has a mistake, such as an unknown list slug. Visitors see nothing.', 'lab-reflist' ),
				),
				'steps'    => array(),
				'examples' => array(),
			),
			'views'   => array(
				'title'    => __( 'Show the same list differently on different pages', 'lab-reflist' ),
				'text'     => array(
					__( 'The Display box sets how the list looks: layout, authors shown, links, year headings and "Show all". This is the default view, used by the plain shortcode.', 'lab-reflist' ),
					__( 'Under "Other views", click "Add a view", give it a name such as "Home page", change its settings (for example "Show at most" 5) and click Update. Each view has its own shortcode, e.g. [lab_reflist list="team" view="home-page"]. All views use the same search results.', 'lab-reflist' ),
					__( 'Shared views are set once by an administrator in Reference Lists → Settings and work with every list, e.g. a short "Sidebar" view for each scientist\'s profile page.', 'lab-reflist' ),
					__( '"Year headings": choose the heading level one below the heading above the list on your page (for example Heading 3 under a Heading 2), so people using screen readers can find their way around the page.', 'lab-reflist' ),
				),
				'steps'    => array(),
				'examples' => array(),
			),
			'refresh' => array(
				'title'    => __( 'How and when lists update', 'lab-reflist' ),
				'text'     => array(
					__( 'Lists are fetched in the background on a schedule (daily unless changed in the Refresh box or in Settings), straight after you save, and when you click "Refresh now". Pages always show the stored results, so they stay fast even when a database is slow.', 'lab-reflist' ),
					__( 'If a refresh fails, for example because a database is down, the page keeps showing the last good results. The Refresh box shows the error, and the plugin tries again later, waiting longer after each failure.', 'lab-reflist' ),
					__( 'Changing only the Display settings never fetches the list again.', 'lab-reflist' ),
				),
				'steps'    => array(),
				'examples' => array(),
			),
			'missing' => array(
				'title'    => __( 'A paper is missing, or a wrong one appears', 'lab-reflist' ),
				'text'     => array(
					__( 'Wrong paper: click "Test query", then "Exclude" next to it, and Update. Or add its PMID, PMCID or DOI to "Always exclude".', 'lab-reflist' ),
				),
				'steps'    => array(
					__( 'Missing paper: check "Always exclude" first.', 'lab-reflist' ),
					__( 'Check "Leave out these publication types" (errata and retraction notices are left out by default) and the preprint options.', 'lab-reflist' ),
					__( 'Check the year range in the Query box, and "Show at most" and the years of the view you are looking at.', 'lab-reflist' ),
					__( 'Look at "Stored results" in the Refresh box. If the database found more papers than "Maximum results", the sort order decides which are kept: "Publication date, newest first" keeps the most recent.', 'lab-reflist' ),
					__( 'Very new papers can take a few days to reach the database. If the query simply does not find the paper, add its identifier to "Always include".', 'lab-reflist' ),
				),
				'examples' => array(),
			),
		);
	}

	/**
	 * The query-writing help.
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
