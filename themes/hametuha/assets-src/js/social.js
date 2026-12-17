/*!
 * 外部リンクのクリックを GA に記録する
 *
 * Facebook・X のウィジェットと SDK は外した（#499）。
 * Meta が外部サイト向けの「いいね」とコメントを 2026-02 に終了し、シェアの計測は utm_ で取っているため。
 *
 * @handle hametuha-social
 * @deps jquery
 */

( function ( $ ) {
	'use strict';

	$( document ).on( 'click', 'a[data-outbound]', function ( e ) {
		const url = $( this ).attr( 'href' ),
			category = $( this ).attr( 'data-outbound' ),
			action = $( this ).attr( 'data-action' ),
			label = $( this ).attr( 'data-label' ),
			value = $( this ).attr( 'data-value' ) || 1;
		if ( category && action && label ) {
			Hametuha.ga.eventOutbound( e, url, category, action, label, value );
		}
	} );
} )( jQuery );
