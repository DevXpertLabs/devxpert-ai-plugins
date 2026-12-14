/**
 * AccessModePanel — the one switch that governs every database ability.
 *
 * @package Zoctech_Abilities_Manager
 * @since   0.0.45
 */

import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

// Copy per mode. Kept here rather than server-side because it is UI prose, but the mode LIST comes
// from the server so the two cannot disagree about what is valid.
const DESCRIPTIONS = {
	unrestricted: __(
		'Reads and writes both allowed. This is how the database abilities have always behaved.',
		'zoctech-abilities-manager'
	),
	'read-only': __(
		'Reads allowed, writes refused. Reads also run inside a read-only transaction, so the database server itself rejects a write however the query is written — not just a check we perform.',
		'zoctech-abilities-manager'
	),
	off: __(
		'No database ability runs. They stay listed so an assistant can see they exist and be told why they are unavailable, rather than appearing broken.',
		'zoctech-abilities-manager'
	),
};

const LABELS = {
	unrestricted: __( 'Unrestricted', 'zoctech-abilities-manager' ),
	'read-only': __( 'Read-only', 'zoctech-abilities-manager' ),
	off: __( 'Off', 'zoctech-abilities-manager' ),
};

const AccessModePanel = ( { data, onSave } ) => {
	const [ mode, setMode ]     = useState( data.policy.mode );
	const [ saving, setSaving ] = useState( false );
	const [ status, setStatus ] = useState( '' );

	useEffect( () => {
		setMode( data.policy.mode );
	}, [ data ] );

	const doSave = () => {
		setSaving( true );
		setStatus( '' );
		onSave( { mode } )
			.then( () => {
				setSaving( false );
				setStatus( __( 'Saved.', 'zoctech-abilities-manager' ) );
			} )
			.catch( ( err ) => {
				setSaving( false );
				setStatus( err.message || __( 'Save failed.', 'zoctech-abilities-manager' ) );
			} );
	};

	const dirty = mode !== data.policy.mode;

	return (
		<div className="zoctech-db-panel">
			<h2>{ __( 'Access mode', 'zoctech-abilities-manager' ) }</h2>

			{ ( data.modes || [] ).map( ( value ) => (
				<p key={ value } className="zoctech-db-panel__mode">
					<label>
						<input
							type="radio"
							name="zoctech-db-mode"
							value={ value }
							checked={ mode === value }
							onChange={ () => setMode( value ) }
						/>
						<strong>{ LABELS[ value ] || value }</strong>
					</label>
					<span className="description zoctech-db-panel__mode-desc">
						{ DESCRIPTIONS[ value ] || '' }
					</span>
				</p>
			) ) }

			<p>
				<button
					type="button"
					className="button button-primary"
					disabled={ saving || ! dirty }
					onClick={ doSave }
				>
					{ saving ? __( 'Saving…', 'zoctech-abilities-manager' ) : __( 'Save access mode', 'zoctech-abilities-manager' ) }
				</button>
				{ status && <span className="zoctech-db-panel__status"> { status }</span> }
			</p>
		</div>
	);
};

export default AccessModePanel;
