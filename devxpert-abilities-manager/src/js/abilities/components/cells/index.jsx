/**
 * Abilities table cell renderers.
 *
 * Status, source and visibility are shown as words (green, grey or red text), and identifiers as
 * plain code text, never as filled pills. The ability's name and slug share one cell: the name is
 * what people scan for, the slug is what they copy.
 *
 * SourceBadge is re-exported here so consumers have a single import site for cells.
 *
 * @since 0.2.0
 */
import { __ } from '@wordpress/i18n';

export { default as SourceBadge } from './SourceBadge';

const SLUG_PREFIX = 'devxpert/';

/**
 * The ability's name, with its slug and provider underneath.
 *
 * @param {Object}  props           Component props.
 * @param {Object}  props.item      Ability row.
 * @param {boolean} props.showLabel Whether the "Label" column preference is on.
 * @return {JSX.Element} Cell content.
 */
export function AbilityCell({ item, showLabel = true }) {
	return (
		<div className="ability-cell">
			{showLabel && (
				<span className="ability-cell__name">{item.label || '—'}</span>
			)}
			<SlugCell item={item} />
			{showLabel && item.provider && (
				<span className="ability-cell__by">
					{__('by', 'devxpert-abilities-manager')} {item.provider}
				</span>
			)}
		</div>
	);
}

export function SlugCell({ item }) {
	const slug = item.ability_slug || '';
	const hasPrefix = slug.startsWith(SLUG_PREFIX);
	const dimPart = hasPrefix ? SLUG_PREFIX : '';
	const namePart = hasPrefix ? slug.slice(SLUG_PREFIX.length) : slug;
	return (
		<div className="slug-cell">
			{dimPart && <span className="slug-dim">{dimPart}</span>}
			<span className="slug-name">{namePart}</span>
		</div>
	);
}

export function CategoryCell({ item }) {
	if (!item.category) {
		return <span>—</span>;
	}
	return <code className="cell-code">{item.category}</code>;
}

export function StatusCell({ item }) {
	const isCustom = 'db' === (item.source || 'db');
	if (isCustom) {
		return 'publish' === item.status ? (
			<span className="state state--on">
				{__('Enabled', 'devxpert-abilities-manager')}
			</span>
		) : (
			<span className="state state--off">
				{__('Disabled', 'devxpert-abilities-manager')}
			</span>
		);
	}
	const sa = item.site_allowed;
	if (true === sa || 1 === sa) {
		return (
			<span className="state state--on">
				{__('Allowed', 'devxpert-abilities-manager')}
			</span>
		);
	}
	if (false === sa || 0 === sa) {
		return (
			<span className="state state--blocked">
				{__('Blocked', 'devxpert-abilities-manager')}
			</span>
		);
	}
	return (
		<span className="state state--default">
			{__('Default', 'devxpert-abilities-manager')}
		</span>
	);
}

const TYPE_MAP = {
	noop: { label: 'noop' },
	filter_hook: { label: 'filter_hook' },
	wp_remote_post: { label: 'wp_remote_post' },
	php_code: { label: 'php_code' },
};

export function TypeCell({ item }) {
	const type = item.callback_type || item._registry?.callback_type;
	if (!type) {
		return <span>—</span>;
	}
	const { label } = TYPE_MAP[type] || TYPE_MAP.noop;
	return <code className="cell-code">{label}</code>;
}

export function ToolsetCell({ item }) {
	const group = item.tab_group || '';

	if (!group) {
		return <span>—</span>;
	}

	return <code className="cell-code">toolset/{group}</code>;
}

export function McpCell({ item }) {
	return item.show_in_mcp ? (
		<span className="state state--on">
			{__('Yes', 'devxpert-abilities-manager')}
		</span>
	) : (
		<span className="state state--off">
			{__('No', 'devxpert-abilities-manager')}
		</span>
	);
}

export function DescriptionCell({ item }) {
	const desc = item.description || item._registry?.description || '';
	if (!desc) {
		return <span>—</span>;
	}
	// Two lines at most, clipped by CSS (`.ability-desc`); the full text stays in the tooltip.
	return (
		<span className="ability-desc" title={desc}>
			{desc}
		</span>
	);
}

export function ShowInRestCell({ item }) {
	const val = item.show_in_rest ?? item._registry?.show_in_rest ?? false;
	return val ? (
		<span className="state state--on">
			{__('Yes', 'devxpert-abilities-manager')}
		</span>
	) : (
		<span className="state state--off">
			{__('No', 'devxpert-abilities-manager')}
		</span>
	);
}
