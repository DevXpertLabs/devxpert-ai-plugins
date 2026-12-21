/**
 * F069 — Wizard shell (header + progress bar + content pane + footer).
 *
 * Feature 069 T028 + T029 — Shared chrome for every step:
 *   - Header: logo + "Connect via Devxpert" title + "Exit setup" link right-aligned.
 *   - Progress bar: role="progressbar" + aria-valuenow / aria-valuemin /
 *     aria-valuemax for WCAG 2.1 AA (FR-010a). Fill width = displayIndex/
 *     totalSteps × 100%.
 *   - Content pane: children rendered inside a scrollable region. On
 *     step change, focus moves to the first focusable element (FR-010a),
 *     and the new step label is announced via aria-live="polite".
 *   - Footer: Back button (disabled on step 1); Continue button
 *     (label swaps to "Finish" on step 5; hidden on 'done').
 *
 * @package Devxpert_MCP
 */

import { useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

const STEP_TITLES = {
	'1': __( 'Choose a server', 'devxpert-mcp' ),
	'2': __( 'Create a new server', 'devxpert-mcp' ),
	'3': __( 'Choose access', 'devxpert-mcp' ),
	'4': __( 'Enable Abilities Manager', 'devxpert-mcp' ),
	'5': __( 'Enable abilities', 'devxpert-mcp' ),
	'6': __( 'Enable server', 'devxpert-mcp' ),
	'7': __( 'Choose how to connect', 'devxpert-mcp' ),
	'10': __( 'Paste a link', 'devxpert-mcp' ),
	'11': __( 'Add it to a config file', 'devxpert-mcp' ),
	'12': __( 'Run one npm command', 'devxpert-mcp' ),
	'13': __( 'Connect through WP-CLI', 'devxpert-mcp' ),
	'done': __( 'Setup is finished', 'devxpert-mcp' ),
};

const StepLayout = ( {
	step,
	displayIndex,
	totalSteps,
	isLoading,
	canAdvance,
	footerAction,
	hideContinue,
	belowFooter,
	onBack,
	onAdvance,
	onExit,
	children,
} ) => {
	const bootstrap = window.devxpertMcpQuickConnect || {};
	const contentRef = useRef( null );
	const liveRef = useRef( null );

	// On a step change, move focus to the step's heading so a keyboard or screen
	// reader user starts at the top of the new step (FR-010a).
	useEffect( () => {
		const title = contentRef.current?.querySelector( 'h1' );
		if ( title ) {
			title.setAttribute( 'tabindex', '-1' );
			title.focus();
		}
	}, [ step ] );

	// ARIA live-region announcement (FR-010a) — announce step changes to
	// assistive tech. Small delay so the announcement fires AFTER focus
	// settles, avoiding a double-announcement.
	useEffect( () => {
		if ( ! liveRef.current ) {
			return;
		}
		const title = STEP_TITLES[ step ] || step;
		const message =
			step === 'done'
				? title
				: /* translators: 1: current step number, 2: total steps, 3: step title */
				  __( 'Step %1$d of %2$d, %3$s', 'devxpert-mcp' )
						.replace( '%1$d', String( displayIndex ) )
						.replace( '%2$d', String( totalSteps ) )
						.replace( '%3$s', title );
		liveRef.current.textContent = '';
		const t = setTimeout( () => {
			if ( liveRef.current ) {
				liveRef.current.textContent = message;
			}
		}, 100 );
		return () => clearTimeout( t );
	}, [ step, displayIndex, totalSteps ] );

	const progressPct = Math.min(
		100,
		Math.max( 0, Math.round( ( displayIndex / totalSteps ) * 100 ) )
	);

	const backDisabled = step === '1' || step === 'done';
	const isDone = step === 'done';
	// Terminal detail steps — after these, Continue → Finish → done.
	const isLast = [ '10', '11', '12', '13' ].includes( step );

	const continueLabel = isLast
		? __( 'Finish', 'devxpert-mcp' )
		: __( 'Continue', 'devxpert-mcp' );

	// Any async in flight (wizard-level saveStep/refetch/complete OR the
	// current step's registered footerAction). Drives BOTH the full-screen
	// pulsing-logo overlay AND the disabled state of all three footer
	// buttons. Consolidating loading UI into one full-screen overlay means:
	//   - Continue / Back / footerAction all share the same "please wait"
	//     signal — no more three-way inconsistency between inline spinners
	//   - The pulsing brand icon is more legible than a tiny button spinner
	//   - Overlay blocks all interaction, preventing the double-fire and
	//     mid-request-back-click races we used to defend against per-button
	// A step may register one footer action or several (Step 9 pairs
	// "Reload — I installed it" with "Open plugin installer" so all three
	// buttons sit on one row). Normalize to an array so the render path and
	// the busy/locked math don't need two shapes.
	const footerActions = footerAction
		? [].concat( footerAction ).filter( Boolean )
		: [];
	const loadingAction = footerActions.find( ( a ) => a.isLoading );
	const busy = isLoading || !! loadingAction;

	return (
		<>
			{ busy && bootstrap.iconUrl && (
				<div
					className="qs__initial-loading qs__initial-loading--overlay"
					role="alert"
					aria-live="assertive"
					aria-busy="true"
				>
					<img
						className="qs__initial-loading-icon"
						src={ bootstrap.iconUrl }
						alt=""
						aria-hidden="true"
					/>
					<span className="qs__sr-only">
						{ loadingAction?.label
							? loadingAction.label
							: __( 'Saving…', 'devxpert-mcp' ) }
					</span>
				</div>
			) }

			<div
				className="qs__progress"
				role="progressbar"
				aria-valuenow={ displayIndex }
				aria-valuemin={ 1 }
				aria-valuemax={ totalSteps }
				aria-label={ __( 'Wizard progress', 'devxpert-mcp' ) }
			>
				<span
					className="qs__progress-fill"
					style={ { width: `${ progressPct }%` } }
				/>
			</div>

			<header className="qs__header">
				<span className="qs__header-title">Devxpert</span>
				{ ! isDone && (
					<span className="qs__header-count">
						{ sprintf(
							/* translators: 1: current step number, 2: number of steps. */
							__( 'Step %1$d of %2$d', 'devxpert-mcp' ),
							displayIndex,
							totalSteps
						) }
					</span>
				) }
				{ ! isDone && (
					<a
						className="qs__header-exit"
						href="#"
						onClick={ ( e ) => {
							e.preventDefault();
							onExit?.();
						} }
					>
						{ __( 'Exit setup', 'devxpert-mcp' ) }
					</a>
				) }
			</header>

			<div className="qs__content" ref={ contentRef }>
				{ /* The four method screens carry no heading of their own. */ }
				{ isLast && (
					<h1 className="qs__step-title">{ STEP_TITLES[ step ] }</h1>
				) }
				{ children }

				{ ! isDone && ( () => {
					// Loading UI is the full-screen overlay above the wrap.
					// All three footer buttons stay locked while `busy` so
					// the user can't double-fire an install, click Back
					// mid-request and orphan the in-flight write, or click
					// Continue and race the auto-skip effect.
					const backLocked = backDisabled || busy;
					const continueLocked =
						! canAdvance ||
						busy ||
						footerActions.some( ( a ) => a.disabled );
					const isLocked = ( a ) => !! a.disabled || !! a.isLoading;

					return (
						<footer className="qs__footer">
							<button
								type="button"
								className="qs-btn qs-btn--secondary"
								disabled={ backLocked }
								aria-disabled={ backLocked }
								onClick={ backLocked ? undefined : onBack }
							>
								{ __( 'Back', 'devxpert-mcp' ) }
							</button>
							{ /* When a step registers a footerAction (Step 5's
							     "Enable all and continue"), Continue collapses
							     to secondary so the primary blue button is the
							     recommended combined action. Otherwise Continue
							     stays primary.
							     Step 6 hides Continue entirely via
							     useHideContinue(true) — the only legitimate
							     forward path there is "Enable & Continue", and
							     a disabled Continue would just invite confused
							     clicking. */ }
							{ ! hideContinue && (
								<button
									type="button"
									className={
										footerActions.length
											? 'qs-btn qs-btn--secondary'
											: 'qs-btn'
									}
									aria-disabled={ continueLocked }
									onClick={ continueLocked ? undefined : onAdvance }
								>
									{ continueLabel }
								</button>
							) }
							{ /* A footerAction carrying `href` renders as a real
							     anchor rather than a button. Browsers block
							     window.open() popups in plenty of setups (and
							     silently — the user just sees a dead button),
							     but they never block a genuine link. Used by
							     Step 8's "Open plugin installer", which has to
							     reach wp-admin in a new tab while leaving the
							     wizard tab parked where it is. */ }
							{ footerActions.map( ( action ) => {
								const locked = isLocked( action );
								const className =
									'secondary' === action.variant
										? 'qs-btn qs-btn--secondary'
										: 'qs-btn';

								// An action carrying `href` renders as a real
								// anchor rather than a button. Browsers block
								// window.open() popups in plenty of setups (and
								// silently — the user just sees a dead button),
								// but they never block a genuine link. Used by
								// Step 9's "Open plugin installer", which
								// has to reach wp-admin in a new tab while
								// leaving the wizard tab parked where it is.
								return action.href ? (
									<a
										key={ action.label }
										className={ className }
										href={ action.href }
										target={ action.target || '_self' }
										rel={
											'_blank' === action.target
												? 'noopener noreferrer'
												: undefined
										}
										aria-disabled={ locked }
										onClick={ action.onClick }
									>
										{ action.label }
									</a>
								) : (
									<button
										key={ action.label }
										type="button"
										className={ className }
										aria-disabled={ locked }
										onClick={
											locked ? undefined : action.onClick
										}
									>
										{ action.label }
									</button>
								);
							} ) }
						</footer>
					);
				} )() }

				{ /* Optional supplemental content the step wants to render AFTER
				     the footer — long walkthroughs, reference material. Kept
				     inside qs__content so it scrolls with the pane and picks up
				     the standard content padding, but rendered below Back /
				     Finish so the primary CTA is not pushed below the fold.
				     Used by Step 10's per-connector "How to connect" panel. */ }
				{ ! isDone && belowFooter }
			</div>

			{ /* ARIA live region — visually hidden, screen-reader announces on update */ }
			<div
				className="qs__sr-only"
				ref={ liveRef }
				aria-live="polite"
				aria-atomic="true"
			/>
		</>
	);
};

export default StepLayout;
