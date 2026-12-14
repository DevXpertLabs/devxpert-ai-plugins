/**
 * File Manager settings tab — React root.
 *
 * Mounts on the div emitted by File_Manager_Settings_Menu::render_root()
 * and orchestrates three settings panels (write allowlist, read allowlist,
 * secret redaction). Persists changes via three REST endpoints under
 * zoctech/v1/file-manager-settings/*.
 *
 * @package Zoctech_Abilities_Manager
 * @since   0.1.0
 */

import { createRoot } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import FileManagerSettings from './components/FileManagerSettings.jsx';

// Nonce middleware — window global emitted by File_Manager_Settings_Menu::enqueue_assets().
const { nonce = '', restBase = 'file-manager-settings', restNamespace = 'zoctech/v1' } =
	window.zoctechFileManagerSettings || {};

if ( nonce ) {
	apiFetch.use( apiFetch.createNonceMiddleware( nonce ) );
}

const container = document.getElementById( 'zoctech-file-manager-settings-root' );

if ( container ) {
	const root = createRoot( container );
	root.render(
		<FileManagerSettings
			restNamespace={ restNamespace }
			restBase={ restBase }
		/>
	);
}
