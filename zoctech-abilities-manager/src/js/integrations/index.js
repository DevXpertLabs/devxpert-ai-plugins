/**
 * Integrations tab — React root.
 *
 * Mounts on the div emitted by Integrations_Menu::render_root() and renders the
 * integration directory. Reads from zoctech/v1/integrations, which joins the catalogue on
 * zoctech.com onto this site's own integration state; writes one row at a time to
 * zoctech/v1/integrations/{slug}.
 *
 * @package Zoctech_Abilities_Manager
 * @since   0.0.42
 */

import { createRoot } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import IntegrationsDirectory from './components/IntegrationsDirectory.jsx';

// Window global emitted by Integrations_Menu::enqueue_assets().
const {
	nonce = '',
	restBase = 'integrations',
	restNamespace = 'zoctech/v1',
	proUrl = '',
	requestUrl = '',
	abilitiesUrl = '',
} = window.zoctechIntegrations || {};

if (nonce) {
	apiFetch.use(apiFetch.createNonceMiddleware(nonce));
}

const container = document.getElementById('zoctech-integrations-root');

if (container) {
	createRoot(container).render(
		<IntegrationsDirectory
			restNamespace={restNamespace}
			restBase={restBase}
			proUrl={proUrl}
			requestUrl={requestUrl}
			abilitiesUrl={abilitiesUrl}
		/>
	);
}
