/**
 * F069 — Step 12: npm detail (npx command).
 *
 * Only shown when user picked "npm" on Step 7.
 *
 * Reads state.methods.npm (populated by T020). Iterates over the DTO
 * list — currently 1 built-in method (`npx -y @devxpert/mcp-manager
 * --siteurl=... --server=...`) but any future npm methods added via the
 * ConnectionMethodRegistry filter auto-render as additional code blocks.
 *
 * @package Devxpert_MCP
 */

import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import CodeBlock from '../components/CodeBlock.jsx';
import Notice from '../components/Notice.jsx';
import SetupRequiredGate from '../components/SetupRequiredGate.jsx';
import useWizardState from '../hooks/useWizardState.js';

const Step12_NpmDetail = () => {
	const { state } = useWizardState();
	const bootstrap = window.devxpertMcpQuickConnect || {};
	const npmMethods = state.methods.npm || [];

	const server = useMemo(
		() =>
			state.servers.find( ( s ) => s.id === state.wizardState.server_id ),
		[ state.servers, state.wizardState.server_id ]
	);

	if ( ! server ) {
		return (
			<Notice status="warning">
				{ __( 'No server selected.', 'devxpert-mcp' ) }
			</Notice>
		);
	}

	if ( npmMethods.length === 0 ) {
		return (
			<Notice status="warning">
				{ __( 'No npm methods registered.', 'devxpert-mcp' ) }
			</Notice>
		);
	}

	return (
		<div>
			<SetupRequiredGate />
			<span className="qs-group-label">
				{ __( 'Command', 'devxpert-mcp' ) }
			</span>

			{ npmMethods.map( ( m, idx ) => {
				// Prefer the DTO's `command` field; if absent, compose a default.
				const command =
					m.command ||
					`npx -y @devxpert/mcp-manager --siteurl=${ bootstrap.siteUrl } --server=${ server.slug }`;
				return (
					<CodeBlock key={ m.slug || idx } variant="inline">
						{ command }
					</CodeBlock>
				);
			} ) }

			<div className="qs-facts">
				<div className="qs-facts__row">
					<strong>
						{ __( 'Site URL', 'devxpert-mcp' ) }
					</strong>
					<code>
						{ bootstrap.siteUrl }
					</code>
				</div>
				<div className="qs-facts__row">
					<strong>
						{ __( 'Server', 'devxpert-mcp' ) }
					</strong>
					<code>
						{ server.slug }
					</code>
				</div>
			</div>

			<p className="qs-hint">
				{ __(
					'The CLI prompts for an Application Password on first run and stores it in your OS keychain.',
					'devxpert-mcp'
				) }
			</p>
		</div>
	);
};

export default Step12_NpmDetail;
