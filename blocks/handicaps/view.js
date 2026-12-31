/**
 * Front-end visitor filter for the Handicaps block.
 *
 * Plain ES5, no build step and no dependencies. The PHP renderer outputs a
 * form.grc-filter with one select per dimension (data-grc-filter="bow-class",
 * "type" or "age-group"). Tables carry data-bow-class, rows carry
 * data-age-group, and each handicap column's cells carry data-type (with
 * data-has-value on cells that hold a handicap). Choosing a type hides the
 * other type columns and archers with no handicap of that type.
 */
( function () {
	function apply( block ) {
		var wanted = {};
		var selects = block.querySelectorAll( 'select[data-grc-filter]' );
		Array.prototype.forEach.call( selects, function ( select ) {
			if ( select.value !== '' ) {
				wanted[ select.getAttribute( 'data-grc-filter' ) ] = select.value;
			}
		} );

		function typeShown( cell ) {
			return ! ( 'type' in wanted ) || cell.getAttribute( 'data-type' ) === wanted.type;
		}

		var shown = 0;
		Array.prototype.forEach.call( block.querySelectorAll( 'table[data-bow-class]' ), function ( table ) {
			var rows = 0;
			var tableMatches = ! ( 'bow-class' in wanted ) || table.getAttribute( 'data-bow-class' ) === wanted[ 'bow-class' ];

			Array.prototype.forEach.call( table.querySelectorAll( '[data-type]' ), function ( cell ) {
				cell.hidden = ! typeShown( cell );
			} );

			Array.prototype.forEach.call( table.querySelectorAll( 'tbody tr' ), function ( row ) {
				var ok = tableMatches && ( ! ( 'age-group' in wanted ) || row.getAttribute( 'data-age-group' ) === wanted[ 'age-group' ] );
				if ( ok ) {
					ok = Array.prototype.some.call( row.querySelectorAll( 'td[data-has-value]' ), typeShown );
				}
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
		Array.prototype.forEach.call( document.querySelectorAll( '.wp-block-clubquiver-handicaps' ), function ( block ) {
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
