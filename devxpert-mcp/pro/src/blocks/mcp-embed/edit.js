/**
 * Editor UI for the MCP Connection Guide block.
 *
 * The block is server-rendered, because the licence gate and mcp-manager's
 * Access Control have to be evaluated per request rather than baked into post
 * content at save time. So the editor shows the configuration and a short
 * explanation instead of a live preview — a preview here would either leak
 * output the viewer is not entitled to see, or go stale the moment a server's
 * toggles change.
 */

import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, TextControl, SelectControl, Notice } from '@wordpress/components';

const CATEGORIES = [
	{ label: __( 'MCP Clients', 'devxpert-pro' ), value: 'client' },
	{ label: __( 'NPM Methods', 'devxpert-pro' ), value: 'npm' },
	{ label: __( 'AI Connectors', 'devxpert-pro' ), value: 'ai_connector' },
];

export default function Edit( { attributes, setAttributes } ) {
	const { server, category, slug } = attributes;
	const blockProps = useBlockProps();

	const categoryLabel =
		CATEGORIES.find( ( item ) => item.value === category )?.label || category;

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Connection guide', 'devxpert-pro' ) }>
					<TextControl
						label={ __( 'Server slug', 'devxpert-pro' ) }
						help={ __(
							'The slug of the MCP server to publish. Required.',
							'devxpert-pro'
						) }
						value={ server }
						onChange={ ( value ) => setAttributes( { server: value } ) }
						__nextHasNoMarginBottom
					/>
					<SelectControl
						label={ __( 'Category', 'devxpert-pro' ) }
						value={ category }
						options={ CATEGORIES }
						onChange={ ( value ) => setAttributes( { category: value } ) }
						__nextHasNoMarginBottom
					/>
					<TextControl
						label={ __( 'Single method slug (optional)', 'devxpert-pro' ) }
						help={ __(
							'Leave empty to show every enabled method in the category.',
							'devxpert-pro'
						) }
						value={ slug }
						onChange={ ( value ) => setAttributes( { slug: value } ) }
						__nextHasNoMarginBottom
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>
				{ ! server ? (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'Set a server slug in the block settings — nothing renders until then.',
							'devxpert-pro'
						) }
					</Notice>
				) : (
					<Notice status="info" isDismissible={ false }>
						{ __( 'MCP Connection Guide', 'devxpert-pro' ) }
						{ ': ' }
						<strong>{ server }</strong>
						{ ' — ' }
						{ categoryLabel }
						{ slug ? ` (${ slug })` : '' }
						<br />
						{ __(
							'Rendered on the front end for visitors allowed to reach this server, showing only the methods enabled on its Embeds tab.',
							'devxpert-pro'
						) }
					</Notice>
				) }
			</div>
		</>
	);
}
