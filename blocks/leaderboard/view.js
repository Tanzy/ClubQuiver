/**
 * Visitor filter for the Personal Bests Leaderboard block.
 *
 * The server renders every table plus a hidden filter form. This script shows
 * the form and hides the tables that don't match the chosen round, bow class
 * and age group. Plain ES5, no build step and no dependencies.
 */
( function () {
	function setUp( block ) {
		var form = block.querySelector( '.grc-filter' );
		if ( ! form ) {
			return;
		}
		var selects = form.querySelectorAll( 'select[data-grc-filter]' );
		var tables = block.querySelectorAll( '.grc-leaderboard__table' );
		var empty = block.querySelector( '.grc-filter__empty' );

		function apply() {
			var shown = 0;
			for ( var t = 0; t < tables.length; t++ ) {
				var match = true;
				for ( var s = 0; s < selects.length; s++ ) {
					var want = selects[ s ].value;
					var attr = 'data-' + selects[ s ].getAttribute( 'data-grc-filter' );
					if ( want !== '' && tables[ t ].getAttribute( attr ) !== want ) {
						match = false;
						break;
					}
				}
				tables[ t ].hidden = ! match;
				if ( match ) {
					shown++;
				}
			}
			if ( empty ) {
				empty.hidden = shown > 0;
			}
		}

		form.addEventListener( 'change', apply );
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
		} );
		form.hidden = false;
		// Browsers can restore select values on back/forward navigation.
		apply();
	}

	function init() {
		var blocks = document.querySelectorAll( '.wp-block-clubquiver-leaderboard' );
		for ( var i = 0; i < blocks.length; i++ ) {
			setUp( blocks[ i ] );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
