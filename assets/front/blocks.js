/**
 * Beziworld Conditional Shipping Rules: free shipping notice and rule debug view
 * in the cart and checkout blocks.
 *
 * The data comes from the Store API cart response (extensions.bwts), so
 * the notice follows every cart change without extra requests. The texts
 * are translated on the server; this file only adds the structure.
 */
( function ( wp, wc ) {
	'use strict';

	if ( ! wp || ! wp.plugins || ! wp.element || ! wp.data || ! wc || ! wc.blocksCheckout || ! wc.blocksCheckout.ExperimentalOrderMeta ) {
		return;
	}

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var OrderMeta = wc.blocksCheckout.ExperimentalOrderMeta;

	/**
	 * Reads the plugin data from the cart store.
	 *
	 * @return {Object|null} Extension data.
	 */
	function useData() {
		return wp.data.useSelect( function ( select ) {
			var store = select( 'wc/store/cart' );
			var cart = store && store.getCartData ? store.getCartData() : null;
			return cart && cart.extensions && cart.extensions.bwts ? cart.extensions.bwts : null;
		}, [] );
	}

	/**
	 * Progress notice.
	 *
	 * @param {Object} notice Notice data.
	 * @return {Object} Element.
	 */
	function notice( notice ) {
		var children = [ el( 'p', { key: 't', className: 'bwts-free-notice__text' }, notice.message ) ];
		if ( notice.bar ) {
			children.push(
				el(
					'div',
					{ key: 'b', className: 'bwts-free-notice__bar', role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-valuenow': notice.percent },
					el( 'span', { style: { width: notice.percent + '%' } } )
				)
			);
		}
		return el( 'div', { className: 'bwts-free-notice bwts-free-notice--block bwts-free-notice--' + notice.state, role: 'status' }, children );
	}

	/**
	 * Debug panel.
	 *
	 * @param {Array} entries Debug entries.
	 * @return {Object} Element.
	 */
	function debug( entries ) {
		var methods = entries.map( function ( entry, i ) {
			var head = entry.title + ' · ' + ( entry.available ? entry.cost : __( 'not available', 'beziworld-conditional-shipping-rules' ) );
			var parts = entry.parts.map( function ( part, p ) {
				return el(
					'ol',
					{ key: 'p' + p, className: 'bwts-debug__rules' },
					part.rules.map( function ( rule, r ) {
						var label = rule.label || __( 'Rule', 'beziworld-conditional-shipping-rules' ) + ' ' + rule.index;
						return el(
							'li',
							{ key: 'r' + r },
							label + ': ',
							el( 'em', null, rule.status ),
							rule.cost ? ' (' + rule.cost + ')' : '',
							rule.conditions.length
								? el(
									'ul',
									null,
									rule.conditions.map( function ( c, k ) {
										return el( 'li', { key: 'c' + k }, ( c.ok ? '✓ ' : '✗ ' ) + c.label + ( c.observed ? ': ' + c.observed : '' ) );
									} )
								)
								: null
						);
					} )
				);
			} );
			return el(
				'details',
				{ key: 'm' + i, className: 'bwts-debug__method', open: true },
				el( 'summary', null, head ),
				entry.reason ? el( 'p', null, entry.reason ) : null,
				entry.free ? el( 'p', null, entry.free ) : null,
				parts
			);
		} );
		return el(
			'div',
			{ className: 'bwts-debug' },
			el( 'p', { className: 'bwts-debug__title' }, __( 'Shipping rules debug (visible only to store managers)', 'beziworld-conditional-shipping-rules' ) ),
			methods
		);
	}

	/**
	 * Slot content.
	 *
	 * @param {Object} props Fill props.
	 * @return {Object|null} Element.
	 */
	function Content( props ) {
		var data = useData();
		if ( ! data ) {
			return null;
		}
		var context = props && props.context ? props.context : '';
		var isCheckout = context ? context.indexOf( 'checkout' ) !== -1 : !! document.querySelector( '.wp-block-woocommerce-checkout' );
		var show = data.notice && ( isCheckout ? data.checkout : data.cart );
		var debugEntries = data.debug && data.debug.length ? data.debug : null;
		if ( ! show && ! debugEntries ) {
			return null;
		}
		return el( 'div', { className: 'bwts-block' }, show ? notice( data.notice ) : null, debugEntries ? debug( debugEntries ) : null );
	}

	wp.plugins.registerPlugin( 'bwts-table-rate-shipping', {
		scope: 'woocommerce-checkout',
		render: function () {
			return el( OrderMeta, null, el( Content, null ) );
		},
	} );
}( window.wp, window.wc ) );
