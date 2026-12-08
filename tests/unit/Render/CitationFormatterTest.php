<?php
declare(strict_types=1);

namespace LabReflist\Tests\Render;

use Brain\Monkey\Functions;
use LabReflist\Model\ListSettings;
use LabReflist\Model\Record;
use LabReflist\Render\AuthorHighlighter;
use LabReflist\Render\CitationFormatter;
use LabReflist\Tests\TestCase;

final class CitationFormatterTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'number_format_i18n' )->alias( static fn( $n ): string => number_format( (float) $n ) );
	}

	/**
	 * @param array<string, mixed> $display Overrides.
	 * @param array<string>        $names   Highlighted names.
	 */
	private function formatter( array $display = array(), array $names = array() ): CitationFormatter {
		return new CitationFormatter( array_merge( ListSettings::display_defaults(), $display ), new AuthorHighlighter( $names ) );
	}

	private function article(): Record {
		return new Record(
			uid: 'MED:1',
			pmid: '1',
			doi: '10.1/abc',
			title: 'A study of <i>DMD</i>',
			authors: array( 'Smith J', 'Lochmüller H', 'Jones AB' ),
			journal_abbrev: 'J Neuromuscul Dis',
			year: 2025,
			volume: '12',
			issue: '3',
			pages: '456-468',
			is_open_access: true,
			cited_by_count: 4,
		);
	}

	/** Visible text, for checking punctuation. */
	private static function text( string $html ): string {
		return html_entity_decode( strip_tags( $html ), ENT_QUOTES );
	}

	public function test_full_citation_text(): void {
		$text = self::text( $this->formatter( array( 'link_europepmc' => false ) )->format( $this->article() ) );
		$this->assertSame( 'Smith J, Lochmüller H, Jones AB. A study of DMD. J Neuromuscul Dis. 2025;12(3):456-468. DOI · PubMed', $text );
	}

	public function test_et_al_truncation_and_zero_means_all(): void {
		$this->assertStringContainsString( 'Smith J, Lochmüller H, et al.', self::text( $this->formatter( array( 'authors_shown' => 2 ) )->format( $this->article() ) ) );
		$this->assertStringContainsString( 'Jones AB.', self::text( $this->formatter( array( 'authors_shown' => 0 ) )->format( $this->article() ) ) );
		$this->assertStringContainsString( 'Jones AB.', self::text( $this->formatter( array( 'authors_shown' => 3 ) )->format( $this->article() ) ) );
	}

	public function test_highlight_ignores_accents(): void {
		$html = $this->formatter( array(), array( 'Lochmuller H' ) )->format( $this->article() );
		$this->assertStringContainsString( '<strong>Lochmüller H</strong>', $html );
		$this->assertStringNotContainsString( '<strong>Smith J</strong>', $html );
	}

	public function test_title_markup_is_kept_and_unsafe_markup_removed(): void {
		$html = $this->formatter()->format( $this->article()->with( array( 'title' => 'Bad <script>x</script> <i onclick="y">Gene</i>' ) ) );
		$this->assertStringContainsString( '<span class="labrl-ref__title">Bad x <i>Gene</i>.</span>', $html );
		$this->assertStringNotContainsString( 'script', $html );
		$this->assertStringNotContainsString( 'onclick', $html );
	}

	public function test_missing_parts_leave_no_stray_punctuation(): void {
		$r = new Record( uid: 'MED:2', title: 'Online first', journal_abbrev: 'Brain.', year: 2026, pages: 'e123' );
		$this->assertSame( 'Online first. Brain. 2026:e123. Europe PMC', self::text( $this->formatter()->format( $r ) ) );

		$r = new Record( uid: 'MED:3', title: 'No details', journal_abbrev: 'Brain', year: 2026, volume: '5' );
		$this->assertSame( 'No details. Brain. 2026;5. Europe PMC', self::text( $this->formatter()->format( $r ) ) );
	}

	public function test_preprint_label_server_and_published_link(): void {
		$r    = new Record( uid: 'PPR:PPR9', title: 'Preprint thing', authors: array( 'Smith J' ), year: 2024, is_preprint: true, preprint_server: 'bioRxiv', published_version_uid: 'MED:2' );
		$html = $this->formatter()->format( $r );
		$this->assertSame( 'Smith J. Preprint thing. bioRxiv. 2024. Preprint Europe PMC · Published version', self::text( $html ) );
		$this->assertStringContainsString( 'href="https://europepmc.org/article/MED/2"', $html );
	}

	public function test_links_have_accessible_names_and_optional_new_tab(): void {
		$html = $this->formatter()->format( $this->article() );
		$this->assertStringContainsString( 'aria-label="DOI for A study of DMD"', $html );
		$this->assertStringContainsString( 'href="https://doi.org/10.1/abc"', $html );
		$this->assertStringNotContainsString( 'target=', $html );

		$html = $this->formatter( array( 'new_tab' => true ) )->format( $this->article() );
		$this->assertStringContainsString( 'target="_blank" rel="noopener"', $html );
		$this->assertStringContainsString( 'aria-label="DOI for A study of DMD (opens in a new tab)"', $html );
	}

	public function test_link_names_leave_out_the_titles_full_stop(): void {
		$html = $this->formatter( array( 'new_tab' => true ) )->format( $this->article()->with( array( 'title' => 'A study of DMD.' ) ) );
		$this->assertStringContainsString( 'aria-label="DOI for A study of DMD (opens in a new tab)"', $html );
	}

	public function test_link_settings_switch_links_off(): void {
		$html = $this->formatter(
			array(
				'link_doi'       => false,
				'link_europepmc' => false,
				'link_pubmed'    => false,
			)
		)->format( $this->article() );
		$this->assertStringNotContainsString( '<a ', $html );
	}

	public function test_badges_only_when_enabled(): void {
		$this->assertStringNotContainsString( 'Open access', $this->formatter()->format( $this->article() ) );
		$html = $this->formatter(
			array(
				'show_oa'        => true,
				'show_citations' => true,
			)
		)->format( $this->article() );
		$this->assertStringContainsString( 'Open access', $html );
		$this->assertStringContainsString( 'Cited by 4', $html );
	}

	public function test_author_names_are_escaped(): void {
		$html = $this->formatter()->format( new Record( uid: 'MED:4', title: 'T', authors: array( '<b>Evil</b>' ) ) );
		$this->assertStringNotContainsString( '<b>', $html );
	}
}
