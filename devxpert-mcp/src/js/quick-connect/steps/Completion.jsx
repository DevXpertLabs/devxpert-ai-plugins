/**
 * F069 T040 — Completion screen.
 *
 * Renders after Step 5's Finish button fires POST /complete + navigates
 * to ?step=done. Summarises the four wizard choices + three CTAs.
 *
 * Continue button is hidden by StepLayout when step === 'done' (per FR-024).
 *
 * @package Devxpert_MCP
 */

import { useMemo, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { CheckIcon } from '../components/icons.jsx';
import useWizardState from '../hooks/useWizardState.js';
import useWizardRouter from '../hooks/useWizardRouter.js';

const METHOD_LABELS = {
	connectors: 'One-click OAuth (Connectors)',
	client: 'MCP Client (npx bridge)',
	npm: 'npm CLI',
	wpcli: 'WP-CLI (STDIO)',
};

const Completion = () => {
	const { state, complete, refetch } = useWizardState();
	const router = useWizardRouter();
	const bootstrap = window.devxpertMcpQuickConnect || {};

	// Fire /complete once on mount to clear the scratchpad server-side.
	// If the user then clicks "Set up another server" we refetch state so
	// they start fresh.
	useEffect( () => {
		complete();
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps

	const server = useMemo(
		() =>
			state.servers.find( ( s ) => s.id === state.wizardState.server_id ),
		[ state.servers, state.wizardState.server_id ]
	);

	const summaryRows = [
		{
			label: __( 'Server', 'devxpert-mcp' ),
			value: server ? server.name : '—',
		},
		{
			label: __( 'Access', 'devxpert-mcp' ),
			value: state.wizardState.access_saved
				? __( 'Rule configured', 'devxpert-mcp' )
				: __( 'Administrators only (default)', 'devxpert-mcp' ),
		},
		{
			label: __( 'Abilities', 'devxpert-mcp' ),
			// Prefer the DB-authoritative enabledForServer count over the
			// scratchpad flag — the user may have enabled abilities from
			// the "Configure abilities one-by-one" tab (which bypasses
			// abilities_saved), and either way the count reflects reality.
			value:
				state.abilities.enabledForServer !== null &&
				state.abilities.enabledForServer > 0
					? /* translators: 1: enabled ability count, 2: total available */
					  __( '%1$d of %2$d enabled', 'devxpert-mcp' )
							.replace( '%1$d', String( state.abilities.enabledForServer ) )
							.replace( '%2$d', String( state.abilities.total ) )
					: __( 'None enabled', 'devxpert-mcp' ),
		},
		{
			label: __( 'Connected via', 'devxpert-mcp' ),
			value: METHOD_LABELS[ state.wizardState.method ] || '—',
		},
	];

	const gotoServer = () => {
		if ( bootstrap.adminUrl && server ) {
			window.location.href = `${ bootstrap.adminUrl }&action=edit&server=${ server.id }`;
		}
	};

	const setupAnother = async () => {
		await refetch();
		router.goTo( '1' );
	};

	return (
		<div className="qs-done">
			<div className="qs-done__mark" aria-hidden="true">
				<CheckIcon size={ 32 } />
			</div>

			<h2 className="qs__step-title">
				{ __( "You're all set!", 'devxpert-mcp' ) }
			</h2>

			<dl className="qs-done__summary">
				{ summaryRows.map( ( row ) => (
					<div key={ row.label } className="qs-done__row">
						<dt>{ row.label }</dt>
						<dd>{ row.value }</dd>
					</div>
				) ) }
			</dl>

			<div className="qs-done__actions">
				<button
					type="button"
					className="qs-btn"
					onClick={ gotoServer }
					disabled={ ! server }
				>
					{ __( 'Go to server dashboard', 'devxpert-mcp' ) }
				</button>
				<button
					type="button"
					className="qs-btn qs-btn--secondary"
					onClick={ setupAnother }
				>
					{ __( 'Set up another server', 'devxpert-mcp' ) }
				</button>
				<button
					type="button"
					className="qs-btn qs-btn--link"
					onClick={ router.exit }
				>
					{ __( 'Dismiss', 'devxpert-mcp' ) }
				</button>
			</div>

			<p className="qs-done__note">
				{ __(
					'You can re-run this wizard anytime from the top admin bar.',
					'devxpert-mcp'
				) }
			</p>
		</div>
	);
};

export default Completion;
