/**
 * Editor UI for the Handicaps block.
 *
 * Plain ES5-compatible script using WordPress globals, so there is no build
 * step. The front end is rendered in PHP; the editor shows a server-side
 * preview. Dropdown options come from window.clubQuiverHandicaps (bow classes,
 * types and age groups found in the last sync).
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var ToggleControl = wp.components.ToggleControl;
	var ServerSideRender = wp.serverSideRender;

	var facets = window.clubQuiverHandicaps || { bow_classes: [], types: [], age_groups: [] };

	function options( values, anyLabel, current ) {
		var list = [ { label: anyLabel, value: '' } ];
		values.forEach( function ( v ) {
			list.push( { label: v, value: v } );
		} );
		// Keep a saved value selectable even if it's missing from the latest sync.
		if ( current && values.indexOf( current ) === -1 ) {
			list.push( { label: current, value: current } );
		}
		return list;
	}

	function toggle( label, value, onChange ) {
		return el( ToggleControl, {
			label: label,
			checked: value,
			onChange: onChange,
			__nextHasNoMarginBottom: true,
		} );
	}

	wp.blocks.registerBlockType( 'clubquiver/handicaps', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;

			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Filter', 'clubquiver' ), initialOpen: true },
						el( 'p', { className: 'components-base-control__help' }, __( 'Only show these handicaps on this page, for example one page per bow class.', 'clubquiver' ) ),
						el( SelectControl, {
							label: __( 'Bow class', 'clubquiver' ),
							value: a.bowClass,
							options: options( facets.bow_classes, __( 'All bow classes', 'clubquiver' ), a.bowClass ),
							onChange: function ( v ) { set( { bowClass: v } ); },
							__nextHasNoMarginBottom: true,
						} ),
						el( SelectControl, {
							label: __( 'Indoor or outdoor', 'clubquiver' ),
							value: a.type,
							options: options( facets.types, __( 'Indoor and outdoor', 'clubquiver' ), a.type ),
							onChange: function ( v ) { set( { type: v } ); },
							__nextHasNoMarginBottom: true,
						} ),
						el( SelectControl, {
							label: __( 'Age group', 'clubquiver' ),
							value: a.ageGroup,
							options: options( facets.age_groups, __( 'All age groups', 'clubquiver' ), a.ageGroup ),
							onChange: function ( v ) { set( { ageGroup: v } ); },
							__nextHasNoMarginBottom: true,
						} )
					),
					el(
						PanelBody,
						{ title: __( 'Visitor filter', 'clubquiver' ) },
						el( ToggleControl, {
							label: __( 'Show filter to visitors', 'clubquiver' ),
							help: __( 'Lets visitors narrow the handicaps by bow class, indoor or outdoor, and age group. Anything you fixed under Filter is left out.', 'clubquiver' ),
							checked: a.showFilter,
							onChange: function ( v ) { set( { showFilter: v } ); },
							__nextHasNoMarginBottom: true,
						} )
					),
					el(
						PanelBody,
						{ title: __( 'Display', 'clubquiver' ) },
						el( SelectControl, {
							label: __( 'Order', 'clubquiver' ),
							value: a.order,
							options: [
								{ label: __( 'Best handicap first', 'clubquiver' ), value: 'handicap' },
								{ label: __( 'By name', 'clubquiver' ), value: 'name' },
							],
							onChange: function ( v ) { set( { order: v } ); },
							__nextHasNoMarginBottom: true,
						} ),
						toggle( __( 'Age group column', 'clubquiver' ), a.showAgeGroup, function ( v ) { set( { showAgeGroup: v } ); } ),
						toggle( __( 'Date achieved', 'clubquiver' ), a.showDate, function ( v ) { set( { showDate: v } ); } )
					)
				),
				el( ServerSideRender, { block: 'clubquiver/handicaps', attributes: a } )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
