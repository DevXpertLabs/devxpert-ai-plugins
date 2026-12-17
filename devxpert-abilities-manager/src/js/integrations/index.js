/**
 * Integrations tab — React root.
 *
 * Mounts on the div emitted by Integrations_Menu::render_root() and renders the
 * integration directory. Reads from devxpert/v1/integrations, which joins the catalogue on
 * devxpert.com onto this site's own integration state; writes one row at a time to
 * devxpert/v1/integrations/{slug}.
 *
 * @package Devxpert_Abilities_Manager
 * @since   0.0.42
 */

import { createRoot } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import IntegrationsDirectory from './components/IntegrationsDirectory.jsx';

// Window global emitted by Integrations_Menu::enqueue_assets().
const {
	nonce = '',
	restBase = 'integrations',
	restNamespace = 'devxpert/v1',
	proUrl = '',
	requestUrl = '',
	abilitiesUrl = '',
} = window.devxpertIntegrations || {};

if (nonce) {
	apiFetch.use(apiFetch.createNonceMiddleware(nonce));
}

const container = document.getElementById('devxpert-integrations-root');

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
