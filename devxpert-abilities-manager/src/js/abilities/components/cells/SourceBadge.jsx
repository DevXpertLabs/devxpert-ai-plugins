/**
 * Source cell: where an ability comes from, as a plain word.
 *
 * Custom abilities (made on this site) are set in ink so they stand out; abilities a plugin, theme
 * or core registers are grey. No filled background: status and origin are words here.
 *
 * @since 0.2.0
 */
import { __ } from '@wordpress/i18n';

const SOURCE_LABELS = {
	db: __('Custom', 'devxpert-abilities-manager'),
	plugin: __('Plugin', 'devxpert-abilities-manager'),
	core: __('Core', 'devxpert-abilities-manager'),
	theme: __('Theme', 'devxpert-abilities-manager'),
};

/**
 * SourceBadge component.
 *
 * @param {Object} props
 * @param {string} props.source Ability source value.
 * @return {JSX.Element}
 */
export default function SourceBadge({ source }) {
	const key = source in SOURCE_LABELS ? source : 'db';
	return (
		<span className={`source-word source-word--${key}`}>
			{SOURCE_LABELS[key]}
		</span>
	);
}
