/**
 * Registers the MCP Connection Guide block.
 *
 * Only `index.js` and `view.js` are picked up as webpack entries, so the editor
 * component is imported here rather than entered directly.
 */

import { registerBlockType } from '@wordpress/blocks';

import metadata from './block.json';
import Edit from './edit';

registerBlockType( metadata.name, {
	edit: Edit,
	// Server-rendered: PHP owns the output, so there is nothing to serialize.
	save: () => null,
} );
