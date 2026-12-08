<?php
/**
 * Demo content for the Playground blueprints: two lists, a shared view and a demo page.
 * Edit this file, then run: node tools/build-blueprints.mjs
 * Runs once, on a fresh Playground site, after the plugin is activated.
 */
require_once '/wordpress/wp-load.php';

use LabReflist\Admin\PostType;
use LabReflist\Model\ListSettings;
use LabReflist\Refresh\Refresher;
use LabReflist\Support\Options;

wp_set_current_user( 1 );

// A shared "Sidebar" view that every list can use.
$options                 = Options::all();
$options['shared_views'] = array(
	array(
		'name'     => 'Sidebar',
		'layout'   => 'ul',
		'limit'    => 5,
		'link_doi' => '1',
	),
);
update_option( Options::OPTION, Options::sanitize( $options ) );

$links = array(
	'link_doi'                 => '1',
	'link_europepmc'           => '1',
	'link_pubmed'              => '1',
	'include_preprints'        => '1',
	'hide_published_preprints' => '1',
);
$demos = array(
	'demo-gne-myopathy'  => array(
		'title'    => 'Demo: GNE myopathy (Europe PMC)',
		'settings' => array(
			'source'        => 'europepmc',
			'query'         => 'TITLE:"GNE myopathy"',
			'max_results'   => 60,
			'group_by_year' => '1',
			'initial_show'  => 15,
			'highlight'     => 'Lochmüller H',
			'notes'         => 'Demo list created by the Playground blueprint.',
			'views'         => array(
				array(
					'name'     => 'Five most recent',
					'layout'   => 'ul',
					'limit'    => 5,
					'link_doi' => '1',
				),
			),
		),
	),
	'demo-cms-pubmed'    => array(
		'title'    => 'Demo: congenital myasthenic syndromes since 2024 (PubMed)',
		'settings' => array(
			'source'      => 'pubmed',
			'query'       => '"congenital myasthenic syndrome*"[ti]',
			'year_from'   => 2024,
			'max_results' => 40,
			'notes'       => 'Demo list created by the Playground blueprint.',
		),
	),
);

foreach ( $demos as $slug => $demo ) {
	if ( get_page_by_path( $slug, OBJECT, PostType::NAME ) ) {
		continue;
	}
	$id = wp_insert_post(
		array(
			'post_type'   => PostType::NAME,
			'post_status' => 'publish',
			'post_title'  => $demo['title'],
			'post_name'   => $slug,
		)
	);
	if ( is_int( $id ) && $id > 0 ) {
		$settings = ListSettings::from_input( array_merge( $links, $demo['settings'] ), Options::max_results_cap() );
		update_post_meta( $id, ListSettings::META_KEY, $settings->to_array() );
		Refresher::refresh( $id, 'manual' );
	}
}

if ( ! get_page_by_path( 'reference-list-demo' ) ) {
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Reference list demo',
			'post_name'    => 'reference-list-demo',
			'post_content' => implode(
				"\n\n",
				array(
					'<!-- wp:paragraph --><p>The first list is a block; the others are shortcodes. Edit the lists under Reference Lists in the admin menu.</p><!-- /wp:paragraph -->',
					'<!-- wp:heading --><h2 class="wp-block-heading">GNE myopathy (block, default view)</h2><!-- /wp:heading -->',
					'<!-- wp:lab-reflist/list {"list":"demo-gne-myopathy"} /-->',
					'<!-- wp:heading --><h2 class="wp-block-heading">Five most recent (the list\'s own view)</h2><!-- /wp:heading -->',
					'<!-- wp:shortcode -->[lab_reflist list="demo-gne-myopathy" view="five-most-recent"]<!-- /wp:shortcode -->',
					'<!-- wp:heading --><h2 class="wp-block-heading">Congenital myasthenic syndromes (shared "Sidebar" view)</h2><!-- /wp:heading -->',
					'<!-- wp:shortcode -->[lab_reflist list="demo-cms-pubmed" view="sidebar"]<!-- /wp:shortcode -->',
				)
			),
		)
	);
}
