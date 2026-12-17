/**
 * MCP Manager Abilities tab — "Action" column extension.
 *
 * Consumes the sibling `devxpert-mcp` plugin's public JS filter
 * `devxpertMcp.abilities.fields` (documented at
 * `devxpert-mcp/docs/abilities-tab-js-filters.md`) and appends a
 * right-most Action column with an Edit deep-link into this plugin's
 * Custom Abilities edit view (URL scheme owned by Feature 043).
 *
 * @since 0.0.6
 */
import { addFilter } from '@wordpress/hooks';
import { createElement } from '@wordpress/element';
import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

const baseEditUrl =
	window.devxpertAbilitiesManagerMcpExtension?.editBaseUrl ||
	'admin.php?page=devxpert-abilities-manager';

addFilter(
	'devxpertMcp.abilities.fields',
	'devxpert/action-edit',
	(fields) => [
		...fields,
		{
			id: 'aam_action',
			label: __('Action', 'devxpert-abilities-manager'),
			enableSorting: false,
			enableHiding: false,
			render: ({ item }) =>
				createElement(
					Button,
					{
						variant: 'secondary',
						size: 'small',
						href: addQueryArgs(baseEditUrl, {
							action: 'edit',
							slug: item.slug,
						}),
						target: '_blank',
						rel: 'noopener noreferrer',
					},
					__('Edit', 'devxpert-abilities-manager')
				),
		},
	]
);
