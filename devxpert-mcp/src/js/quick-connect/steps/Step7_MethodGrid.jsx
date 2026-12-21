/**
 * F069 — Step 7: connection method picker (2×2 grid).
 *
 * Renders four method cards (Connectors, MCP Client, npm, WP-CLI). Picking
 * a card saves `method` to the scratchpad and advances the wizard — no
 * more inline expansion. The detail screen lives in a dedicated step:
 *   - connectors → step 10
 *   - client     → step 11
 *   - npm        → step 12
 *   - wpcli      → step 13
 *
 * All four cards are always selectable. F095 removed the two gate steps that
 * used to sit between this grid and the Connectors detail screen: connectors
 * is a free capability now, so there is nothing left to gate on.
 *
 * Advance guard: canAdvance = wizardState.method !== null. Picking a card
 * both saves the choice AND advances, so the plain Continue button is a
 * belt-and-braces path for users who pick and then return via Back.
 *
 * @package Devxpert_MCP
 */

import { useCallback, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import RadioCard from '../components/RadioCard.jsx';
import useWizardState from '../hooks/useWizardState.js';
import useAdvanceGuard from '../hooks/useAdvanceGuard.js';


const METHODS = [
	{
		key: 'connectors',
		title: __( 'Paste a link', 'devxpert-mcp' ),
		description: __(
			'For Claude, ChatGPT, Gemini, Grok and Cursor. You approve it on a WordPress screen.',
			'devxpert-mcp'
		),
	},
	{
		key: 'client',
		title: __( 'Config file', 'devxpert-mcp' ),
		description: __(
			'For desktop apps and code editors. Uses an application password.',
			'devxpert-mcp'
		),
	},
	{
		key: 'npm',
		title: __( 'npm command', 'devxpert-mcp' ),
		description: __(
			'For the terminal. One command does the setup.',
			'devxpert-mcp'
		),
	},
	{
		key: 'wpcli',
		title: __( 'WP-CLI', 'devxpert-mcp' ),
		description: __(
			'For a client on the same machine as this site. No password needed.',
			'devxpert-mcp'
		),
	},
];

const Step7_MethodGrid = () => {
	const { state, saveStep } = useWizardState();
	const chosenMethod = state.wizardState.method;
	// F095 — unconditional. The badge used to appear only while devxpert-pro
	// was inactive, as a nudge toward the paid add-on. Connectors is free now,
	// so it is simply the recommended way to connect.
	const [ picking, setPicking ] = useState( null );

	useAdvanceGuard( chosenMethod !== null );

	// Pick just SELECTS the method (highlights the card, enables the
	// Continue button) — it deliberately does NOT auto-advance. Users found
	// the auto-jump jarring: clicking a card would instantly whisk them off
	// step 7 with no chance to compare options or read the description.
	//
	// Advance now happens via the shared Continue button in the footer,
	// which calls App.jsx's handleContinue → router.advance({ skips }).
	// By the time the user clicks Continue, state.wizardState.method has
	// propagated and App's memoized `skips` is fresh — no stale-closure
	// race that would need locally-computed skips here.
	const handlePick = useCallback( async ( methodKey ) => {
		setPicking( methodKey );
		try {
			await saveStep( 7, { method: methodKey } );
		} finally {
			setPicking( null );
		}
	}, [ saveStep ] );

	return (
		<div>
			<h1 className="qs__step-title">
				{ __( 'How do you want to connect?', 'devxpert-mcp' ) }
			</h1>
			<p className="qs__step-subtitle">
				{ __(
					'You can add other ways later from the server\'s Connect section.',
					'devxpert-mcp'
				) }
			</p>

			<div
				role="radiogroup"
				aria-label={ __(
					'Connection methods',
					'devxpert-mcp'
				) }
			>
				{ METHODS.map( ( m ) => {
					const isConnectors = m.key === 'connectors';
					const isPicking = picking === m.key;

					return (
						<RadioCard
							key={ m.key }
							name="qs-method"
							value={ m.key }
							selected={ chosenMethod === m.key }
							onSelect={
								isPicking ? undefined : () => handlePick( m.key )
							}
							title={
								<>
									{ m.title }
									{ isConnectors && (
										<span className="qs-card__badge">
											{ __( 'Recommended', 'devxpert-mcp' ) }
										</span>
									) }
								</>
							}
							subtitle={ m.description }
						/>
					);
				} ) }
			</div>
		</div>
	);
};

export default Step7_MethodGrid;
