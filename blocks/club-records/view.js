/**
 * Front-end visitor filter for the Club Records block.
 *
 * Plain ES5, no build step and no dependencies. The PHP renderer outputs a
 * form.grc-filter with one select per dimension (data-grc-filter="bow-class",
 * "round" or "age-group"); tables carry data-bow-class and rows carry
 * data-round and data-age-group. Rows and tables that don't match are hidden.
 */
( function () {
	function matches( el, key, wanted ) {
		return ! ( key in wanted ) || el.getAttribute( 'data-' + key ) === wanted[ key ];
	}

	function apply( block ) {
		var wanted = {};
		var selects = block.querySelectorAll( 'select[data-grc-filter]' );
		Array.prototype.forEach.call( selects, function ( select ) {
			if ( select.value !== '' ) {
				wanted[ select.getAttribute( 'data-grc-filter' ) ] = select.value;
			}
		} );

		var shown = 0;
		Array.prototype.forEach.call( block.querySelectorAll( 'table[data-bow-class]' ), function ( table ) {
			var rows = 0;
			var tableMatches = matches( table, 'bow-class', wanted );
			Array.prototype.forEach.call( table.querySelectorAll( 'tbody tr' ), function ( row ) {
				var ok = tableMatches && matches( row, 'round', wanted ) && matches( row, 'age-group', wanted );
				row.hidden = ! ok;
				rows += ok ? 1 : 0;
			} );
			table.hidden = rows === 0;
			shown += rows;
		} );

		var empty = block.querySelector( '.grc-filter__empty' );
		if ( empty ) {
			empty.hidden = shown > 0;
		}
	}

	function init() {
		Array.prototype.forEach.call( document.querySelectorAll( '.wp-block-clubquiver-club-records' ), function ( block ) {
			var form = block.querySelector( 'form.grc-filter' );
			if ( ! form ) {
				return;
			}
			form.addEventListener( 'change', function () {
				apply( block );
			} );
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
			} );
			// Browsers may restore select values on back/forward navigation.
			apply( block );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
