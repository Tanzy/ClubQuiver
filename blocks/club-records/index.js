/**
 * Editor UI for the Club Records block.
 *
 * Plain ES5-compatible script using WordPress globals, so there is no build
 * step. The front end is rendered in PHP; the editor shows a server-side
 * preview. Dropdown options come from window.clubQuiverClubRecords (rounds, bow
 * classes and age groups found in the last sync).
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

	var facets = window.clubQuiverClubRecords || { rounds: [], bow_classes: [], age_groups: [] };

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

	wp.blocks.registerBlockType( 'clubquiver/club-records', {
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
						el( 'p', { className: 'components-base-control__help' }, __( 'Only show these records on this page, for example one page per bow class.', 'clubquiver' ) ),
						el( SelectControl, {
							label: __( 'Bow class', 'clubquiver' ),
							value: a.bowClass,
							options: options( facets.bow_classes, __( 'All bow classes', 'clubquiver' ), a.bowClass ),
							onChange: function ( v ) { set( { bowClass: v } ); },
							__nextHasNoMarginBottom: true,
						} ),
						el( SelectControl, {
							label: __( 'Round', 'clubquiver' ),
							value: a.round,
							options: options( facets.rounds, __( 'All rounds', 'clubquiver' ), a.round ),
							onChange: function ( v ) { set( { round: v } ); },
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
							help: __( 'Lets visitors narrow the records by bow class, round and age group. Anything you fixed under Filter is left out.', 'clubquiver' ),
							checked: a.showFilter,
							onChange: function ( v ) { set( { showFilter: v } ); },
							__nextHasNoMarginBottom: true,
						} )
					),
					el(
						PanelBody,
						{ title: __( 'Columns', 'clubquiver' ) },
						toggle( __( 'Hits, golds and 10s', 'clubquiver' ), a.showDetail, function ( v ) { set( { showDetail: v } ); } ),
						toggle( __( 'Date shot', 'clubquiver' ), a.showDate, function ( v ) { set( { showDate: v } ); } ),
						toggle( __( 'Where shot', 'clubquiver' ), a.showLocation, function ( v ) { set( { showLocation: v } ); } )
					)
				),
				el( ServerSideRender, { block: 'clubquiver/club-records', attributes: a } )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
