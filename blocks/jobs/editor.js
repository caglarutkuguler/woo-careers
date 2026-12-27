( function ( blocks, element, blockEditor, components, ServerSideRender, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType( 'meg-careers/jobs', {
		edit: function ( props ) {
			var a = props.attributes;

			return el(
				'div',
				blockEditor.useBlockProps(),
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Job list', 'meg-careers' ) },
						el( components.ToggleControl, {
							__nextHasNoMarginBottom: true,
							label: __( 'Show filters', 'meg-careers' ),
							checked: a.showFilters,
							onChange: function ( v ) { props.setAttributes( { showFilters: v } ); }
						} ),
						el( components.TextControl, {
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
							type: 'number',
							min: 1,
							max: 50,
							label: __( 'Jobs per page', 'meg-careers' ),
							value: a.perPage,
							onChange: function ( v ) { props.setAttributes( { perPage: Math.max( 1, Math.min( 50, parseInt( v, 10 ) || 10 ) ) } ); }
						} ),
						el( components.TextControl, {
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
							label: __( 'Only this department (slug)', 'meg-careers' ),
							value: a.department,
							onChange: function ( v ) { props.setAttributes( { department: v } ); }
						} )
					)
				),
				el( components.Disabled, null, el( ServerSideRender, { block: 'meg-careers/jobs', attributes: a } ) )
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.serverSideRender, window.wp.i18n ) );
