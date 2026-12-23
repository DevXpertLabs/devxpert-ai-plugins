/**
 * F069 — Step 10: Connectors detail (provider tabs).
 *
 * Only shown when user picked Connectors on Step 7 AND devxpert-pro is
 * active. When pro is missing → Step 8 (pitch); when pro is inactive →
 * Step 9 (activate gate). Skip flags in App.jsx enforce that.
 *
 * Reads state.methods.ai_connectors (populated by T020 from
 * ConnectionMethodRegistry::get_all()). Provider count derived from array
 * length — NOT hardcoded to 4. Companion plugins that register additional
 * connectors auto-appear as extra tabs.
 *
 * Each tab shows the plugin's canonical MCP URL for the current server
 * with a Copy button.
 *
 * F082 — under each tab's URL row, the rich per-provider walkthrough panel
 * ("How to connect Claude" etc.) is rendered via useBelowFooter() so it sits
 * AFTER the Back / Finish footer. Placing the long walkthrough above the
 * footer would push the primary CTA below the fold and hide Finish. HTML is
 * read from state.methods.ai_connector_instructions, a sibling discovery
 * lane. F095 moved the producer into this plugin, so the lane is populated
 * on every install rather than only where the companion was present. Falls
 * back to the "DCR-only" notice (in the main content area, ABOVE the footer)
 * when the map is empty.
 *
 * @package Devxpert_MCP
 */

import { useState, useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import CodeBlock from '../components/CodeBlock.jsx';
import Notice from '../components/Notice.jsx';
import SetupRequiredGate from '../components/SetupRequiredGate.jsx';
import useWizardState from '../hooks/useWizardState.js';
import { useBelowFooter } from '../hooks/useAdvanceGuard.js';

const escapeHtml = ( s ) =>
	String( s )
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' )
		.replace( /"/g, '&quot;' )
		.replace( /'/g, '&#39;' );

const Step10_ConnectorsDetail = () => {
	const { state } = useWizardState();
	const bootstrap = window.devxpertMcpQuickConnect || {};
	const connectors = state.methods.ai_connectors || [];
	const [ activeSlug, setActiveSlug ] = useState(
		connectors[ 0 ] ? connectors[ 0 ].slug : ''
	);

	const server = useMemo(
		() =>
			state.servers.find( ( s ) => s.id === state.wizardState.server_id ),
		[ state.servers, state.wizardState.server_id ]
	);

	const activeConnector = connectors.find( ( c ) => c.slug === activeSlug );
	// Built from rest_url() (restApiRoot), as the PHP side does, so the link
	// also works with plain permalinks, where the REST API lives at
	// `index.php?rest_route=` and `/wp-json/` serves the home page.
	const restApiRoot =
		bootstrap.restApiRoot || `${ bootstrap.siteUrl || '' }/wp-json`;
	const mcpUrl = server ? `${ restApiRoot }/${ server.route_full }` : '';

	// F082 — walkthrough HTML flows through its own discovery lane
	// (`state.methods.ai_connector_instructions`), a `{slug => html}` map
	// populated by DiscoveryConnectorAdapter::provide_ai_connector_instructions().
	// Mirrors the pattern used for the connector list itself — different
	// filter, same producer/consumer contract. Falls back to the DCR-only
	// notice (rendered inline in the main content area, above the footer)
	// when the map is empty.
	//
	// The producer emits the HTML with the sentinel token
	// `__DEVXPERT_MCP_URL__` wherever the MCP URL should appear (its
	// discovery pass has no per-server context). We substitute the token
	// with the currently-selected server's real URL, HTML-escaped so a
	// pathological server URL cannot inject markup.
	//
	// Trust boundary: the string is guaranteed to have passed through
	// wp_kses_post at write time (docblock note on get_mcp_url_setup_html +
	// enforced in provide_ai_connector_instructions). F095 brought the
	// producer in-plugin, but the guarantee is still enforced at the adapter
	// rather than assumed here — third parties can also feed this filter.
	const instructionsMap = state.methods.ai_connector_instructions || {};
	const rawInstructions = activeConnector
		? ( instructionsMap[ activeConnector.slug ] || '' )
		: '';
	const walkthroughHtml = rawInstructions
		? rawInstructions.replaceAll( '__DEVXPERT_MCP_URL__', escapeHtml( mcpUrl ) )
		: '';

	// Register the walkthrough panel to render BELOW the footer. Memoized so
	// useBelowFooter's effect only re-fires when the HTML actually changes
	// (switching connector pill or server) — avoids a set-state loop.
	// Guards: no panel when no server, no connectors, or empty walkthrough
	// map — the DCR-only fallback lives in the main content area above the
	// footer instead. Hook is called unconditionally to satisfy the Rules of
	// Hooks; early returns below are safe because this line always runs.
	const walkthroughNode = useMemo( () => {
		if ( ! server || connectors.length === 0 || ! walkthroughHtml ) {
			return null;
		}
		return (
			<div
				className="devxpert-mcp-connector-panel__setup-embed"
				/* eslint-disable-next-line react/no-danger */
				dangerouslySetInnerHTML={ { __html: walkthroughHtml } }
			/>
		);
	}, [ server, connectors.length, walkthroughHtml ] );
	useBelowFooter( walkthroughNode );

	if ( ! server ) {
		return (
			<Notice status="warning">
				{ __( 'No server selected.', 'devxpert-mcp' ) }
			</Notice>
		);
	}

	if ( connectors.length === 0 ) {
		return (
			<Notice status="info">
				{ __(
					'No AI connectors are available on this site.',
					'devxpert-mcp'
				) }
			</Notice>
		);
	}

	return (
		<div>
			<SetupRequiredGate />
			<div className="devxpert-picker">
			<div
				role="tablist"
				aria-label={ __( 'Connector providers', 'devxpert-mcp' ) }
				className="devxpert-picker__list"
			>
				{ connectors.map( ( c ) => {
					const isActive = c.slug === activeSlug;
					return (
						<button
							key={ c.slug }
							type="button"
							role="tab"
							aria-selected={ isActive }
							onClick={ () => setActiveSlug( c.slug ) }
							className="devxpert-picker__link"
						>
							{ c.name || c.slug }
						</button>
					);
				} ) }
			</div>

			{ activeConnector && (
				<div className="devxpert-picker__body">
					<h3 className="qs-panel-title">
						{ activeConnector.name || activeConnector.slug }
					</h3>
					<p className="qs-hint">
						{ __(
							'MCP URL to paste into your AI client:',
							'devxpert-mcp'
						) }
					</p>
					<CodeBlock variant="inline">{ mcpUrl }</CodeBlock>

					{ /* DCR-only fallback stays in the main content area (above the
					     footer) so operators on pre-F082 devxpert-pro versions still
					     see a helpful hint next to the URL. When the walkthrough map
					     IS populated, the rich panel replaces this notice and
					     renders BELOW the footer via useBelowFooter() — keeps the
					     primary Finish CTA visible without scrolling past a long
					     guide. */ }
					{ ! walkthroughHtml && (
						<Notice status="info">
							{ __(
								'This connector supports Dynamic Client Registration only. Paste the MCP URL above into your AI client and it will register itself. No manual credentials to generate.',
								'devxpert-mcp'
							) }
						</Notice>
					) }
				</div>
			) }
			</div>
		</div>
	);
};

export default Step10_ConnectorsDetail;
