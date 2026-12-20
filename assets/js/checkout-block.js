/**
 * CartBond: "Cash on delivery with advance" in the block checkout.
 * The amounts come from the cart (extensions.cartbond), so they follow every change of the cart or the delivery.
 */
( function () {
	'use strict';

	var registry = window.wc && window.wc.wcBlocksRegistry;
	var settings = window.wc && window.wc.wcSettings;
	var element = window.wp && window.wp.element;
	if ( ! registry || ! settings || ! element ) {
		return;
	}

	var el = element.createElement;
	var decode = window.wp.htmlEntities ? window.wp.htmlEntities.decodeEntities : function ( s ) {
		return s;
	};
	var data = settings.getSetting( 'cartbond_data', {} );
	var title = decode( data.title || '' );

	function amounts( props ) {
		var ext = props && props.cartData && props.cartData.extensions ? props.cartData.extensions.cartbond : null;
		return ext || {};
	}

	function Content( props ) {
		var a = amounts( props );
		var text = decode( data.description || '' )
			.split( '{advance}' ).join( a.advance || '' )
			.split( '{rest}' ).join( a.rest || '' )
			.split( '{total}' ).join( a.total || '' );
		return el( 'div', { className: 'cartbond-block-desc' }, text );
	}

	function Label() {
		return el( 'span', { className: 'cartbond-block-label' }, title );
	}

	registry.registerPaymentMethod( {
		name: 'cartbond',
		label: el( Label ),
		ariaLabel: title,
		content: el( Content ),
		edit: el( Content ),
		canMakePayment: function () {
			return true;
		},
		supports: { features: data.supports || [ 'products' ] },
	} );
} )();
