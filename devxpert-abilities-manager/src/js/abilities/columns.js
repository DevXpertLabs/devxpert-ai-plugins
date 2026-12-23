/**
 * Abilities list column preferences.
 *
 * Extracted from AbilitiesList.jsx in Feature 102 so both the list and its toolbar can read the
 * labels without importing a component, and so loadColumnPrefs() can be unit-tested directly
 * instead of through a wall of jest.mock() calls (task T017).
 *
 * @since 0.2.0
 */
import { __ } from '@wordpress/i18n';

// Category, toolset and type start hidden: the toolset list beside the table already groups the
// rows, and fewer columns leave room for the description. All three stay under "Columns".
export const COLUMN_DEFAULTS = {
	label: true,
	category: false,
	toolset: false,
	source: true,
	status: true,
	type: false,
	description: true,
	show_in_rest: true,
	mcp: true,
};

export const COLUMN_LABELS = {
	label: __('Name and provider', 'devxpert-abilities-manager'),
	category: __('Category', 'devxpert-abilities-manager'),
	toolset: __('Toolset', 'devxpert-abilities-manager'),
	source: __('Source', 'devxpert-abilities-manager'),
	status: __('Status', 'devxpert-abilities-manager'),
	type: __('Type', 'devxpert-abilities-manager'),
	description: __('Description', 'devxpert-abilities-manager'),
	show_in_rest: __('Show in REST', 'devxpert-abilities-manager'),
	mcp: __('MCP', 'devxpert-abilities-manager'),
};

// v2: the table's columns changed, so preferences saved for the old layout are not reused.
export const LS_KEY = 'devxpert_abilities_columns_v2';

export function loadColumnPrefs() {
	try {
		const saved = JSON.parse(localStorage.getItem(LS_KEY) || '{}');
		const result = { ...COLUMN_DEFAULTS };
		Object.keys(COLUMN_DEFAULTS).forEach((key) => {
			if (key in saved) {
				result[key] = !!saved[key];
			}
		});
		return result;
	} catch {
		return { ...COLUMN_DEFAULTS };
	}
}
