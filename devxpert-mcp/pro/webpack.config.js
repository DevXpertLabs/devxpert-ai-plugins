// Build for the bundled advanced features: compiles pro/src into pro/build.
// Run by `npm run build` (after the main build) or on its own with
// `npm run build:pro`. Output file names match what the PHP in pro/ loads.
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const RemoveEmptyScriptsPlugin = require( 'webpack-remove-empty-scripts' );
const CopyPlugin = require( 'copy-webpack-plugin' );
const path = require( 'path' );

const src = ( ...parts ) => path.resolve( __dirname, 'src', ...parts );

module.exports = {
	...defaultConfig,
	entry: {
		'js/backend': src( 'js', 'backend.js' ),
		'js/frontend': src( 'js', 'frontend.js' ),
		// Imports ../scss/embeds.scss, which is emitted as js/embeds.css.
		'js/embeds': src( 'js', 'embeds.js' ),
		'js/n8n-admin': src( 'js', 'n8n-admin.js' ),
		'css/backend': src( 'scss', 'backend.scss' ),
		'css/frontend': src( 'scss', 'frontend.scss' ),
		'css/n8n': src( 'scss', 'n8n.scss' ),
		'blocks/mcp-embed/index': src( 'blocks', 'mcp-embed', 'index.js' ),
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( __dirname, 'build' ),
		filename: '[name].js',
	},
	plugins: [
		// The default copy step looks for block.json files in the main
		// plugin's src/, so it is replaced by the explicit copy below.
		...defaultConfig.plugins.filter(
			( plugin ) => plugin.constructor.name !== 'CopyPlugin',
		),
		new RemoveEmptyScriptsPlugin( {
			stage: RemoveEmptyScriptsPlugin.STAGE_AFTER_PROCESS_PLUGINS,
		} ),
		new CopyPlugin( {
			patterns: [
				{
					from: src( 'blocks', 'mcp-embed', 'block.json' ),
					to: 'blocks/mcp-embed/block.json',
				},
				{ from: src( 'media' ), to: 'media', noErrorOnMissing: true },
			],
		} ),
	],
};
