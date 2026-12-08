// Builds the two Playground blueprints from tools/blueprint-demo.php.
//   blueprint.json                        local: activates the plugin mounted from this folder
//   .wordpress-org/blueprints/blueprint.json  online: installs the plugin from GitHub (main branch)
// Run: node tools/build-blueprints.mjs
import { readFileSync, writeFileSync } from 'node:fs';

const code = readFileSync( new URL( './blueprint-demo.php', import.meta.url ), 'utf8' );

const base = ( firstSteps ) => ( {
	$schema: 'https://playground.wordpress.net/blueprint-schema.json',
	landingPage: '/reference-list-demo/',
	preferredVersions: { php: '8.3', wp: 'latest' },
	features: { networking: true },
	login: true,
	steps: [ ...firstSteps, { step: 'runPHP', code } ],
} );

const local = base( [ { step: 'activatePlugin', pluginPath: 'lab-reflist/lab-reflist.php' } ] );

const online = base( [
	{
		step: 'installPlugin',
		pluginData: {
			resource: 'git:directory',
			url: 'https://github.com/raetee/lab-reflist',
			ref: 'main',
			refType: 'branch',
		},
		options: { activate: true, targetFolderName: 'lab-reflist' },
	},
] );

const write = ( path, data ) => writeFileSync( new URL( '../' + path, import.meta.url ), JSON.stringify( data, null, '\t' ) + '\n' );
write( 'blueprint.json', local );
write( '.wordpress-org/blueprints/blueprint.json', online );
console.log( 'Wrote blueprint.json and .wordpress-org/blueprints/blueprint.json' );
