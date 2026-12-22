/**
 * F069 — Step 6: Enable the server.
 *
 * Auto-skip case handled by App.jsx — when the server's DB `enabled` flag
 * is true (skips.skipEnable), App forwards step=6 → step=7 before this
 * component ever renders. So by the time we're here, the server is
 * definitively disabled.
 *
 * Footer layout: Back · Continue · Enable and continue
 *   - Continue          → advance without enabling (server stays disabled;
 *                          user can enable later from the server list)
 *   - Enable and continue → POST /step 6 enabled=true, refetch /state,
 *                          then App's auto-skip forwards past step 6
 *                          because state.servers[N].enabled just flipped
 *
 * No advance guard — Continue is always allowed. Enabling is optional; a
 * disabled server rejects every MCP request but that's a recoverable state.
 *
 * Visual pattern matches Step 4 / Step 8 — same "gate" grammar so all
 * server-lifecycle screens feel consistent (centered card, headline stat,
 * primary CTA in the footer, info notice below).
 *
 * @package Devxpert_MCP
 */

import { useCallback, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import useWizardState from '../hooks/useWizardState.js';
import { useFooterAction, useHideContinue } from '../hooks/useAdvanceGuard.js';


const Step6_EnableServer = () => {
	const { saveStep } = useWizardState();
	const [ enabling, setEnabling ] = useState( false );

	const handleEnableAndContinue = useCallback( async () => {
		setEnabling( true );
		try {
			// apply_step_6 sets $refresh_servers = true, so the response
			// already includes the freshly-enabled server row. State reducer
			// merges it, App.jsx recomputes skips, skipEnable flips to true,
			// and the auto-skip effect forwards past step 6 to step 7.
			// No manual router.advance() here to avoid the double-jump
			// race that Step 5 hit.
			await saveStep( 6, { enabled: true } );
		} finally {
			setEnabling( false );
		}
	}, [ saveStep ] );

	const footerAction = useMemo(
		() => ( {
			label: __( 'Enable and continue', 'devxpert-mcp' ),
			onClick: handleEnableAndContinue,
			isLoading: enabling,
			disabled: enabling,
		} ),
		[ handleEnableAndContinue, enabling ]
	);
	useFooterAction( footerAction );

	// Hide the wizard's built-in Continue button on this step. The only
	// legitimate forward path is "Enable and continue" — a disabled or
	// clickable-but-does-nothing Continue would just confuse users into
	// wondering why the wizard won't move. Back still works (they can
	// revise an earlier choice) and Enable and continue is the primary CTA.
	useHideContinue( true );

	return (
		<div>
			<h1 className="qs__step-title">
				{ __( 'Turn on the server', 'devxpert-mcp' ) }
			</h1>
			<p className="qs__step-subtitle">
				{ __(
					'This server is off, so it refuses every request, even from administrators. Enable it to accept connections from your AI clients.',
					'devxpert-mcp'
				) }
			</p>
			<p className="qs-hint">
				{ __(
					'Every server starts off so you can review its access and abilities first. You can turn it off again from the server list.',
					'devxpert-mcp'
				) }
			</p>
		</div>
	);
};

export default Step6_EnableServer;
