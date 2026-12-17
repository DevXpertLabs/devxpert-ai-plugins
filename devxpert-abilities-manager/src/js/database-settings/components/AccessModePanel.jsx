/**
 * AccessModePanel — the one switch that governs every database ability.
 *
 * @package Devxpert_Abilities_Manager
 * @since   0.0.45
 */

import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

// Copy per mode. Kept here rather than server-side because it is UI prose, but the mode LIST comes
// from the server so the two cannot disagree about what is valid.
const DESCRIPTIONS = {
	unrestricted: __(
		'Reads and writes both allowed. This is how the database abilities have always behaved.',
		'devxpert-abilities-manager'
	),
	'read-only': __(
		'Reads allowed, writes refused. Reads also run inside a read-only transaction, so the database server itself rejects a write however the query is written — not just a check we perform.',
		'devxpert-abilities-manager'
	),
	off: __(
		'No database ability runs. They stay listed so an assistant can see they exist and be told why they are unavailable, rather than appearing broken.',
		'devxpert-abilities-manager'
	),
};

const LABELS = {
	unrestricted: __( 'Unrestricted', 'devxpert-abilities-manager' ),
	'read-only': __( 'Read-only', 'devxpert-abilities-manager' ),
	off: __( 'Off', 'devxpert-abilities-manager' ),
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
				setStatus( __( 'Saved.', 'devxpert-abilities-manager' ) );
			} )
			.catch( ( err ) => {
				setSaving( false );
				setStatus( err.message || __( 'Save failed.', 'devxpert-abilities-manager' ) );
			} );
	};

	const dirty = mode !== data.policy.mode;

	return (
		<div className="devxpert-db-panel">
			<h2>{ __( 'Access mode', 'devxpert-abilities-manager' ) }</h2>

			{ ( data.modes || [] ).map( ( value ) => (
				<p key={ value } className="devxpert-db-panel__mode">
					<label>
						<input
							type="radio"
							name="devxpert-db-mode"
							value={ value }
							checked={ mode === value }
							onChange={ () => setMode( value ) }
						/>
						<strong>{ LABELS[ value ] || value }</strong>
					</label>
					<span className="description devxpert-db-panel__mode-desc">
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
					{ saving ? __( 'Saving…', 'devxpert-abilities-manager' ) : __( 'Save access mode', 'devxpert-abilities-manager' ) }
				</button>
				{ status && <span className="devxpert-db-panel__status"> { status }</span> }
			</p>
		</div>
	);
};

export default AccessModePanel;
