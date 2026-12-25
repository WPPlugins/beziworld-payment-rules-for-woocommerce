/**
 * Beziworld Payment Rules: admin application.
 *
 * Plain wp.element (React) without a build step, so this file is its own
 * source. All data goes through the plugin REST API, which validates and
 * sanitises everything again on the server; nothing here is trusted.
 */
( function ( wp, config ) {
	'use strict';

	if ( ! wp || ! wp.element || ! wp.apiFetch || ! wp.i18n || ! config ) {
		return;
	}

	var el = wp.element;
	var h = el.createElement;
	var Fragment = el.Fragment;
	var useState = el.useState;
	var useEffect = el.useEffect;
	var useRef = el.useRef;
	var useMemo = el.useMemo;
	var __ = wp.i18n.__;
	var _x = wp.i18n._x;
	var sprintf = wp.i18n.sprintf;

	var THEME_KEY = 'bwpr-theme';
	var TAB_KEY = 'bwpr-tab';

	/* ------------------------------------------------------------------ */
	/* Helpers                                                             */
	/* ------------------------------------------------------------------ */

	function api( path, options ) {
		return wp.apiFetch( Object.assign( { path: config.restPath + path }, options || {} ) );
	}

	function storageGet( key, fallback ) {
		try {
			var value = window.localStorage.getItem( key );
			return value === null ? fallback : value;
		} catch ( e ) {
			return fallback;
		}
	}

	function storageSet( key, value ) {
		try {
			window.localStorage.setItem( key, value );
		} catch ( e ) {
			/* Storage may be unavailable; the setting simply is not remembered. */
		}
	}

	function clone( value ) {
		return JSON.parse( JSON.stringify( value ) );
	}

	function errorText( error ) {
		if ( error && error.message ) {
			return error.message;
		}
		return __( 'Something went wrong. Please try again.', 'beziworld-payment-rules-for-woocommerce' );
	}

	/**
	 * Amount in the store format: separators, decimals and currency position
	 * from the WooCommerce settings, for example 5,00 zł.
	 */
	function money( value, schema ) {
		var number = parseFloat( value );
		if ( isNaN( number ) ) {
			return String( value );
		}
		schema = schema || activeSchema || {};
		var decimals = typeof schema.decimals === 'number' ? schema.decimals : 2;
		var decimalSep = typeof schema.decimal_separator === 'string' ? schema.decimal_separator : '.';
		var thousandSep = typeof schema.thousand_separator === 'string' ? schema.thousand_separator : '';
		var parts = Math.abs( number ).toFixed( decimals ).split( '.' );
		parts[ 0 ] = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, thousandSep );
		var amount = ( number < 0 ? '-' : '' ) + parts.join( decimalSep );
		var symbol = schema.currency_symbol || '';
		switch ( schema.currency_position ) {
			case 'left':
				return symbol + amount;
			case 'left_space':
				return symbol + '\u00a0' + amount;
			case 'right':
				return amount + symbol;
			default:
				return amount + ( symbol ? '\u00a0' + symbol : '' );
		}
	}

	function toggleInList( list, value ) {
		var copy = ( list || [] ).slice();
		var index = copy.indexOf( value );
		if ( index === -1 ) {
			copy.push( value );
		} else {
			copy.splice( index, 1 );
		}
		return copy;
	}

	var uid = 0;
	function nextKey() {
		uid += 1;
		return 'k' + uid;
	}

	/* ------------------------------------------------------------------ */
	/* Extension points                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Runs a wp.hooks filter when wp-hooks is loaded.
	 *
	 * Every list, label and editor below passes through a filter named
	 * "bwpr.admin.<name>", so an add-on can register new condition or action
	 * editors, tabs and rule templates without replacing this file.
	 */
	function applyFilters( name, value ) {
		if ( wp.hooks && typeof wp.hooks.applyFilters === 'function' ) {
			var args = Array.prototype.slice.call( arguments, 2 );
			return wp.hooks.applyFilters.apply( null, [ 'bwpr.admin.' + name, value ].concat( args ) );
		}
		return value;
	}

	function doAction( name ) {
		if ( wp.hooks && typeof wp.hooks.doAction === 'function' ) {
			var args = Array.prototype.slice.call( arguments, 1 );
			wp.hooks.doAction.apply( null, [ 'bwpr.admin.' + name ].concat( args ) );
		}
	}

	/* Schema of the current screen; set once it is loaded. */
	var activeSchema = { conditions: [], actions: [] };

	function conditionDef( type ) {
		return (
			( activeSchema.conditions || [] ).filter( function ( item ) {
				return item.type === type;
			} )[ 0 ] || { type: type, kind: 'set', format: 'text' }
		);
	}

	/* ------------------------------------------------------------------ */
	/* Labels                                                              */
	/* ------------------------------------------------------------------ */

	function conditionGroups() {
		return applyFilters( 'conditionGroups', [
			{ label: __( 'Shipping', 'beziworld-payment-rules-for-woocommerce' ), types: [ 'shipping_method', 'shipping_zone', 'shipping_country', 'needs_shipping' ] },
			{ label: __( 'Cart', 'beziworld-payment-rules-for-woocommerce' ), types: [ 'cart_total', 'cart_quantity', 'cart_weight', 'coupon' ] },
			{ label: __( 'Products', 'beziworld-payment-rules-for-woocommerce' ), types: [ 'product', 'product_category', 'product_tag', 'shipping_class', 'product_type', 'stock_status' ] },
			{ label: __( 'Customer', 'beziworld-payment-rules-for-woocommerce' ), types: [ 'billing_country', 'customer_logged_in', 'customer_role', 'customer_order_count', 'customer_total_spent', 'is_business' ] },
			{ label: __( 'Store', 'beziworld-payment-rules-for-woocommerce' ), types: [ 'currency', 'language', 'day_of_week', 'time_of_day', 'date_range' ] },
		] );
	}

	function conditionLabels() {
		return applyFilters( 'conditionLabels', {
			shipping_method: __( 'Shipping method', 'beziworld-payment-rules-for-woocommerce' ),
			shipping_zone: __( 'Shipping zone', 'beziworld-payment-rules-for-woocommerce' ),
			billing_country: __( 'Billing country', 'beziworld-payment-rules-for-woocommerce' ),
			shipping_country: __( 'Shipping country', 'beziworld-payment-rules-for-woocommerce' ),
			needs_shipping: __( 'Order needs shipping', 'beziworld-payment-rules-for-woocommerce' ),
			cart_total: __( 'Cart total', 'beziworld-payment-rules-for-woocommerce' ),
			cart_quantity: __( 'Number of items', 'beziworld-payment-rules-for-woocommerce' ),
			cart_weight: __( 'Cart weight', 'beziworld-payment-rules-for-woocommerce' ),
			coupon: __( 'Coupon', 'beziworld-payment-rules-for-woocommerce' ),
			product: __( 'Product', 'beziworld-payment-rules-for-woocommerce' ),
			product_category: __( 'Product category', 'beziworld-payment-rules-for-woocommerce' ),
			product_tag: __( 'Product tag', 'beziworld-payment-rules-for-woocommerce' ),
			shipping_class: __( 'Shipping class', 'beziworld-payment-rules-for-woocommerce' ),
			product_type: __( 'Product type', 'beziworld-payment-rules-for-woocommerce' ),
			stock_status: __( 'Stock status', 'beziworld-payment-rules-for-woocommerce' ),
			customer_logged_in: __( 'Customer is logged in', 'beziworld-payment-rules-for-woocommerce' ),
			customer_role: __( 'Customer role', 'beziworld-payment-rules-for-woocommerce' ),
			customer_order_count: __( 'Previous orders', 'beziworld-payment-rules-for-woocommerce' ),
			customer_total_spent: __( 'Total spent by the customer', 'beziworld-payment-rules-for-woocommerce' ),
			is_business: __( 'Business customer (VAT number)', 'beziworld-payment-rules-for-woocommerce' ),
			currency: __( 'Currency', 'beziworld-payment-rules-for-woocommerce' ),
			language: __( 'Language', 'beziworld-payment-rules-for-woocommerce' ),
			day_of_week: __( 'Day of the week', 'beziworld-payment-rules-for-woocommerce' ),
			time_of_day: __( 'Time of day', 'beziworld-payment-rules-for-woocommerce' ),
			date_range: __( 'Date range', 'beziworld-payment-rules-for-woocommerce' ),
		} );
	}

	/**
	 * Condition names as they read inside a sentence ("When shipping country is ...").
	 */
	function conditionSentenceLabels() {
		return applyFilters( 'conditionSentenceLabels', {
			shipping_method: _x( 'shipping method', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			shipping_zone: _x( 'shipping zone', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			billing_country: _x( 'billing country', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			shipping_country: _x( 'shipping country', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			needs_shipping: _x( 'the order needs shipping', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			cart_total: _x( 'cart total', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			cart_quantity: _x( 'number of items', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			cart_weight: _x( 'cart weight', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			coupon: _x( 'coupon', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			product: _x( 'product', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			product_category: _x( 'product category', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			product_tag: _x( 'product tag', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			shipping_class: _x( 'shipping class', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			product_type: _x( 'product type', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			stock_status: _x( 'stock status', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			customer_logged_in: _x( 'the customer is logged in', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			customer_role: _x( 'customer role', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			customer_order_count: _x( 'previous orders', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			customer_total_spent: _x( 'total spent by the customer', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			is_business: _x( 'the customer is a business (VAT number)', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			currency: _x( 'currency', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			language: _x( 'language', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			day_of_week: _x( 'day of the week', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			time_of_day: _x( 'time of day', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
			date_range: _x( 'date', 'condition in a sentence', 'beziworld-payment-rules-for-woocommerce' ),
		} );
	}

	function actionLabels() {
		return applyFilters( 'actionLabels', {
			hide: __( 'Hide payment methods', 'beziworld-payment-rules-for-woocommerce' ),
			show_only: __( 'Show only these payment methods', 'beziworld-payment-rules-for-woocommerce' ),
			disable: __( 'Show as unavailable with a reason', 'beziworld-payment-rules-for-woocommerce' ),
			limit: __( 'Limit order amount', 'beziworld-payment-rules-for-woocommerce' ),
			fee: __( 'Add a fee or discount', 'beziworld-payment-rules-for-woocommerce' ),
			highlight: __( 'Highlight with a badge', 'beziworld-payment-rules-for-woocommerce' ),
			position: __( 'Change the order', 'beziworld-payment-rules-for-woocommerce' ),
			default: __( 'Preselect', 'beziworld-payment-rules-for-woocommerce' ),
			rename: __( 'Change title or description', 'beziworld-payment-rules-for-woocommerce' ),
		} );
	}

	function typeLabels() {
		return {
			card: __( 'Payment card', 'beziworld-payment-rules-for-woocommerce' ),
			transfer: __( 'Bank transfer', 'beziworld-payment-rules-for-woocommerce' ),
			blik: __( 'BLIK', 'beziworld-payment-rules-for-woocommerce' ),
			cod: __( 'Cash on delivery', 'beziworld-payment-rules-for-woocommerce' ),
			deferred: __( 'Deferred payment', 'beziworld-payment-rules-for-woocommerce' ),
			wallet: __( 'Digital wallet', 'beziworld-payment-rules-for-woocommerce' ),
			other: __( 'Other', 'beziworld-payment-rules-for-woocommerce' ),
		};
	}

	function numberOperators() {
		return {
			gte: __( 'at least', 'beziworld-payment-rules-for-woocommerce' ),
			gt: __( 'more than', 'beziworld-payment-rules-for-woocommerce' ),
			lte: __( 'at most', 'beziworld-payment-rules-for-woocommerce' ),
			lt: __( 'less than', 'beziworld-payment-rules-for-woocommerce' ),
			between: __( 'between', 'beziworld-payment-rules-for-woocommerce' ),
		};
	}

	function dayLabels() {
		return {
			1: __( 'Monday', 'beziworld-payment-rules-for-woocommerce' ),
			2: __( 'Tuesday', 'beziworld-payment-rules-for-woocommerce' ),
			3: __( 'Wednesday', 'beziworld-payment-rules-for-woocommerce' ),
			4: __( 'Thursday', 'beziworld-payment-rules-for-woocommerce' ),
			5: __( 'Friday', 'beziworld-payment-rules-for-woocommerce' ),
			6: __( 'Saturday', 'beziworld-payment-rules-for-woocommerce' ),
			7: __( 'Sunday', 'beziworld-payment-rules-for-woocommerce' ),
		};
	}

	function gatewayTitle( schema, id ) {
		var found = ( schema.gateways || [] ).filter( function ( g ) {
			return g.id === id;
		} )[ 0 ];
		return found ? found.title : id;
	}

	function shippingTitle( schema, id ) {
		var method = ( schema.shipping_methods || [] ).filter( function ( m ) {
			return m.id === id;
		} )[ 0 ];
		if ( method ) {
			return sprintf( /* translators: %s: shipping method name. */ __( 'Any %s', 'beziworld-payment-rules-for-woocommerce' ), method.title );
		}
		var rate = ( schema.shipping_rates || [] ).filter( function ( r ) {
			return r.id === id;
		} )[ 0 ];
		return rate ? rate.title + ' (' + rate.zone + ')' : id;
	}

	function listText( items ) {
		return items.length ? items.join( ', ' ) : __( 'nothing selected', 'beziworld-payment-rules-for-woocommerce' );
	}

	function mapOptions( map ) {
		return Object.keys( map || {} ).map( function ( key ) {
			return { value: String( key ), label: String( map[ key ] ) };
		} );
	}

	function termOptions( list ) {
		return ( list || [] ).map( function ( term ) {
			return { value: String( term.id ), label: term.name };
		} );
	}

	/**
	 * Choices of a set condition. Returns null for free-text values.
	 */
	function setOptions( type, schema ) {
		var options;
		switch ( type ) {
			case 'shipping_method':
				options = ( schema.shipping_methods || [] )
					.map( function ( m ) {
						return { value: m.id, label: shippingTitle( schema, m.id ) };
					} )
					.concat(
						( schema.shipping_rates || [] ).map( function ( r ) {
							return { value: r.id, label: r.title + ' (' + r.zone + ')' };
						} )
					);
				break;
			case 'shipping_zone':
				options = ( schema.zones || [] ).map( function ( z ) {
					return { value: String( z.id ), label: z.name };
				} );
				break;
			case 'billing_country':
			case 'shipping_country':
				options = Object.keys( schema.countries || {} ).map( function ( code ) {
					return { value: code, label: schema.countries[ code ] + ' (' + code + ')' };
				} );
				break;
			case 'product_category':
				options = termOptions( schema.product_categories );
				break;
			case 'product_tag':
				options = termOptions( schema.product_tags );
				break;
			case 'shipping_class':
				options = termOptions( schema.shipping_classes );
				break;
			case 'product_type':
				options = mapOptions( schema.product_types );
				break;
			case 'stock_status':
				options = mapOptions( schema.stock_statuses );
				break;
			case 'customer_role':
				options = mapOptions( schema.roles );
				break;
			case 'currency':
				options = Object.keys( schema.currencies || {} ).map( function ( code ) {
					return { value: code, label: schema.currencies[ code ] + ' (' + code + ')' };
				} );
				break;
			case 'language':
				options = Object.keys( schema.languages || {} ).length ? mapOptions( schema.languages ) : null;
				break;
			case 'day_of_week':
				options = mapOptions( dayLabels() );
				break;
			default:
				options = null;
		}
		return applyFilters( 'conditionOptions', options, type, schema );
	}

	function optionLabel( type, value, schema ) {
		var options = setOptions( type, schema );
		var found = ( options || [] ).filter( function ( option ) {
			return option.value === String( value );
		} )[ 0 ];
		if ( found ) {
			return found.label;
		}
		if ( type === 'coupon' && value === '*' ) {
			return __( 'any coupon', 'beziworld-payment-rules-for-woocommerce' );
		}
		if ( type === 'product' ) {
			return '#' + value;
		}
		return String( value );
	}

	function conditionAmount( condition, value, schema ) {
		if ( condition.type === 'cart_total' || condition.type === 'customer_total_spent' ) {
			return money( value, schema );
		}
		if ( condition.type === 'cart_weight' ) {
			return value + ' ' + ( schema.weight_unit || '' );
		}
		return String( value );
	}

	function conditionSummary( condition, schema ) {
		var labels = conditionSentenceLabels();
		var label = labels[ condition.type ] || conditionLabels()[ condition.type ] || condition.type;
		var kind = conditionDef( condition.type ).kind;
		var custom = applyFilters( 'conditionSummary', null, condition, schema );
		if ( custom ) {
			return custom;
		}

		if ( kind === 'number' ) {
			var ops = numberOperators();
			if ( condition.operator === 'between' ) {
				return sprintf(
					/* translators: 1: condition name, 2: lower value, 3: upper value. */
					__( '%1$s between %2$s and %3$s', 'beziworld-payment-rules-for-woocommerce' ),
					label,
					conditionAmount( condition, condition.value, schema ),
					conditionAmount( condition, condition.value2, schema )
				);
			}
			return label + ' ' + ( ops[ condition.operator ] || '' ) + ' ' + conditionAmount( condition, condition.value, schema );
		}
		if ( kind === 'bool' ) {
			/* translators: %s: condition name. */
			return condition.value ? label : sprintf( __( 'not: %s', 'beziworld-payment-rules-for-woocommerce' ), label );
		}
		if ( kind === 'time' || kind === 'date' ) {
			/* translators: 1: condition name, 2: start, 3: end. */
			return sprintf( __( '%1$s from %2$s to %3$s', 'beziworld-payment-rules-for-woocommerce' ), label, condition.value || '...', condition.value2 || '...' );
		}

		var names = ( condition.value || [] ).map( function ( value ) {
			return optionLabel( condition.type, value, schema );
		} );
		return sprintf(
			condition.operator === 'not_in'
				? /* translators: 1: condition name, 2: list of values. */ __( '%1$s is not %2$s', 'beziworld-payment-rules-for-woocommerce' )
				: /* translators: 1: condition name, 2: list of values. */ __( '%1$s is %2$s', 'beziworld-payment-rules-for-woocommerce' ),
			label,
			listText( names )
		);
	}

	/**
	 * Whether a fee action only gives discounts.
	 */
	function isDiscount( action ) {
		if ( action.mode !== 'tiered' ) {
			return parseFloat( action.amount ) < 0;
		}
		var amounts = ( action.tiers || [] )
			.map( function ( tier ) {
				return parseFloat( tier.amount ) || 0;
			} )
			.filter( Boolean );
		return (
			amounts.length > 0 &&
			amounts.every( function ( amount ) {
				return amount < 0;
			} )
		);
	}

	function feeText( action, schema ) {
		if ( action.mode === 'tiered' ) {
			return __( 'tiered', 'beziworld-payment-rules-for-woocommerce' );
		}
		if ( action.mode === 'percent' ) {
			return action.amount + '%';
		}
		if ( action.mode === 'per_item' ) {
			/* translators: %s: amount. */
			return sprintf( __( '%s per item', 'beziworld-payment-rules-for-woocommerce' ), money( action.amount, schema ) );
		}
		return money( action.amount, schema );
	}

	function actionSummary( action, schema ) {
		var custom = applyFilters( 'actionSummary', null, action, schema );
		if ( custom ) {
			return custom;
		}
		if ( needsGateways( action ) && ! ( action.gateways || [] ).length ) {
			var shortNames = {
				hide: _x( 'hide', 'action without payment methods', 'beziworld-payment-rules-for-woocommerce' ),
				show_only: _x( 'show only', 'action without payment methods', 'beziworld-payment-rules-for-woocommerce' ),
				disable: _x( 'show as unavailable', 'action without payment methods', 'beziworld-payment-rules-for-woocommerce' ),
				limit: _x( 'amount limit', 'action without payment methods', 'beziworld-payment-rules-for-woocommerce' ),
				fee: isDiscount( action ) ? _x( 'discount', 'action without payment methods', 'beziworld-payment-rules-for-woocommerce' ) : _x( 'fee', 'action without payment methods', 'beziworld-payment-rules-for-woocommerce' ),
				highlight: _x( 'badge', 'action without payment methods', 'beziworld-payment-rules-for-woocommerce' ),
				position: _x( 'order', 'action without payment methods', 'beziworld-payment-rules-for-woocommerce' ),
				default: _x( 'preselect', 'action without payment methods', 'beziworld-payment-rules-for-woocommerce' ),
				rename: _x( 'text change', 'action without payment methods', 'beziworld-payment-rules-for-woocommerce' ),
			};
			/* translators: %s: action name. */
			return sprintf( __( '%s (no payment methods selected)', 'beziworld-payment-rules-for-woocommerce' ), shortNames[ action.type ] || action.type );
		}
		var gateways = listText(
			( action.gateways || [] ).map( function ( id ) {
				return gatewayTitle( schema, id );
			} )
		);
		switch ( action.type ) {
			case 'hide':
				/* translators: %s: list of payment methods. */
				return sprintf( __( 'hide %s', 'beziworld-payment-rules-for-woocommerce' ), gateways );
			case 'show_only':
				/* translators: %s: list of payment methods. */
				return sprintf( __( 'show only %s', 'beziworld-payment-rules-for-woocommerce' ), gateways );
			case 'disable':
				/* translators: %s: list of payment methods. */
				return sprintf( __( 'show %s as unavailable', 'beziworld-payment-rules-for-woocommerce' ), gateways );
			case 'limit':
				return sprintf(
					/* translators: 1: list of payment methods, 2: minimum amount, 3: maximum amount. */
					__( 'allow %1$s from %2$s to %3$s', 'beziworld-payment-rules-for-woocommerce' ),
					gateways,
					money( action.min !== '' && action.min !== undefined ? action.min : 0, schema ),
					action.max !== '' && action.max !== undefined ? money( action.max, schema ) : '∞'
				);
			case 'fee':
				return isDiscount( action )
					? /* translators: 1: amount, 2: list of payment methods. */ sprintf( __( 'discount %1$s for %2$s', 'beziworld-payment-rules-for-woocommerce' ), feeText( action, schema ), gateways )
					: /* translators: 1: amount, 2: list of payment methods. */ sprintf( __( 'fee %1$s for %2$s', 'beziworld-payment-rules-for-woocommerce' ), feeText( action, schema ), gateways );
			case 'highlight':
				/* translators: 1: badge text, 2: list of payment methods. */
				return sprintf( __( 'badge "%1$s" on %2$s', 'beziworld-payment-rules-for-woocommerce' ), action.badge || '', gateways );
			case 'position':
				/* translators: 1: list of payment methods, 2: position number. */
				return sprintf( __( 'move %1$s to position %2$d', 'beziworld-payment-rules-for-woocommerce' ), gateways, parseInt( action.position, 10 ) || 0 );
			case 'default':
				/* translators: %s: list of payment methods. */
				return sprintf( __( 'preselect %s', 'beziworld-payment-rules-for-woocommerce' ), gateways );
			case 'rename':
				/* translators: %s: list of payment methods. */
				return sprintf( __( 'change the text of %s', 'beziworld-payment-rules-for-woocommerce' ), gateways );
			default:
				return ( actionLabels()[ action.type ] || action.type ) + ': ' + gateways;
		}
	}

	function ruleSummary( rule, schema ) {
		var groups = ( rule.groups || [] ).filter( function ( group ) {
			return group && group.length;
		} );
		var then = ( rule.actions || [] )
			.map( function ( action ) {
				return actionSummary( action, schema );
			} )
			.join( ', ' ) || __( 'no action', 'beziworld-payment-rules-for-woocommerce' );
		if ( ! groups.length ) {
			/* translators: %s: actions. */
			return sprintf( __( 'Always: %s.', 'beziworld-payment-rules-for-woocommerce' ), then );
		}
		var when = groups.length
			? groups
					.map( function ( group ) {
						return group
							.map( function ( condition ) {
								return conditionSummary( condition, schema );
							} )
							.join( ' ' + __( 'and', 'beziworld-payment-rules-for-woocommerce' ) + ' ' );
					} )
					.join( '; ' + __( 'or', 'beziworld-payment-rules-for-woocommerce' ) + ' ' )
			: '';
		/* translators: 1: conditions, 2: actions. */
		return sprintf( __( 'When %1$s: %2$s.', 'beziworld-payment-rules-for-woocommerce' ), when, then );
	}

	/* ------------------------------------------------------------------ */
	/* Small components                                                    */
	/* ------------------------------------------------------------------ */

	function Logo() {
		function arc( id, d ) {
			return h( 'path', { d: d, fill: 'none', stroke: 'url(#' + id + ')', strokeWidth: 6.5 } );
		}
		function gradient( id, coords, stops ) {
			return h(
				'linearGradient',
				Object.assign( { id: id, gradientUnits: 'userSpaceOnUse' }, coords ),
				stops.map( function ( stop, index ) {
					return h( 'stop', { key: index, offset: stop[ 0 ], stopColor: stop[ 1 ] } );
				} )
			);
		}
		return h(
			'svg',
			{ className: 'bw-header__logo', viewBox: '0 0 164 40', width: 148, height: 36, role: 'img', 'aria-label': 'Beziworld', focusable: 'false' },
			h(
				'defs',
				null,
				gradient( 'bwprA', { x1: 15.49, y1: 15.31, x2: 25.69, y2: 25.51 }, [ [ 0, '#27CC7D' ], [ 1, '#14824D' ] ] ),
				gradient( 'bwprB', { x1: 25.69, y1: 24.49, x2: 15.49, y2: 34.69 }, [ [ 0, '#14824D' ], [ 1, '#29D4CB' ] ] ),
				gradient( 'bwprC', { x1: 16.51, y1: 34.69, x2: 6.31, y2: 24.49 }, [ [ 0, '#29D4CB' ], [ 0.34, '#32CAED' ], [ 0.7, '#0AACC6' ], [ 1, '#14CEA1' ] ] ),
				gradient( 'bwprD', { x1: 6.31, y1: 25.51, x2: 16.51, y2: 15.31 }, [ [ 0, '#14CEA1' ], [ 0.5, '#29EEBA' ], [ 1, '#27CC7D' ] ] )
			),
			arc( 'bwprA', 'M15.49 15.31A9.7 9.7 0 0 1 25.69 25.51' ),
			arc( 'bwprB', 'M25.69 24.49A9.7 9.7 0 0 1 15.49 34.69' ),
			arc( 'bwprC', 'M16.51 34.69A9.7 9.7 0 0 1 6.31 24.49' ),
			arc( 'bwprD', 'M6.31 25.51A9.7 9.7 0 0 1 16.51 15.31' ),
			h( 'circle', { cx: 2.7, cy: 22.5, r: 1.4, fill: '#0BAB80' } ),
			h( 'circle', { cx: 2.7, cy: 19.2, r: 1.1, fill: '#14B98C' } ),
			h( 'circle', { cx: 3.8, cy: 15.7, r: 2.5, fill: '#2AC396' } ),
			h( 'circle', { cx: 2.0, cy: 11.4, r: 0.75, fill: '#1FA97A' } ),
			h( 'circle', { cx: 4.2, cy: 7.8, r: 2.15, fill: '#1FA97A' } ),
			h( 'circle', { cx: 3.1, cy: 4.6, r: 1.8, fill: '#55B997' } ),
			h( 'circle', { cx: 5.6, cy: 2.4, r: 0.7, fill: '#69E4BB' } ),
			h(
				'text',
				{ x: 45, y: 30, fill: 'currentColor', fontSize: 23, fontWeight: 700, textLength: 112, lengthAdjust: 'spacingAndGlyphs', fontFamily: '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif' },
				'Beziworld'
			)
		);
	}

	var ICONS = {
		up: [ 'M12 19V5', 'M5 12l7-7 7 7' ],
		down: [ 'M12 5v14', 'M19 12l-7 7-7-7' ],
		edit: [ 'M4 20h4L19 9l-4-4L4 16v4z' ],
		close: [ 'M6 6l12 12', 'M18 6L6 18' ],
		copy: [ 'M9 9h11v11H9z', 'M5 15V4h11' ],
		trash: [ 'M4 7h16', 'M9 7V4h6v3', 'M6 7l1 13h10l1-13' ],
		theme: [ 'M12 3a9 9 0 1 0 0 18a9 9 0 1 0 0-18z', 'M12 3v18' ],
		menu: [ 'M4 6h16', 'M4 12h16', 'M4 18h16' ],
	};

	function Icon( props ) {
		return h(
			'svg',
			{ className: 'bw-icon', viewBox: '0 0 24 24', width: 16, height: 16, 'aria-hidden': 'true', focusable: 'false' },
			( ICONS[ props.name ] || [] ).map( function ( d, index ) {
				return h( 'path', { key: index, d: d, fill: 'none', stroke: 'currentColor', strokeWidth: 2, strokeLinecap: 'round', strokeLinejoin: 'round' } );
			} )
		);
	}

	/**
	 * Button with an icon and a label. The label is hidden on narrow screens
	 * (iconOnly hides it everywhere); the name stays in aria-label and title.
	 */
	function IconButton( props ) {
		return h(
			'button',
			{
				type: 'button',
				className: 'bw-btn bw-btn--sm bw-btn--tool' + ( props.iconOnly ? ' bw-btn--icon' : '' ) + ( props.className ? ' ' + props.className : '' ),
				onClick: props.onClick,
				disabled: props.disabled,
				'aria-label': props.label,
				'aria-expanded': props.expanded,
				title: props.label,
			},
			h( Icon, { name: props.icon } ),
			props.iconOnly ? null : h( 'span', { className: 'bw-btn__label' }, props.text || props.label )
		);
	}

	/**
	 * Primary save button. On narrow screens it moves to a bar fixed at the
	 * bottom of the screen, with the unsaved-changes state next to it.
	 */
	function SaveBar( props ) {
		var status = null;
		if ( typeof props.dirty === 'boolean' ) {
			status = h(
				'span',
				{ className: 'bw-savebar__status' + ( props.dirty ? ' is-dirty' : '' ), 'aria-live': 'polite' },
				props.dirty ? __( 'Unsaved changes', 'beziworld-payment-rules-for-woocommerce' ) : __( 'All changes saved', 'beziworld-payment-rules-for-woocommerce' )
			);
		}
		return h(
			'div',
			{ className: 'bw-savebar' },
			status,
			h(
				'button',
				{ type: 'button', className: 'bw-btn bw-btn--primary', onClick: props.onSave, disabled: props.disabled },
				props.busy ? __( 'Saving...', 'beziworld-payment-rules-for-woocommerce' ) : props.label
			)
		);
	}

	function Switch( props ) {
		return h(
			'label',
			{ className: 'bw-switch' },
			h( 'input', {
				type: 'checkbox',
				id: props.id,
				checked: !! props.checked,
				onChange: function ( event ) {
					props.onChange( event.target.checked );
				},
				'aria-label': props.ariaLabel || undefined,
			} ),
			h( 'span', { className: 'bw-switch__track', 'aria-hidden': 'true' } ),
			props.label ? h( 'span', null, props.label ) : null
		);
	}

	function Field( props ) {
		return h(
			'div',
			{ className: 'bw-field' + ( props.className ? ' ' + props.className : '' ) },
			h( 'label', { className: 'bw-field__label', htmlFor: props.id, title: typeof props.label === 'string' ? props.label : undefined }, props.label ),
			props.children,
			props.hint ? h( 'span', { className: 'bw-field__hint' }, props.hint ) : null
		);
	}

	function Select( props ) {
		return h(
			'select',
			{
				id: props.id,
				className: 'bw-select',
				value: props.value,
				onChange: function ( event ) {
					props.onChange( event.target.value );
				},
			},
			props.options.map( function ( option ) {
				return h( 'option', { key: option.value, value: option.value }, option.label );
			} )
		);
	}

	function TextInput( props ) {
		return h( 'input', {
			id: props.id,
			className: 'bw-input' + ( props.numeric ? ' bw-input--num' : '' ),
			type: 'text',
			inputMode: props.numeric ? 'decimal' : undefined,
			value: props.value === undefined || props.value === null ? '' : props.value,
			placeholder: props.placeholder || '',
			maxLength: props.maxLength || undefined,
			onChange: function ( event ) {
				props.onChange( event.target.value );
			},
		} );
	}

	function CheckList( props ) {
		var selected = props.selected || [];
		var _state = useState( '' );
		var filter = _state[ 0 ];
		var setFilter = _state[ 1 ];
		var options = props.options;
		if ( props.searchable && filter ) {
			var needle = filter.toLowerCase();
			options = options.filter( function ( option ) {
				return option.label.toLowerCase().indexOf( needle ) !== -1 || String( option.value ).toLowerCase() === needle;
			} );
		}
		if ( props.searchable ) {
			options = options
				.filter( function ( option ) {
					return selected.indexOf( option.value ) !== -1;
				} )
				.concat(
					options.filter( function ( option ) {
						return selected.indexOf( option.value ) === -1;
					} )
				)
				.slice( 0, 80 );
		}
		return h(
			Fragment,
			null,
			props.searchable
				? h( 'input', {
						className: 'bw-input',
						type: 'search',
						value: filter,
						placeholder: __( 'Search', 'beziworld-payment-rules-for-woocommerce' ),
						'aria-label': __( 'Search', 'beziworld-payment-rules-for-woocommerce' ),
						onChange: function ( event ) {
							setFilter( event.target.value );
						},
				  } )
				: null,
			options.length
				? h(
						'div',
						{ className: 'bw-checklist', role: 'group', 'aria-label': props.label },
						options.map( function ( option ) {
							var on = selected.indexOf( option.value ) !== -1;
							return h(
								'label',
								{ key: option.value, className: 'bw-check' + ( on ? ' bw-check--on' : '' ) },
								h( 'input', {
									type: 'checkbox',
									checked: on,
									onChange: function () {
										props.onChange( toggleInList( selected, option.value ) );
									},
								} ),
								option.label
							);
						} )
				  )
				: h( 'p', { className: 'bw-field__hint' }, props.empty || __( 'Nothing to choose from yet.', 'beziworld-payment-rules-for-woocommerce' ) )
		);
	}

	function Notice( props ) {
		if ( ! props.notice ) {
			return null;
		}
		return h(
			'div',
			{ className: 'bw-notice bw-notice--' + props.notice.type, role: props.notice.type === 'error' ? 'alert' : 'status' },
			h(
				'div',
				{ className: 'bw-notice__body' },
				h( 'p', null, props.notice.text ),
				props.notice.items && props.notice.items.length
					? h(
							'ul',
							null,
							props.notice.items.map( function ( item, index ) {
								return h( 'li', { key: index }, item );
							} )
					  )
					: null
			),
			props.onClose
				? h(
						'button',
						{ type: 'button', className: 'bw-btn bw-btn--ghost bw-btn--sm', onClick: props.onClose },
						__( 'Dismiss', 'beziworld-payment-rules-for-woocommerce' )
				  )
				: null
		);
	}

	function BaseOptions( props ) {
		var base = props.value || { discounts: 'after', tax: 'incl', shipping: 'excl' };
		function set( key, value ) {
			var copy = Object.assign( {}, base );
			copy[ key ] = value;
			props.onChange( copy );
		}
		return h(
			'div',
			{ className: 'bw-fields' },
			h(
				Field,
				{ id: props.id + '-discounts', label: __( 'Discounts', 'beziworld-payment-rules-for-woocommerce' ) },
				h( Select, {
					id: props.id + '-discounts',
					value: base.discounts,
					onChange: function ( v ) {
						set( 'discounts', v );
					},
					options: [
						{ value: 'after', label: __( 'After coupons', 'beziworld-payment-rules-for-woocommerce' ) },
						{ value: 'before', label: __( 'Before coupons', 'beziworld-payment-rules-for-woocommerce' ) },
					],
				} )
			),
			h(
				Field,
				{ id: props.id + '-tax', label: __( 'Tax', 'beziworld-payment-rules-for-woocommerce' ) },
				h( Select, {
					id: props.id + '-tax',
					value: base.tax,
					onChange: function ( v ) {
						set( 'tax', v );
					},
					options: [
						{ value: 'incl', label: __( 'Including tax', 'beziworld-payment-rules-for-woocommerce' ) },
						{ value: 'excl', label: __( 'Excluding tax', 'beziworld-payment-rules-for-woocommerce' ) },
					],
				} )
			),
			h(
				Field,
				{ id: props.id + '-shipping', label: __( 'Shipping', 'beziworld-payment-rules-for-woocommerce' ) },
				h( Select, {
					id: props.id + '-shipping',
					value: base.shipping,
					onChange: function ( v ) {
						set( 'shipping', v );
					},
					options: [
						{ value: 'excl', label: __( 'Without shipping', 'beziworld-payment-rules-for-woocommerce' ) },
						{ value: 'incl', label: __( 'With shipping', 'beziworld-payment-rules-for-woocommerce' ) },
					],
				} )
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Quick matrix                                                        */
	/* ------------------------------------------------------------------ */

	function MatrixTab( props ) {
		var schema = props.schema;
		var _cells = useState( clone( props.matrix.cells || {} ) );
		var cells = _cells[ 0 ];
		var setCells = _cells[ 1 ];
		var _busy = useState( false );
		var busy = _busy[ 0 ];
		var setBusy = _busy[ 1 ];
		var _dirty = useState( false );
		var dirty = _dirty[ 0 ];
		var setDirty = _dirty[ 1 ];

		var gateways = ( schema.gateways || [] ).filter( function ( g ) {
			return g.enabled;
		} );
		var rows = ( schema.shipping_methods || [] )
			.map( function ( method ) {
				return { id: method.id, title: shippingTitle( schema, method.id ), group: true };
			} )
			.concat(
				( schema.shipping_rates || [] ).map( function ( rate ) {
					return { id: rate.id, title: rate.title, zone: rate.zone, group: false, enabled: rate.enabled };
				} )
			);

		function toggle( row, gateway, visible ) {
			var copy = clone( cells );
			var list = copy[ row ] || [];
			var index = list.indexOf( gateway );
			if ( visible && index !== -1 ) {
				list.splice( index, 1 );
			}
			if ( ! visible && index === -1 ) {
				list.push( gateway );
			}
			if ( list.length ) {
				copy[ row ] = list;
			} else {
				delete copy[ row ];
			}
			setCells( copy );
			setDirty( true );
		}

		function save() {
			setBusy( true );
			api( '/matrix', { method: 'PUT', data: { cells: cells } } )
				.then( function ( response ) {
					setCells( clone( response.cells || {} ) );
					setDirty( false );
					props.onSaved( response );
					props.notify( { type: 'success', text: __( 'Quick matrix saved.', 'beziworld-payment-rules-for-woocommerce' ) } );
				} )
				.catch( function ( error ) {
					props.notify( { type: 'error', text: errorText( error ) } );
				} )
				.finally( function () {
					setBusy( false );
				} );
		}

		if ( ! gateways.length || ! rows.length ) {
			return h(
				'div',
				{ className: 'bw-card' },
				h(
					'div',
					{ className: 'bw-empty' },
					h( 'p', { className: 'bw-empty__title' }, __( 'Nothing to configure yet', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( 'p', null, __( 'Enable at least one payment method and one shipping method in WooCommerce to use the quick matrix.', 'beziworld-payment-rules-for-woocommerce' ) )
				)
			);
		}

		return h(
			'div',
			{ className: 'bw-card' },
			h(
				'div',
				{ className: 'bw-card__head' },
				h(
					'div',
					null,
					h( 'span', { className: 'bw-eyebrow' }, __( 'Quick matrix', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( 'h2', { className: 'bw-card__title' }, __( 'Which payment methods go with which shipping method', 'beziworld-payment-rules-for-woocommerce' ) ),
					h(
						'p',
						{ className: 'bw-card__lead' },
						__( 'Switch a payment method off to hide it for that shipping method. A row for a method type covers all its instances in every zone. New payment methods stay visible until you switch them off.', 'beziworld-payment-rules-for-woocommerce' )
					)
				),
				h( SaveBar, { onSave: save, busy: busy, dirty: dirty, disabled: busy || ! dirty, label: __( 'Save matrix', 'beziworld-payment-rules-for-woocommerce' ) } )
			),
			h(
				'div',
				{ className: 'bw-table-wrap' },
				h(
					'table',
					{ className: 'bw-table bw-table--matrix' },
					h(
						'thead',
						null,
						h(
							'tr',
							null,
							h( 'th', { scope: 'col' }, __( 'Shipping method', 'beziworld-payment-rules-for-woocommerce' ) ),
							gateways.map( function ( gateway ) {
								return h( 'th', { key: gateway.id, scope: 'col' }, gateway.title );
							} )
						)
					),
					h(
						'tbody',
						null,
						rows.map( function ( row ) {
							return h(
								'tr',
								{ key: row.id },
								h(
									'th',
									{ scope: 'row' },
									h( 'strong', null, row.title ),
									row.group
										? h( 'span', { className: 'bw-badge bw-badge--info', style: { marginLeft: '8px' } }, __( 'all instances', 'beziworld-payment-rules-for-woocommerce' ) )
										: h( 'span', { className: 'bw-field__hint', style: { marginLeft: '8px' } }, row.zone )
								),
								gateways.map( function ( gateway ) {
									var hidden = ( cells[ row.id ] || [] ).indexOf( gateway.id ) !== -1;
									return h(
										'td',
										{ key: gateway.id },
										h( Switch, {
											checked: ! hidden,
											ariaLabel: sprintf(
												/* translators: 1: payment method, 2: shipping method. */
												__( 'Show %1$s with %2$s', 'beziworld-payment-rules-for-woocommerce' ),
												gateway.title,
												row.title
											),
											onChange: function ( on ) {
												toggle( row.id, gateway.id, on );
											},
										} )
									);
								} )
							);
						} )
					)
				)
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Rules                                                               */
	/* ------------------------------------------------------------------ */

	function defaultBase( tax ) {
		return { discounts: 'after', tax: tax || 'incl', shipping: 'excl' };
	}

	function newCondition( type ) {
		var condition;
		switch ( conditionDef( type ).kind ) {
			case 'number':
				condition = { type: type, operator: 'gte', value: '', value2: '' };
				if ( type === 'cart_total' ) {
					condition.base = defaultBase();
				}
				break;
			case 'bool':
				condition = { type: type, value: true };
				break;
			case 'time':
				condition = { type: type, value: '08:00', value2: '16:00' };
				break;
			case 'date':
				condition = { type: type, value: '', value2: '' };
				break;
			default:
				condition = { type: type, operator: 'in', value: [], match: 'any' };
		}
		return applyFilters( 'newCondition', condition, type );
	}

	/**
	 * Whether an action works on a list of payment methods (all built-in ones do).
	 */
	function needsGateways( action ) {
		return applyFilters( 'actionNeedsGateways', Object.prototype.hasOwnProperty.call( actionLabels(), action.type ), action );
	}

	/**
	 * Actions of a rule that have no payment method yet.
	 */
	function incompleteActions( rule ) {
		return ( rule.actions || [] ).filter( function ( action ) {
			return needsGateways( action ) && ! ( action.gateways || [] ).length;
		} );
	}

	function newAction( type ) {
		var action;
		switch ( type ) {
			case 'limit':
				action = { type: type, gateways: [], min: '', max: '', base: defaultBase(), notice: '' };
				break;
			case 'fee':
				action = {
					type: type,
					gateways: [],
					mode: 'fixed',
					amount: '',
					min: '',
					max: '',
					base: defaultBase( 'excl' ),
					taxable: true,
					tax_mode: 'class',
					tax_class: '',
					label: '',
					tiers: [],
					currency_amounts: {},
				};
				break;
			case 'highlight':
				action = { type: type, gateways: [], badge: __( 'Recommended', 'beziworld-payment-rules-for-woocommerce' ) };
				break;
			case 'position':
				action = { type: type, gateways: [], position: 1 };
				break;
			case 'default':
				action = { type: type, gateways: [] };
				break;
			case 'rename':
				action = { type: type, gateways: [], title: '', description: '' };
				break;
			default:
				action = { type: type, gateways: [], notice: '' };
		}
		return applyFilters( 'newAction', action, type );
	}

	function newRule() {
		return {
			_key: nextKey(),
			id: '',
			name: '',
			enabled: true,
			priority: 10,
			stop: false,
			groups: [ [ newCondition( 'shipping_method' ) ] ],
			actions: [ newAction( 'hide' ) ],
		};
	}

	/**
	 * Ready-made rules for common Polish and EU store setups.
	 *
	 * Gateway ids are those of WooCommerce core; templates whose payment
	 * methods are missing are shown but cannot be added.
	 */
	function ruleTemplates() {
		var base = defaultBase();
		return applyFilters( 'templates', [
			{
				id: 'cod-domestic',
				title: __( 'Cash on delivery only at home', 'beziworld-payment-rules-for-woocommerce' ),
				text: __( 'Hides cash on delivery when the parcel goes abroad.', 'beziworld-payment-rules-for-woocommerce' ),
				gateways: [ 'cod' ],
				rule: {
					name: __( 'No cash on delivery abroad', 'beziworld-payment-rules-for-woocommerce' ),
					groups: [ [ { type: 'shipping_country', operator: 'not_in', value: [ activeSchema.base_country || 'PL' ], match: 'any' } ] ],
					actions: [ { type: 'hide', gateways: [ 'cod' ], notice: __( 'Cash on delivery is available for domestic shipping only.', 'beziworld-payment-rules-for-woocommerce' ) } ],
				},
			},
			{
				id: 'cod-limit',
				title: __( 'Cash on delivery up to an amount', 'beziworld-payment-rules-for-woocommerce' ),
				text: __( 'Allows cash on delivery for orders up to 1000.', 'beziworld-payment-rules-for-woocommerce' ),
				gateways: [ 'cod' ],
				rule: {
					name: __( 'Cash on delivery up to 1000', 'beziworld-payment-rules-for-woocommerce' ),
					groups: [],
					actions: [ { type: 'limit', gateways: [ 'cod' ], min: '', max: '1000', base: base, notice: __( 'Cash on delivery is available for orders up to 1000.', 'beziworld-payment-rules-for-woocommerce' ) } ],
				},
			},
			{
				id: 'cod-fee',
				title: __( 'Cash on delivery fee', 'beziworld-payment-rules-for-woocommerce' ),
				text: __( 'Adds a fixed fee of 5 for cash on delivery, taxed like the products.', 'beziworld-payment-rules-for-woocommerce' ),
				gateways: [ 'cod' ],
				rule: {
					name: __( 'Cash on delivery fee', 'beziworld-payment-rules-for-woocommerce' ),
					groups: [],
					actions: [ Object.assign( newAction( 'fee' ), { gateways: [ 'cod' ], amount: '5', tax_mode: 'cart', label: __( 'Cash on delivery fee', 'beziworld-payment-rules-for-woocommerce' ) } ) ],
				},
			},
			{
				id: 'transfer-discount',
				title: __( 'Discount for bank transfer', 'beziworld-payment-rules-for-woocommerce' ),
				text: __( 'Gives 2% off the products when paying by bank transfer.', 'beziworld-payment-rules-for-woocommerce' ),
				gateways: [ 'bacs' ],
				rule: {
					name: __( 'Bank transfer discount', 'beziworld-payment-rules-for-woocommerce' ),
					groups: [],
					actions: [ Object.assign( newAction( 'fee' ), { gateways: [ 'bacs' ], mode: 'percent', amount: '-2', label: __( 'Bank transfer discount', 'beziworld-payment-rules-for-woocommerce' ) } ) ],
				},
			},
			{
				id: 'virtual-no-cod',
				title: __( 'No cash on delivery for downloads', 'beziworld-payment-rules-for-woocommerce' ),
				text: __( 'Hides cash on delivery when nothing is shipped.', 'beziworld-payment-rules-for-woocommerce' ),
				gateways: [ 'cod' ],
				rule: {
					name: __( 'No cash on delivery without shipping', 'beziworld-payment-rules-for-woocommerce' ),
					groups: [ [ { type: 'needs_shipping', value: false } ] ],
					actions: [ { type: 'hide', gateways: [ 'cod' ], notice: '' } ],
				},
			},
			{
				id: 'pickup-cash',
				title: __( 'Local pickup: pay on collection', 'beziworld-payment-rules-for-woocommerce' ),
				text: __( 'Preselects cash on delivery and marks it as recommended for local pickup.', 'beziworld-payment-rules-for-woocommerce' ),
				gateways: [ 'cod' ],
				rule: {
					name: __( 'Local pickup: pay on collection', 'beziworld-payment-rules-for-woocommerce' ),
					groups: [ [ { type: 'shipping_method', operator: 'in', value: [ 'local_pickup' ], match: 'any' } ] ],
					actions: [
						{ type: 'default', gateways: [ 'cod' ] },
						{ type: 'highlight', gateways: [ 'cod' ], badge: __( 'Pay on collection', 'beziworld-payment-rules-for-woocommerce' ) },
					],
				},
			},
			{
				id: 'new-customer-cod',
				title: __( 'New customers: no cash on delivery for large orders', 'beziworld-payment-rules-for-woocommerce' ),
				text: __( 'Hides cash on delivery above 500 for customers without previous orders.', 'beziworld-payment-rules-for-woocommerce' ),
				gateways: [ 'cod' ],
				rule: {
					name: __( 'New customers: no cash on delivery above 500', 'beziworld-payment-rules-for-woocommerce' ),
					groups: [
						[
							{ type: 'customer_order_count', operator: 'lt', value: '1', value2: '' },
							{ type: 'cart_total', operator: 'gt', value: '500', value2: '', base: base },
						],
					],
					actions: [ { type: 'hide', gateways: [ 'cod' ], notice: __( 'For your first order above 500 please choose an online payment.', 'beziworld-payment-rules-for-woocommerce' ) } ],
				},
			},
			{
				id: 'b2b-transfer',
				title: __( 'Business customers: recommend bank transfer', 'beziworld-payment-rules-for-woocommerce' ),
				text: __( 'Moves bank transfer to the top for buyers with a VAT number.', 'beziworld-payment-rules-for-woocommerce' ),
				gateways: [ 'bacs' ],
				rule: {
					name: __( 'Business customers: bank transfer first', 'beziworld-payment-rules-for-woocommerce' ),
					groups: [ [ { type: 'is_business', value: true } ] ],
					actions: [
						{ type: 'position', gateways: [ 'bacs' ], position: 1 },
						{ type: 'highlight', gateways: [ 'bacs' ], badge: __( 'For companies', 'beziworld-payment-rules-for-woocommerce' ) },
					],
				},
			},
			{
				id: 'cod-fee-tiered',
				title: __( 'Cash on delivery fee that falls with the order', 'beziworld-payment-rules-for-woocommerce' ),
				text: __( 'Charges 10 for small orders, 5 from 150 and nothing from 300, taxed like the products.', 'beziworld-payment-rules-for-woocommerce' ),
				gateways: [ 'cod' ],
				rule: {
					name: __( 'Cash on delivery fee by order amount', 'beziworld-payment-rules-for-woocommerce' ),
					groups: [],
					actions: [
						Object.assign( newAction( 'fee' ), {
							gateways: [ 'cod' ],
							mode: 'tiered',
							tax_mode: 'cart',
							base: base,
							label: __( 'Cash on delivery fee', 'beziworld-payment-rules-for-woocommerce' ),
							tiers: [
								{ from: '0', amount: '10', mode: 'fixed' },
								{ from: '150', amount: '5', mode: 'fixed' },
								{ from: '300', amount: '0', mode: 'fixed' },
							],
						} ),
					],
				},
			},
			{
				id: 'cod-returning',
				title: __( 'Cash on delivery for returning customers', 'beziworld-payment-rules-for-woocommerce' ),
				text: __( 'Shows cash on delivery as unavailable to guests and on the first order, with the reason.', 'beziworld-payment-rules-for-woocommerce' ),
				gateways: [ 'cod' ],
				rule: {
					name: __( 'Cash on delivery from the second order', 'beziworld-payment-rules-for-woocommerce' ),
					groups: [
						[ { type: 'customer_logged_in', value: false } ],
						[ { type: 'customer_order_count', operator: 'lt', value: '1', value2: '' } ],
					],
					actions: [ { type: 'disable', gateways: [ 'cod' ], notice: __( 'Cash on delivery is available from your second order. Log in if you have an account.', 'beziworld-payment-rules-for-woocommerce' ) } ],
				},
			},
			{
				id: 'cod-courier-text',
				title: __( 'Clearer name for cash on delivery', 'beziworld-payment-rules-for-woocommerce' ),
				text: __( 'Explains that the courier takes cash and cards. Skips local pickup.', 'beziworld-payment-rules-for-woocommerce' ),
				gateways: [ 'cod' ],
				rule: {
					name: __( 'Cash on delivery: pay the courier', 'beziworld-payment-rules-for-woocommerce' ),
					groups: [ [ { type: 'needs_shipping', value: true }, { type: 'shipping_method', operator: 'not_in', value: [ 'local_pickup' ], match: 'any' } ] ],
					actions: [ { type: 'rename', gateways: [ 'cod' ], title: __( 'Pay the courier', 'beziworld-payment-rules-for-woocommerce' ), description: __( 'Pay in cash or by card when you receive the parcel.', 'beziworld-payment-rules-for-woocommerce' ) } ],
				},
			},
			{
				id: 'backorder-no-cod',
				title: __( 'No cash on delivery for products on backorder', 'beziworld-payment-rules-for-woocommerce' ),
				text: __( 'Shows cash on delivery as unavailable while the order waits for stock.', 'beziworld-payment-rules-for-woocommerce' ),
				gateways: [ 'cod' ],
				rule: {
					name: __( 'No cash on delivery on backorder', 'beziworld-payment-rules-for-woocommerce' ),
					groups: [ [ { type: 'stock_status', operator: 'in', value: [ 'onbackorder', 'backordered' ], match: 'any' } ] ],
					actions: [ { type: 'disable', gateways: [ 'cod' ], notice: __( 'Your order contains products on backorder. Please choose an online payment.', 'beziworld-payment-rules-for-woocommerce' ) } ],
				},
			},
			{
				id: 'heavy-no-cod',
				title: __( 'No cash on delivery for heavy parcels', 'beziworld-payment-rules-for-woocommerce' ),
				text: __( 'Shows cash on delivery as unavailable above 30 in the store weight unit.', 'beziworld-payment-rules-for-woocommerce' ),
				gateways: [ 'cod' ],
				rule: {
					name: __( 'No cash on delivery above 30', 'beziworld-payment-rules-for-woocommerce' ),
					groups: [ [ { type: 'cart_weight', operator: 'gt', value: '30', value2: '' } ] ],
					actions: [ { type: 'disable', gateways: [ 'cod' ], notice: __( 'Cash on delivery is not available for parcels this heavy.', 'beziworld-payment-rules-for-woocommerce' ) } ],
				},
			},
			{
				id: 'transfer-minimum',
				title: __( 'Bank transfer from an amount', 'beziworld-payment-rules-for-woocommerce' ),
				text: __( 'Offers bank transfer for orders of at least 50.', 'beziworld-payment-rules-for-woocommerce' ),
				gateways: [ 'bacs' ],
				rule: {
					name: __( 'Bank transfer from 50', 'beziworld-payment-rules-for-woocommerce' ),
					groups: [],
					actions: [ { type: 'limit', gateways: [ 'bacs' ], min: '50', max: '', base: base, notice: __( 'Bank transfer is available for orders of at least 50.', 'beziworld-payment-rules-for-woocommerce' ) } ],
				},
			},
		] );
	}

	function TokenInput( props ) {
		var _draft = useState( '' );
		var draft = _draft[ 0 ];
		var setDraft = _draft[ 1 ];
		var values = props.value || [];

		function add() {
			var parts = draft
				.split( ',' )
				.map( function ( part ) {
					return part.trim();
				} )
				.filter( function ( part ) {
					return part && values.indexOf( part ) === -1;
				} );
			if ( parts.length ) {
				props.onChange( values.concat( parts ) );
			}
			setDraft( '' );
		}

		return h(
			Fragment,
			null,
			h(
				'div',
				{ className: 'bwpr-chips' },
				values.map( function ( value ) {
					return h(
						'button',
						{
							key: value,
							type: 'button',
							className: 'bw-badge bwpr-chip',
							title: __( 'Remove', 'beziworld-payment-rules-for-woocommerce' ),
							onClick: function () {
								props.onChange( toggleInList( values, value ) );
							},
						},
						props.labelFor ? props.labelFor( value ) : value,
						' ×'
					);
				} )
			),
			h(
				'div',
				{ className: 'bw-row' },
				h( 'input', {
					id: props.id,
					className: 'bw-input',
					type: 'text',
					value: draft,
					placeholder: props.placeholder || '',
					onChange: function ( event ) {
						setDraft( event.target.value );
					},
					onKeyDown: function ( event ) {
						if ( event.key === 'Enter' ) {
							event.preventDefault();
							add();
						}
					},
				} ),
				h( 'button', { type: 'button', className: 'bw-btn bw-btn--sm', onClick: add }, __( 'Add', 'beziworld-payment-rules-for-woocommerce' ) )
			)
		);
	}

	var productNames = {};

	function ProductPicker( props ) {
		var selected = ( props.value || [] ).map( String );
		var _query = useState( '' );
		var query = _query[ 0 ];
		var setQuery = _query[ 1 ];
		var _found = useState( [] );
		var found = _found[ 0 ];
		var setFound = _found[ 1 ];
		var _names = useState( 0 );
		var setNamesVersion = _names[ 1 ];

		useEffect(
			function () {
				var missing = selected.filter( function ( id ) {
					return ! productNames[ id ];
				} );
				if ( ! missing.length ) {
					return;
				}
				api( '/products?' + missing.map( function ( id ) {
					return 'include[]=' + encodeURIComponent( id );
				} ).join( '&' ) ).then( function ( items ) {
					items.forEach( function ( item ) {
						productNames[ String( item.id ) ] = item.name;
					} );
					setNamesVersion( Date.now() );
				} ).catch( function () {} );
			},
			[ selected.join( ',' ) ]
		);

		useEffect(
			function () {
				if ( query.length < 2 ) {
					setFound( [] );
					return undefined;
				}
				var timer = window.setTimeout( function () {
					api( '/products?search=' + encodeURIComponent( query ) ).then( function ( items ) {
						items.forEach( function ( item ) {
							productNames[ String( item.id ) ] = item.name;
						} );
						setFound( items );
					} ).catch( function () {
						setFound( [] );
					} );
				}, 300 );
				return function () {
					window.clearTimeout( timer );
				};
			},
			[ query ]
		);

		return h(
			Fragment,
			null,
			h(
				'div',
				{ className: 'bwpr-chips' },
				selected.map( function ( id ) {
					return h(
						'button',
						{
							key: id,
							type: 'button',
							className: 'bw-badge bwpr-chip',
							title: __( 'Remove', 'beziworld-payment-rules-for-woocommerce' ),
							onClick: function () {
								props.onChange( toggleInList( selected, id ) );
							},
						},
						( productNames[ id ] || '#' + id ) + ' ×'
					);
				} )
			),
			h( 'input', {
				id: props.id,
				className: 'bw-input',
				type: 'search',
				value: query,
				placeholder: __( 'Search products (at least 2 letters)', 'beziworld-payment-rules-for-woocommerce' ),
				onChange: function ( event ) {
					setQuery( event.target.value );
				},
			} ),
			found.length
				? h(
						'div',
						{ className: 'bw-checklist' },
						found.map( function ( item ) {
							var id = String( item.id );
							var on = selected.indexOf( id ) !== -1;
							return h(
								'label',
								{ key: id, className: 'bw-check' + ( on ? ' bw-check--on' : '' ) },
								h( 'input', {
									type: 'checkbox',
									checked: on,
									onChange: function () {
										props.onChange( toggleInList( selected, id ) );
									},
								} ),
								item.name
							);
						} )
				  )
				: null
		);
	}

	function NumberRow( props ) {
		var ops = numberOperators();
		var condition = props.condition;
		return h(
			'div',
			{ className: 'bw-fields' },
			h(
				Field,
				{ id: props.id + '-op', label: __( 'Operator', 'beziworld-payment-rules-for-woocommerce' ) },
				h( Select, {
					id: props.id + '-op',
					value: condition.operator,
					onChange: function ( v ) {
						props.set( 'operator', v );
					},
					options: mapOptions( ops ),
				} )
			),
			h(
				Field,
				{ id: props.id + '-value', label: props.unit },
				h( TextInput, {
					id: props.id + '-value',
					numeric: true,
					value: condition.value,
					onChange: function ( v ) {
						props.set( 'value', v );
					},
				} )
			),
			condition.operator === 'between'
				? h(
						Field,
						{ id: props.id + '-value2', label: __( 'Upper value', 'beziworld-payment-rules-for-woocommerce' ) },
						h( TextInput, {
							id: props.id + '-value2',
							numeric: true,
							value: condition.value2,
							onChange: function ( v ) {
								props.set( 'value2', v );
							},
						} )
				  )
				: null
		);
	}

	function RangeRow( props ) {
		var type = props.kind === 'time' ? 'time' : 'date';
		return h(
			'div',
			{ className: 'bw-fields' },
			h(
				Field,
				{ id: props.id + '-from', label: __( 'From', 'beziworld-payment-rules-for-woocommerce' ) },
				h( 'input', {
					id: props.id + '-from',
					className: 'bw-input',
					type: type,
					value: props.condition.value || '',
					onChange: function ( event ) {
						props.set( 'value', event.target.value );
					},
				} )
			),
			h(
				Field,
				{
					id: props.id + '-to',
					label: __( 'To', 'beziworld-payment-rules-for-woocommerce' ),
					hint: props.kind === 'time' ? __( 'A range past midnight, such as 22:00 to 06:00, is allowed.', 'beziworld-payment-rules-for-woocommerce' ) : __( 'Leave empty for an open range.', 'beziworld-payment-rules-for-woocommerce' ),
				},
				h( 'input', {
					id: props.id + '-to',
					className: 'bw-input',
					type: type,
					value: props.condition.value2 || '',
					onChange: function ( event ) {
						props.set( 'value2', event.target.value );
					},
				} )
			)
		);
	}

	var MATCH_TYPES = [ 'shipping_method', 'product', 'product_category', 'product_tag', 'shipping_class', 'product_type', 'stock_status', 'coupon' ];

	function SetEditor( props ) {
		var condition = props.condition;
		var schema = props.schema;
		var options = setOptions( condition.type, schema );
		var selected = ( condition.value || [] ).map( String );
		var values;

		if ( condition.type === 'product' ) {
			values = h( ProductPicker, { id: props.id + '-values', value: selected, onChange: function ( v ) {
				props.set( 'value', v );
			} } );
		} else if ( options ) {
			values = h( CheckList, {
				label: props.label,
				options: options,
				searchable: options.length > 12,
				selected: selected,
				onChange: function ( v ) {
					props.set( 'value', v );
				},
			} );
		} else {
			values = h( TokenInput, {
				id: props.id + '-values',
				value: selected,
				placeholder: condition.type === 'coupon' ? __( 'Coupon codes, or * for any coupon', 'beziworld-payment-rules-for-woocommerce' ) : __( 'Type a value and press Enter', 'beziworld-payment-rules-for-woocommerce' ),
				onChange: function ( v ) {
					props.set( 'value', v );
				},
			} );
		}

		return h(
			Fragment,
			null,
			h(
				'div',
				{ className: 'bw-fields' },
				h(
					Field,
					{ id: props.id + '-op', label: __( 'Operator', 'beziworld-payment-rules-for-woocommerce' ) },
					h( Select, {
						id: props.id + '-op',
						value: condition.operator || 'in',
						onChange: function ( v ) {
							props.set( 'operator', v );
						},
						options: [
							{ value: 'in', label: __( 'is one of', 'beziworld-payment-rules-for-woocommerce' ) },
							{ value: 'not_in', label: __( 'is none of', 'beziworld-payment-rules-for-woocommerce' ) },
						],
					} )
				),
				MATCH_TYPES.indexOf( condition.type ) !== -1
					? h(
							Field,
							{ id: props.id + '-match', label: __( 'Match', 'beziworld-payment-rules-for-woocommerce' ) },
							h( Select, {
								id: props.id + '-match',
								value: condition.match || 'any',
								onChange: function ( v ) {
									props.set( 'match', v );
								},
								options: [
									{ value: 'any', label: __( 'Any of the values', 'beziworld-payment-rules-for-woocommerce' ) },
									{ value: 'all', label: __( 'All of the values', 'beziworld-payment-rules-for-woocommerce' ) },
								],
							} )
					  )
					: null
			),
			h( 'div', { className: 'bw-field' }, h( 'span', { className: 'bw-field__label' }, __( 'Values', 'beziworld-payment-rules-for-woocommerce' ) ), values )
		);
	}

	function ConditionEditor( props ) {
		var schema = props.schema;
		var condition = props.condition;
		var id = props.id;
		var labels = conditionLabels();
		var def = conditionDef( condition.type );

		function set( key, value ) {
			var copy = clone( condition );
			copy[ key ] = value;
			props.onChange( copy );
		}

		var known = {};
		var groups = conditionGroups().map( function ( group ) {
			return {
				label: group.label,
				options: group.types
					.filter( function ( type ) {
						known[ type ] = true;
						return ( schema.conditions || [] ).some( function ( item ) {
							return item.type === type;
						} );
					} )
					.map( function ( type ) {
						return { value: type, label: labels[ type ] || type };
					} ),
			};
		} );
		var extra = ( schema.conditions || [] )
			.filter( function ( item ) {
				return ! known[ item.type ];
			} )
			.map( function ( item ) {
				return { value: item.type, label: labels[ item.type ] || item.type };
			} );
		if ( extra.length ) {
			groups.push( { label: __( 'Other', 'beziworld-payment-rules-for-woocommerce' ), options: extra } );
		}

		var typeSelect = h(
			Field,
			{ id: id + '-type', label: __( 'Condition', 'beziworld-payment-rules-for-woocommerce' ) },
			h(
				'select',
				{
					id: id + '-type',
					className: 'bw-select',
					value: condition.type,
					onChange: function ( event ) {
						props.onChange( newCondition( event.target.value ) );
					},
				},
				groups.map( function ( group ) {
					return h(
						'optgroup',
						{ key: group.label, label: group.label },
						group.options.map( function ( option ) {
							return h( 'option', { key: option.value, value: option.value }, option.label );
						} )
					);
				} )
			)
		);

		var body = applyFilters( 'conditionEditor', null, { condition: condition, set: set, schema: schema, id: id, h: h } );
		if ( ! body ) {
			if ( def.kind === 'number' ) {
				var unit = __( 'Value', 'beziworld-payment-rules-for-woocommerce' );
				if ( condition.type === 'cart_total' || condition.type === 'customer_total_spent' ) {
					/* translators: %s: currency code. */
					unit = sprintf( __( 'Amount (%s)', 'beziworld-payment-rules-for-woocommerce' ), schema.currency || '' );
				} else if ( condition.type === 'cart_weight' ) {
					/* translators: %s: weight unit. */
					unit = sprintf( __( 'Weight (%s)', 'beziworld-payment-rules-for-woocommerce' ), schema.weight_unit || '' );
				}
				body = h(
					Fragment,
					null,
					h( NumberRow, { id: id, condition: condition, set: set, unit: unit } ),
					condition.type === 'cart_total'
						? h( BaseOptions, {
								id: id + '-base',
								value: condition.base,
								onChange: function ( v ) {
									set( 'base', v );
								},
						  } )
						: null
				);
			} else if ( def.kind === 'bool' ) {
				body = h(
					Field,
					{ id: id + '-bool', label: __( 'Value', 'beziworld-payment-rules-for-woocommerce' ) },
					h( Select, {
						id: id + '-bool',
						value: condition.value ? 'yes' : 'no',
						onChange: function ( v ) {
							set( 'value', v === 'yes' );
						},
						options: [
							{ value: 'yes', label: __( 'Yes', 'beziworld-payment-rules-for-woocommerce' ) },
							{ value: 'no', label: __( 'No', 'beziworld-payment-rules-for-woocommerce' ) },
						],
					} )
				);
			} else if ( def.kind === 'time' || def.kind === 'date' ) {
				body = h( RangeRow, { id: id, kind: def.kind, condition: condition, set: set } );
			} else {
				body = h( SetEditor, { id: id, condition: condition, schema: schema, set: set, label: labels[ condition.type ] || condition.type } );
			}
		}

		return h(
			'div',
			{ className: 'bwpr-condition' },
			h(
				'div',
				{ className: 'bwpr-condition__top' },
				typeSelect,
				h( IconButton, { icon: 'trash', label: __( 'Remove condition', 'beziworld-payment-rules-for-woocommerce' ), className: 'bw-btn--danger', onClick: props.onRemove } )
			),
			body
		);
	}

	function TiersEditor( props ) {
		var tiers = props.value || [];
		function update( index, key, value ) {
			var copy = clone( tiers );
			copy[ index ][ key ] = value;
			props.onChange( copy );
		}
		return h(
			'div',
			{ className: 'bw-field' },
			h( 'span', { className: 'bw-field__label' }, __( 'Tiers', 'beziworld-payment-rules-for-woocommerce' ) ),
			h(
				'p',
				{ className: 'bw-field__hint' },
				__( 'The tier with the highest "from" amount that the order reaches applies. Use a negative fee for a discount.', 'beziworld-payment-rules-for-woocommerce' )
			),
			tiers.map( function ( tier, index ) {
				var base = props.id + '-t' + index;
				return h(
					'div',
					{ key: index, className: 'bw-fields bwpr-tier' },
					h(
						Field,
						{ id: base + '-from', label: __( 'From amount', 'beziworld-payment-rules-for-woocommerce' ) },
						h( TextInput, { id: base + '-from', numeric: true, value: tier.from, onChange: function ( v ) {
							update( index, 'from', v );
						} } )
					),
					h(
						Field,
						{ id: base + '-amount', label: __( 'Fee', 'beziworld-payment-rules-for-woocommerce' ) },
						h( TextInput, { id: base + '-amount', numeric: true, value: tier.amount, onChange: function ( v ) {
							update( index, 'amount', v );
						} } )
					),
					h(
						Field,
						{ id: base + '-mode', label: __( 'Type', 'beziworld-payment-rules-for-woocommerce' ) },
						h( Select, {
							id: base + '-mode',
							value: tier.mode || 'fixed',
							onChange: function ( v ) {
								update( index, 'mode', v );
							},
							options: [
								{ value: 'fixed', label: __( 'Fixed amount', 'beziworld-payment-rules-for-woocommerce' ) },
								{ value: 'percent', label: __( 'Percentage', 'beziworld-payment-rules-for-woocommerce' ) },
							],
						} )
					),
					h(
						'button',
						{
							type: 'button',
							className: 'bw-btn bw-btn--ghost bw-btn--sm',
							onClick: function () {
								var copy = clone( tiers );
								copy.splice( index, 1 );
								props.onChange( copy );
							},
						},
						__( 'Remove', 'beziworld-payment-rules-for-woocommerce' )
					)
				);
			} ),
			h(
				'button',
				{
					type: 'button',
					className: 'bw-btn bw-btn--sm',
					onClick: function () {
						props.onChange( tiers.concat( [ { from: '', amount: '', mode: 'fixed' } ] ) );
					},
				},
				__( 'Add tier', 'beziworld-payment-rules-for-woocommerce' )
			)
		);
	}

	function CurrencyAmounts( props ) {
		var map = props.value || {};
		var codes = Object.keys( map );
		var _code = useState( '' );
		var code = _code[ 0 ];
		var setCode = _code[ 1 ];
		var currencies = Object.keys( activeSchema.currencies || {} ).filter( function ( c ) {
			return c !== activeSchema.currency && codes.indexOf( c ) === -1;
		} );
		function set( key, value ) {
			var copy = Object.assign( {}, map );
			if ( value === null ) {
				delete copy[ key ];
			} else {
				copy[ key ] = value;
			}
			props.onChange( copy );
		}
		return h(
			'div',
			{ className: 'bw-field' },
			h( 'span', { className: 'bw-field__label' }, __( 'Amounts in other currencies (optional)', 'beziworld-payment-rules-for-woocommerce' ) ),
			h(
				'p',
				{ className: 'bw-field__hint' },
				__( 'Without an amount here, the fee is converted from the store currency with the rate of your currency switcher.', 'beziworld-payment-rules-for-woocommerce' )
			),
			codes.map( function ( c ) {
				return h(
					'div',
					{ key: c, className: 'bw-fields' },
					h(
						Field,
						{ id: props.id + '-' + c, label: c },
						h( TextInput, { id: props.id + '-' + c, numeric: true, value: map[ c ], onChange: function ( v ) {
							set( c, v );
						} } )
					),
					h(
						'button',
						{ type: 'button', className: 'bw-btn bw-btn--ghost bw-btn--sm', onClick: function () {
							set( c, null );
						} },
						__( 'Remove', 'beziworld-payment-rules-for-woocommerce' )
					)
				);
			} ),
			h(
				'div',
				{ className: 'bw-row' },
				h( Select, {
					id: props.id + '-new',
					value: code,
					onChange: setCode,
					options: [ { value: '', label: __( 'Choose a currency', 'beziworld-payment-rules-for-woocommerce' ) } ].concat(
						currencies.map( function ( c ) {
							return { value: c, label: c };
						} )
					),
				} ),
				h(
					'button',
					{
						type: 'button',
						className: 'bw-btn bw-btn--sm',
						disabled: ! code,
						onClick: function () {
							set( code, '' );
							setCode( '' );
						},
					},
					__( 'Add currency', 'beziworld-payment-rules-for-woocommerce' )
				)
			)
		);
	}

	function FeeDetails( props ) {
		var action = props.action;
		var schema = props.schema;
		var id = props.id;
		var set = props.set;
		var tiered = action.mode === 'tiered';
		return h(
			Fragment,
			null,
			h(
				'div',
				{ className: 'bw-fields' },
				h(
					Field,
					{ id: id + '-mode', label: __( 'Type', 'beziworld-payment-rules-for-woocommerce' ) },
					h( Select, {
						id: id + '-mode',
						value: action.mode,
						onChange: function ( v ) {
							set( 'mode', v );
						},
						options: [
							{ value: 'fixed', label: __( 'Fixed amount', 'beziworld-payment-rules-for-woocommerce' ) },
							{ value: 'percent', label: __( 'Percentage', 'beziworld-payment-rules-for-woocommerce' ) },
							{ value: 'per_item', label: __( 'Amount per item', 'beziworld-payment-rules-for-woocommerce' ) },
							{ value: 'tiered', label: __( 'Tiers by order amount', 'beziworld-payment-rules-for-woocommerce' ) },
						],
					} )
				),
				tiered
					? null
					: h(
							Field,
							{
								id: id + '-amount',
								label: action.mode === 'percent' ? __( 'Percent', 'beziworld-payment-rules-for-woocommerce' ) : __( 'Amount', 'beziworld-payment-rules-for-woocommerce' ),
								hint: __( 'Net amount. Use a negative value for a discount.', 'beziworld-payment-rules-for-woocommerce' ),
							},
							h( TextInput, { id: id + '-amount', numeric: true, value: action.amount, onChange: function ( v ) {
								set( 'amount', v );
							} } )
					  ),
				h(
					Field,
					{ id: id + '-fmin', label: __( 'Minimum', 'beziworld-payment-rules-for-woocommerce' ) },
					h( TextInput, { id: id + '-fmin', numeric: true, value: action.min, onChange: function ( v ) {
						set( 'min', v );
					} } )
				),
				h(
					Field,
					{ id: id + '-fmax', label: __( 'Maximum', 'beziworld-payment-rules-for-woocommerce' ) },
					h( TextInput, { id: id + '-fmax', numeric: true, value: action.max, onChange: function ( v ) {
						set( 'max', v );
					} } )
				)
			),
			tiered ? h( TiersEditor, { id: id + '-tiers', value: action.tiers, onChange: function ( v ) {
				set( 'tiers', v );
			} } ) : null,
			action.mode === 'percent' || tiered
				? h( BaseOptions, { id: id + '-base', value: action.base, onChange: function ( v ) {
						set( 'base', v );
				  } } )
				: null,
			action.mode === 'fixed' || action.mode === 'per_item'
				? h( CurrencyAmounts, { id: id + '-cur', value: action.currency_amounts, onChange: function ( v ) {
						set( 'currency_amounts', v );
				  } } )
				: null,
			h(
				'div',
				{ className: 'bw-fields' },
				h(
					Field,
					{ id: id + '-label', label: __( 'Label shown to the customer', 'beziworld-payment-rules-for-woocommerce' ), className: 'bw-field--wide' },
					h( TextInput, {
						id: id + '-label',
						maxLength: 80,
						value: action.label,
						placeholder: isDiscount( action ) ? __( 'Payment discount', 'beziworld-payment-rules-for-woocommerce' ) : __( 'Payment fee', 'beziworld-payment-rules-for-woocommerce' ),
						onChange: function ( v ) {
							set( 'label', v );
						},
					} )
				),
				h(
					Field,
					{
						id: id + '-tax',
						label: __( 'Tax class', 'beziworld-payment-rules-for-woocommerce' ),
						hint:
							action.tax_mode === 'cart'
								? __( 'Works like shipping taxed by cart items: the standard rate when any product uses it, otherwise the first class from the tax settings. Without taxable products the fee has no tax.', 'beziworld-payment-rules-for-woocommerce' )
								: __( 'A discount always lowers the tax of the products, whatever the class.', 'beziworld-payment-rules-for-woocommerce' ),
					},
					h( Select, {
						id: id + '-tax',
						// The prefix keeps the products option apart from a tax class with any name.
						value: action.tax_mode === 'cart' ? 'cart' : 'class:' + ( action.tax_class || '' ),
						onChange: function ( v ) {
							props.merge( v === 'cart' ? { tax_mode: 'cart' } : { tax_mode: 'class', tax_class: v.slice( 6 ) } );
						},
						options: [ { value: 'cart', label: __( 'Same as the products in the cart', 'beziworld-payment-rules-for-woocommerce' ) } ].concat(
							( schema.tax_classes || [] ).map( function ( c ) {
								return { value: 'class:' + c.slug, label: c.name };
							} )
						),
					} )
				),
				h(
					'div',
					{ className: 'bw-field' },
					h( 'span', { className: 'bw-field__label' }, __( 'Tax', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( Switch, {
						checked: action.taxable,
						label: __( 'Taxable', 'beziworld-payment-rules-for-woocommerce' ),
						onChange: function ( v ) {
							set( 'taxable', v );
						},
					} )
				)
			)
		);
	}

	function ActionEditor( props ) {
		var schema = props.schema;
		var action = props.action;
		var id = props.id;
		var labels = actionLabels();

		function set( key, value ) {
			var copy = clone( action );
			copy[ key ] = value;
			props.onChange( copy );
		}

		function merge( values ) {
			props.onChange( Object.assign( clone( action ), values ) );
		}

		var types = Object.keys( labels );
		( schema.actions || [] ).forEach( function ( item ) {
			if ( types.indexOf( item.type ) === -1 ) {
				types.push( item.type );
			}
		} );

		var gateways = ( schema.gateways || [] ).map( function ( g ) {
			return { value: g.id, label: g.enabled ? g.title : g.title + ' ' + __( '(disabled)', 'beziworld-payment-rules-for-woocommerce' ) };
		} );

		var details = applyFilters( 'actionEditor', null, { action: action, set: set, schema: schema, id: id, h: h } );
		if ( ! details ) {
			switch ( action.type ) {
				case 'limit':
					details = h(
						Fragment,
						null,
						h(
							'div',
							{ className: 'bw-fields' },
							h(
								Field,
								{ id: id + '-min', label: __( 'Minimum order amount', 'beziworld-payment-rules-for-woocommerce' ) },
								h( TextInput, { id: id + '-min', numeric: true, value: action.min, onChange: function ( v ) {
									set( 'min', v );
								} } )
							),
							h(
								Field,
								{ id: id + '-max', label: __( 'Maximum order amount', 'beziworld-payment-rules-for-woocommerce' ) },
								h( TextInput, { id: id + '-max', numeric: true, value: action.max, onChange: function ( v ) {
									set( 'max', v );
								} } )
							)
						),
						h( BaseOptions, { id: id + '-base', value: action.base, onChange: function ( v ) {
							set( 'base', v );
						} } )
					);
					break;
				case 'fee':
					details = h( FeeDetails, { id: id, action: action, schema: schema, set: set, merge: merge } );
					break;
				case 'highlight':
					details = h(
						Field,
						{ id: id + '-badge', label: __( 'Badge text', 'beziworld-payment-rules-for-woocommerce' ) },
						h( TextInput, { id: id + '-badge', maxLength: 40, value: action.badge, onChange: function ( v ) {
							set( 'badge', v );
						} } )
					);
					break;
				case 'position':
					details = h(
						Field,
						{ id: id + '-pos', label: __( 'Position', 'beziworld-payment-rules-for-woocommerce' ), hint: __( '1 puts the payment methods at the top of the list.', 'beziworld-payment-rules-for-woocommerce' ), className: 'bwpr-narrow' },
						h( TextInput, { id: id + '-pos', numeric: true, value: String( action.position ), onChange: function ( v ) {
							set( 'position', parseInt( v, 10 ) || 0 );
						} } )
					);
					break;
				case 'rename':
					details = h(
						Fragment,
						null,
						h(
							Field,
							{ id: id + '-title', label: __( 'Title', 'beziworld-payment-rules-for-woocommerce' ) },
							h( TextInput, { id: id + '-title', maxLength: 80, value: action.title, onChange: function ( v ) {
								set( 'title', v );
							} } )
						),
						h(
							Field,
							{ id: id + '-desc', label: __( 'Description', 'beziworld-payment-rules-for-woocommerce' ) },
							h( TextInput, { id: id + '-desc', maxLength: 300, value: action.description, onChange: function ( v ) {
								set( 'description', v );
							} } )
						)
					);
					break;
			}
		}

		var withNotice = [ 'hide', 'show_only', 'disable', 'limit' ].indexOf( action.type ) !== -1;

		return h(
			'div',
			{ className: 'bwpr-action' },
			h(
				'div',
				{ className: 'bwpr-condition__top' },
				h(
					Field,
					{ id: id + '-type', label: __( 'Action', 'beziworld-payment-rules-for-woocommerce' ) },
					h( Select, {
						id: id + '-type',
						value: action.type,
						onChange: function ( type ) {
							var next = newAction( type );
							next.gateways = action.gateways || [];
							props.onChange( next );
						},
						options: types.map( function ( key ) {
							return { value: key, label: labels[ key ] || key };
						} ),
					} )
				),
				h( IconButton, { icon: 'trash', label: __( 'Remove action', 'beziworld-payment-rules-for-woocommerce' ), className: 'bw-btn--danger', onClick: props.onRemove } )
			),
			h(
				'div',
				{ className: 'bw-field' },
				h( 'span', { className: 'bw-field__label' }, __( 'Payment methods', 'beziworld-payment-rules-for-woocommerce' ) ),
				h( CheckList, {
					label: __( 'Payment methods', 'beziworld-payment-rules-for-woocommerce' ),
					options: gateways,
					selected: action.gateways || [],
					onChange: function ( v ) {
						set( 'gateways', v );
					},
				} ),
				needsGateways( action ) && ! ( action.gateways || [] ).length
					? h( 'span', { className: 'bw-field__hint bwpr-invalid', role: 'alert' }, __( 'Choose at least one payment method. The rules cannot be saved while an action has none.', 'beziworld-payment-rules-for-woocommerce' ) )
					: null
			),
			details,
			action.type === 'highlight' || action.type === 'rename'
				? h( 'p', { className: 'bw-field__hint' }, __( 'The classic checkout changes the payment method itself. The checkout block has no way to do that, so it shows the text below the list of payment methods.', 'beziworld-payment-rules-for-woocommerce' ) )
				: null,
			withNotice
				? h(
						Field,
						{
							id: id + '-notice',
							label: __( 'Reason shown to the customer (optional)', 'beziworld-payment-rules-for-woocommerce' ),
							hint:
								action.type === 'disable'
									? __( 'Shown next to the payment method in the classic checkout, and below the list of payment methods in the checkout block and on the order payment page.', 'beziworld-payment-rules-for-woocommerce' )
									: __( 'Shown when "Show unavailable payment methods with the reason" is on in the settings.', 'beziworld-payment-rules-for-woocommerce' ),
						},
						h( TextInput, { id: id + '-notice', maxLength: 200, value: action.notice, onChange: function ( v ) {
							set( 'notice', v );
						} } )
				  )
				: null
		);
	}

	function RuleEditor( props ) {
		var schema = props.schema;
		var rule = props.rule;
		var base = 'bwpr-rule-' + rule._key;

		function set( key, value ) {
			var copy = clone( rule );
			copy[ key ] = value;
			props.onChange( copy );
		}

		function setGroup( index, group ) {
			var groups = clone( rule.groups || [] );
			if ( group.length ) {
				groups[ index ] = group;
			} else {
				groups.splice( index, 1 );
			}
			set( 'groups', groups );
		}

		return h(
			'div',
			{ className: 'bwpr-editor' },
			h(
				'div',
				{ className: 'bw-fields' },
				h(
					Field,
					{ id: base + '-name', label: __( 'Rule name', 'beziworld-payment-rules-for-woocommerce' ), className: 'bw-field--wide' },
					h( TextInput, {
						id: base + '-name',
						maxLength: 120,
						value: rule.name,
						placeholder: __( 'For example: no cash on delivery abroad', 'beziworld-payment-rules-for-woocommerce' ),
						onChange: function ( v ) {
							set( 'name', v );
						},
					} )
				),
				h(
					Field,
					{
						id: base + '-priority',
						label: __( 'Priority', 'beziworld-payment-rules-for-woocommerce' ),
						hint: __( 'Lower numbers run first.', 'beziworld-payment-rules-for-woocommerce' ),
						className: 'bwpr-narrow',
					},
					h( TextInput, {
						id: base + '-priority',
						numeric: true,
						value: String( rule.priority ),
						onChange: function ( v ) {
							set( 'priority', parseInt( v, 10 ) || 0 );
						},
					} )
				),
				h(
					'div',
					{ className: 'bw-field bwpr-narrow' },
					h( 'span', { className: 'bw-field__label' }, __( 'After this rule', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( Switch, {
						checked: rule.stop,
						label: __( 'Stop processing other rules', 'beziworld-payment-rules-for-woocommerce' ),
						onChange: function ( v ) {
							set( 'stop', v );
						},
					} )
				)
			),
			h( 'h3', { className: 'bwpr-section-title' }, __( 'Conditions', 'beziworld-payment-rules-for-woocommerce' ) ),
			h(
				'p',
				{ className: 'bw-field__hint' },
				__( 'All conditions in a group must match. The rule applies when any group matches. A rule without conditions always applies.', 'beziworld-payment-rules-for-woocommerce' )
			),
			( rule.groups || [] ).map( function ( group, gIndex ) {
				return h(
					Fragment,
					{ key: 'g' + gIndex },
					gIndex > 0 ? h( 'div', { className: 'bwpr-or' }, __( 'or', 'beziworld-payment-rules-for-woocommerce' ) ) : null,
					h(
						'div',
						{ className: 'bwpr-group' },
						group.map( function ( condition, cIndex ) {
							return h( ConditionEditor, {
								key: 'c' + cIndex,
								id: base + '-g' + gIndex + '-c' + cIndex,
								schema: schema,
								condition: condition,
								onChange: function ( next ) {
									var copy = clone( group );
									copy[ cIndex ] = next;
									setGroup( gIndex, copy );
								},
								onRemove: function () {
									var copy = clone( group );
									copy.splice( cIndex, 1 );
									setGroup( gIndex, copy );
								},
							} );
						} ),
						h(
							'button',
							{
								type: 'button',
								className: 'bw-btn bw-btn--sm',
								onClick: function () {
									var copy = clone( group );
									copy.push( newCondition( 'cart_total' ) );
									setGroup( gIndex, copy );
								},
							},
							__( 'Add condition', 'beziworld-payment-rules-for-woocommerce' )
						)
					)
				);
			} ),
			h(
				'button',
				{
					type: 'button',
					className: 'bw-btn bw-btn--ghost bw-btn--sm',
					onClick: function () {
						var groups = clone( rule.groups || [] );
						groups.push( [ newCondition( 'billing_country' ) ] );
						set( 'groups', groups );
					},
				},
				__( 'Add an alternative group (or)', 'beziworld-payment-rules-for-woocommerce' )
			),
			h( 'h3', { className: 'bwpr-section-title' }, __( 'Actions', 'beziworld-payment-rules-for-woocommerce' ) ),
			( rule.actions || [] ).map( function ( action, aIndex ) {
				return h( ActionEditor, {
					key: 'a' + aIndex,
					id: base + '-a' + aIndex,
					schema: schema,
					action: action,
					onChange: function ( next ) {
						var actions = clone( rule.actions );
						actions[ aIndex ] = next;
						set( 'actions', actions );
					},
					onRemove: function () {
						var actions = clone( rule.actions );
						actions.splice( aIndex, 1 );
						set( 'actions', actions );
					},
				} );
			} ),
			h(
				'button',
				{
					type: 'button',
					className: 'bw-btn bw-btn--sm',
					onClick: function () {
						var actions = clone( rule.actions || [] );
						actions.push( newAction( 'fee' ) );
						set( 'actions', actions );
					},
				},
				__( 'Add action', 'beziworld-payment-rules-for-woocommerce' )
			)
		);
	}

	function TemplatePicker( props ) {
		var installed = ( props.schema.gateways || [] ).map( function ( g ) {
			return g.id;
		} );
		var templates = ruleTemplates();
		return h(
			'div',
			{ className: 'bwpr-templates' },
			h( 'h3', { className: 'bwpr-section-title' }, __( 'Start from a template', 'beziworld-payment-rules-for-woocommerce' ) ),
			h(
				'div',
				{ className: 'bwpr-templates__grid' },
				templates.map( function ( template ) {
					var missing = ( template.gateways || [] ).filter( function ( id ) {
						return installed.indexOf( id ) === -1;
					} );
					return h(
						'div',
						{ key: template.id, className: 'bwpr-template' },
						h( 'p', { className: 'bwpr-template__title' }, template.title ),
						h( 'p', { className: 'bw-field__hint' }, template.text ),
						missing.length
							? h(
									'p',
									{ className: 'bw-field__hint' },
									/* translators: %s: payment method ids. */
									sprintf( __( 'Needs: %s', 'beziworld-payment-rules-for-woocommerce' ), missing.join( ', ' ) )
							  )
							: null,
						h(
							'button',
							{
								type: 'button',
								className: 'bw-btn bw-btn--sm',
								disabled: missing.length > 0,
								onClick: function () {
									props.onPick( template.rule );
								},
							},
							__( 'Add this rule', 'beziworld-payment-rules-for-woocommerce' )
						)
					);
				} )
			)
		);
	}

	function RulesTab( props ) {
		var schema = props.schema;
		var initial = useMemo(
			function () {
				return ( props.doc.rules || [] ).map( function ( rule ) {
					return Object.assign( clone( rule ), { _key: nextKey() } );
				} );
			},
			[ props.doc ]
		);
		var _rules = useState( initial );
		var rules = _rules[ 0 ];
		var setRules = _rules[ 1 ];
		var _open = useState( null );
		var open = _open[ 0 ];
		var setOpen = _open[ 1 ];
		var _confirm = useState( null );
		var confirmKey = _confirm[ 0 ];
		var setConfirm = _confirm[ 1 ];
		var _busy = useState( false );
		var busy = _busy[ 0 ];
		var setBusy = _busy[ 1 ];
		var _dirty = useState( false );
		var dirty = _dirty[ 0 ];
		var setDirty = _dirty[ 1 ];

		var _templates = useState( false );
		var showTemplates = _templates[ 0 ];
		var setShowTemplates = _templates[ 1 ];

		useEffect(
			function () {
				setRules( initial );
				setDirty( false );
			},
			[ initial ]
		);

		function update( next ) {
			setRules( next );
			setDirty( true );
		}

		function replace( key, rule ) {
			update(
				rules.map( function ( item ) {
					return item._key === key ? rule : item;
				} )
			);
		}

		function move( index, delta ) {
			var copy = rules.slice();
			var target = index + delta;
			if ( target < 0 || target >= copy.length ) {
				return;
			}
			var item = copy.splice( index, 1 )[ 0 ];
			copy.splice( target, 0, item );
			update( copy );
		}

		function save() {
			var incomplete = rules.filter( function ( rule ) {
				return incompleteActions( rule ).length > 0;
			} );
			if ( incomplete.length ) {
				setOpen( incomplete[ 0 ]._key );
				props.notify( {
					type: 'error',
					text: __( 'Some actions have no payment method. Choose at least one in:', 'beziworld-payment-rules-for-woocommerce' ),
					items: incomplete.map( function ( rule ) {
						return rule.name || __( 'Untitled rule', 'beziworld-payment-rules-for-woocommerce' );
					} ),
				} );
				return;
			}
			setBusy( true );
			var payload = rules.map( function ( rule ) {
				var copy = clone( rule );
				delete copy._key;
				return copy;
			} );
			api( '/rules', { method: 'PUT', data: { revision: props.doc.revision, rules: payload } } )
				.then( function ( response ) {
					props.onSaved( response );
					setOpen( null );
					props.notify(
						response.warnings && response.warnings.length
							? {
									type: 'warn',
									text: __( 'Rules saved with corrections:', 'beziworld-payment-rules-for-woocommerce' ),
									items: response.warnings,
							  }
							: { type: 'success', text: __( 'Rules saved.', 'beziworld-payment-rules-for-woocommerce' ) }
					);
				} )
				.catch( function ( error ) {
					props.notify( { type: 'error', text: errorText( error ) } );
				} )
				.finally( function () {
					setBusy( false );
				} );
		}

		return h(
			'div',
			{ className: 'bw-card' },
			h(
				'div',
				{ className: 'bw-card__head' },
				h(
					'div',
					null,
					h( 'span', { className: 'bw-eyebrow' }, __( 'Rules', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( 'h2', { className: 'bw-card__title' }, __( 'Conditions, limits, fees and discounts', 'beziworld-payment-rules-for-woocommerce' ) ),
					h(
						'p',
						{ className: 'bw-card__lead' },
						__( 'Rules run after the quick matrix, from the lowest priority number. Changes take effect after you save.', 'beziworld-payment-rules-for-woocommerce' )
					)
				),
				h(
					'div',
					{ className: 'bw-row' },
					h(
						'button',
						{
							type: 'button',
							className: 'bw-btn',
							'aria-expanded': showTemplates,
							onClick: function () {
								setShowTemplates( ! showTemplates );
							},
						},
						__( 'Templates', 'beziworld-payment-rules-for-woocommerce' )
					),
					h(
						'button',
						{
							type: 'button',
							className: 'bw-btn',
							onClick: function () {
								var rule = newRule();
								update( rules.concat( [ rule ] ) );
								setOpen( rule._key );
							},
						},
						__( 'Add rule', 'beziworld-payment-rules-for-woocommerce' )
					),
					h( SaveBar, { onSave: save, busy: busy, dirty: dirty, disabled: busy || ! dirty, label: __( 'Save rules', 'beziworld-payment-rules-for-woocommerce' ) } )
				)
			),
			showTemplates
				? h( TemplatePicker, {
						schema: schema,
						onPick: function ( template ) {
							var rule = Object.assign( newRule(), clone( template ), { _key: nextKey(), id: '', enabled: true, priority: 10, stop: false } );
							update( rules.concat( [ rule ] ) );
							setOpen( rule._key );
							setShowTemplates( false );
						},
				  } )
				: null,
			rules.length
				? h(
						'div',
						{ className: 'bwpr-rules' },
						rules.map( function ( rule, index ) {
							var isOpen = open === rule._key;
							return h(
								'div',
								{ key: rule._key, className: 'bwpr-rule' + ( rule.enabled ? '' : ' bwpr-rule--off' ) },
								h(
									'div',
									{ className: 'bwpr-rule__head' },
									h( Switch, {
										checked: rule.enabled,
										ariaLabel: __( 'Rule enabled', 'beziworld-payment-rules-for-woocommerce' ),
										onChange: function ( v ) {
											var copy = clone( rule );
											copy.enabled = v;
											replace( rule._key, copy );
										},
									} ),
									h(
										'div',
										{ className: 'bwpr-rule__text' },
										h(
											'h3',
											{ className: 'bwpr-rule__name' },
											rule.name || __( 'Untitled rule', 'beziworld-payment-rules-for-woocommerce' ),
											h( 'span', { className: 'bw-badge' }, sprintf( /* translators: %d: rule priority. */ __( 'priority %d', 'beziworld-payment-rules-for-woocommerce' ), rule.priority ) ),
											rule.stop ? h( 'span', { className: 'bw-badge bw-badge--warn' }, __( 'stops', 'beziworld-payment-rules-for-woocommerce' ) ) : null
										),
										h( 'p', { className: 'bwpr-rule__summary' }, ruleSummary( rule, schema ) )
									),
									h(
										'div',
										{ className: 'bwpr-rule__actions', role: 'toolbar', 'aria-label': __( 'Rule actions', 'beziworld-payment-rules-for-woocommerce' ) },
										h( IconButton, {
											icon: 'up',
											iconOnly: true,
											label: __( 'Move up', 'beziworld-payment-rules-for-woocommerce' ),
											className: 'bw-btn--ghost',
											disabled: index === 0,
											onClick: function () {
												move( index, -1 );
											},
										} ),
										h( IconButton, {
											icon: 'down',
											iconOnly: true,
											label: __( 'Move down', 'beziworld-payment-rules-for-woocommerce' ),
											className: 'bw-btn--ghost',
											disabled: index === rules.length - 1,
											onClick: function () {
												move( index, 1 );
											},
										} ),
										h( IconButton, {
											icon: isOpen ? 'close' : 'edit',
											label: isOpen ? __( 'Close', 'beziworld-payment-rules-for-woocommerce' ) : __( 'Edit', 'beziworld-payment-rules-for-woocommerce' ),
											expanded: isOpen,
											onClick: function () {
												setOpen( isOpen ? null : rule._key );
											},
										} ),
										h( IconButton, {
											icon: 'copy',
											label: __( 'Duplicate', 'beziworld-payment-rules-for-woocommerce' ),
											onClick: function () {
												var copy = clone( rule );
												copy._key = nextKey();
												copy.id = '';
												copy.name = sprintf( /* translators: %s: rule name. */ __( '%s (copy)', 'beziworld-payment-rules-for-woocommerce' ), rule.name || __( 'Untitled rule', 'beziworld-payment-rules-for-woocommerce' ) );
												var list = rules.slice();
												list.splice( index + 1, 0, copy );
												update( list );
											},
										} ),
										confirmKey === rule._key
											? h(
													'span',
													{ className: 'bwpr-confirm', role: 'group', 'aria-label': __( 'Delete this rule?', 'beziworld-payment-rules-for-woocommerce' ) },
													h(
														'button',
														{
															type: 'button',
															className: 'bw-btn bw-btn--danger bw-btn--sm',
															onClick: function () {
																update(
																	rules.filter( function ( item ) {
																		return item._key !== rule._key;
																	} )
																);
																setConfirm( null );
															},
														},
														__( 'Yes, delete', 'beziworld-payment-rules-for-woocommerce' )
													),
													h(
														'button',
														{
															type: 'button',
															className: 'bw-btn bw-btn--ghost bw-btn--sm',
															onClick: function () {
																setConfirm( null );
															},
														},
														__( 'Cancel', 'beziworld-payment-rules-for-woocommerce' )
													)
											  )
											: h( IconButton, {
													icon: 'trash',
													label: __( 'Delete', 'beziworld-payment-rules-for-woocommerce' ),
													className: 'bw-btn--danger',
													onClick: function () {
														setConfirm( rule._key );
													},
											  } )
									)
								),
								isOpen
									? h( RuleEditor, {
											schema: schema,
											rule: rule,
											onChange: function ( next ) {
												replace( rule._key, next );
											},
									  } )
									: null
							);
						} )
				  )
				: h(
						'div',
						{ className: 'bw-empty' },
						h( 'p', { className: 'bw-empty__title' }, __( 'No rules yet', 'beziworld-payment-rules-for-woocommerce' ) ),
						h(
							'p',
							null,
							__( 'Start with the quick matrix, or add a rule for limits, countries, fees and discounts.', 'beziworld-payment-rules-for-woocommerce' )
						)
				  )
		);
	}

	/* ------------------------------------------------------------------ */
	/* Surcharge restriction                                               */
	/* ------------------------------------------------------------------ */

	function RestrictionTab( props ) {
		var schema = props.schema;
		var _s = useState( clone( props.settings ) );
		var settings = _s[ 0 ];
		var setSettings = _s[ 1 ];
		var _busy = useState( false );
		var busy = _busy[ 0 ];
		var setBusy = _busy[ 1 ];
		var types = typeLabels();

		function set( key, value ) {
			var copy = clone( settings );
			copy[ key ] = value;
			setSettings( copy );
		}

		function setType( gateway, type ) {
			var map = Object.assign( {}, settings.gateway_types || {} );
			if ( type ) {
				map[ gateway ] = type;
			} else {
				delete map[ gateway ];
			}
			set( 'gateway_types', map );
		}

		function setCap( gateway, value ) {
			var map = Object.assign( {}, settings.fee_caps || {} );
			if ( value === '' ) {
				delete map[ gateway ];
			} else {
				map[ gateway ] = value;
			}
			set( 'fee_caps', map );
		}

		function save() {
			setBusy( true );
			props
				.saveSettings( settings )
				.then( function ( saved ) {
					setSettings( clone( saved ) );
				} )
				.finally( function () {
					setBusy( false );
				} );
		}

		return h(
			'div',
			{ className: 'bw-card' },
			h(
				'div',
				{ className: 'bw-card__head' },
				h(
					'div',
					null,
					h( 'span', { className: 'bw-eyebrow' }, __( 'Surcharge restriction', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( 'h2', { className: 'bw-card__title' }, __( 'Fees for consumers by payment type', 'beziworld-payment-rules-for-woocommerce' ) ),
					h(
						'p',
						{ className: 'bw-card__lead' },
						__( 'In many countries a shop may not charge consumers extra for paying by card or bank transfer. When this mode is on, positive fees for restricted payment types are not charged to consumers. Discounts are always allowed, and business customers who provide a VAT or tax number are not restricted.', 'beziworld-payment-rules-for-woocommerce' )
					)
				),
				h( SaveBar, { onSave: save, busy: busy, disabled: busy, label: __( 'Save', 'beziworld-payment-rules-for-woocommerce' ) } )
			),
			h(
				'div',
				{ className: 'bw-notice bw-notice--warn' },
				h(
					'div',
					{ className: 'bw-notice__body' },
					h(
						'p',
						null,
						__( 'This setting helps you apply rules you have chosen. It is not legal advice: check which surcharge rules apply to your shop and its customers.', 'beziworld-payment-rules-for-woocommerce' )
					)
				)
			),
			h( Switch, {
				checked: settings.restriction_enabled,
				label: __( 'Restrict surcharges for consumers', 'beziworld-payment-rules-for-woocommerce' ),
				onChange: function ( v ) {
					set( 'restriction_enabled', v );
				},
			} ),
			h( 'h3', { className: 'bwpr-section-title' }, __( 'Restricted payment types', 'beziworld-payment-rules-for-woocommerce' ) ),
			h( CheckList, {
				label: __( 'Restricted payment types', 'beziworld-payment-rules-for-woocommerce' ),
				options: ( schema.gateway_types || [] ).map( function ( type ) {
					return { value: type, label: types[ type ] || type };
				} ),
				selected: settings.restricted_types || [],
				onChange: function ( v ) {
					set( 'restricted_types', v );
				},
			} ),
			h( 'h3', { className: 'bwpr-section-title' }, __( 'Payment method types', 'beziworld-payment-rules-for-woocommerce' ) ),
			h(
				'p',
				{ className: 'bw-field__hint' },
				__( 'A payment method without a type is treated as restricted, so a new payment method never starts charging consumers by accident.', 'beziworld-payment-rules-for-woocommerce' )
			),
			h(
				'div',
				{ className: 'bw-table-wrap' },
				h(
					'table',
					{ className: 'bw-table' },
					h(
						'thead',
						null,
						h(
							'tr',
							null,
							h( 'th', { scope: 'col' }, __( 'Payment method', 'beziworld-payment-rules-for-woocommerce' ) ),
							h( 'th', { scope: 'col' }, __( 'Type', 'beziworld-payment-rules-for-woocommerce' ) ),
							h( 'th', { scope: 'col' }, __( 'Maximum fee (optional)', 'beziworld-payment-rules-for-woocommerce' ) )
						)
					),
					h(
						'tbody',
						null,
						( schema.gateways || [] ).map( function ( gateway ) {
							var stored = ( settings.gateway_types || {} )[ gateway.id ] || '';
							return h(
								'tr',
								{ key: gateway.id },
								h(
									'th',
									{ scope: 'row' },
									h( 'strong', null, gateway.title ),
									' ',
									h( 'span', { className: 'bw-mono' }, gateway.id ),
									gateway.enabled ? null : h( 'span', { className: 'bw-badge', style: { marginLeft: '8px' } }, __( 'disabled', 'beziworld-payment-rules-for-woocommerce' ) )
								),
								h(
									'td',
									null,
									h( Select, {
										id: 'bwpr-type-' + gateway.id,
										value: stored,
										onChange: function ( v ) {
											setType( gateway.id, v );
										},
										options: [
											{
												value: '',
												label: gateway.guessed
													? sprintf( /* translators: %s: detected payment type. */ __( 'Detected: %s', 'beziworld-payment-rules-for-woocommerce' ), types[ gateway.guessed ] || gateway.guessed )
													: __( 'Not set (restricted)', 'beziworld-payment-rules-for-woocommerce' ),
											},
										].concat(
											( schema.gateway_types || [] ).map( function ( type ) {
												return { value: type, label: types[ type ] || type };
											} )
										),
									} )
								),
								h(
									'td',
									null,
									h( TextInput, {
										id: 'bwpr-cap-' + gateway.id,
										numeric: true,
										value: ( settings.fee_caps || {} )[ gateway.id ] || '',
										onChange: function ( v ) {
											setCap( gateway.id, v );
										},
									} )
								)
							);
						} )
					)
				)
			),
			h( 'h3', { className: 'bwpr-section-title' }, __( 'Business customer fields', 'beziworld-payment-rules-for-woocommerce' ) ),
			h(
				Field,
				{
					id: 'bwpr-vat-fields',
					label: __( 'Checkout fields with a VAT or tax number, one per line', 'beziworld-payment-rules-for-woocommerce' ),
					hint: __( 'A customer counts as a business only when one of these fields holds a number. Block checkout fields use their full id, for example namespace/vat-number.', 'beziworld-payment-rules-for-woocommerce' ),
				},
				h( 'textarea', {
					id: 'bwpr-vat-fields',
					className: 'bw-textarea',
					value: ( settings.vat_fields || [] ).join( '\n' ),
					onChange: function ( event ) {
						set(
							'vat_fields',
							event.target.value.split( /\r?\n/ ).map( function ( line ) {
								return line.trim();
							} )
						);
					},
				} )
			),
			h(
				'div',
				{ className: 'bw-field' },
				h( Switch, {
					checked: settings.validate_vat,
					label: __( 'Accept only correctly built numbers', 'beziworld-payment-rules-for-woocommerce' ),
					onChange: function ( v ) {
						set( 'validate_vat', v );
					},
				} ),
				h(
					'p',
					{ className: 'bw-field__hint' },
					__( 'Checks the control digit of a Polish NIP and the structure of EU VAT numbers, so a consumer who types anything into the field is not charged a restricted fee. The number is not looked up in any register.', 'beziworld-payment-rules-for-woocommerce' )
				)
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Settings                                                            */
	/* ------------------------------------------------------------------ */

	function SettingsTab( props ) {
		var schema = props.schema;
		var _s = useState( clone( props.settings ) );
		var settings = _s[ 0 ];
		var setSettings = _s[ 1 ];
		var _busy = useState( false );
		var busy = _busy[ 0 ];
		var setBusy = _busy[ 1 ];

		function set( key, value ) {
			var copy = clone( settings );
			copy[ key ] = value;
			setSettings( copy );
		}

		function save() {
			setBusy( true );
			props
				.saveSettings( settings )
				.then( function ( saved ) {
					setSettings( clone( saved ) );
				} )
				.finally( function () {
					setBusy( false );
				} );
		}

		var gateways = [ { value: '', label: __( 'No fallback', 'beziworld-payment-rules-for-woocommerce' ) } ].concat(
			( schema.gateways || [] )
				.filter( function ( g ) {
					return g.enabled;
				} )
				.map( function ( g ) {
					return { value: g.id, label: g.title };
				} )
		);

		return h(
			'div',
			{ className: 'bw-card' },
			h(
				'div',
				{ className: 'bw-card__head' },
				h(
					'div',
					null,
					h( 'span', { className: 'bw-eyebrow' }, __( 'Settings', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( 'h2', { className: 'bw-card__title' }, __( 'Safety net and display', 'beziworld-payment-rules-for-woocommerce' ) )
				),
				h( SaveBar, { onSave: save, busy: busy, disabled: busy, label: __( 'Save', 'beziworld-payment-rules-for-woocommerce' ) } )
			),
			h(
				'div',
				{ className: 'bw-grid' },
				h(
					Field,
					{
						id: 'bwpr-fallback',
						label: __( 'Fallback payment method', 'beziworld-payment-rules-for-woocommerce' ),
						hint: __( 'Offered when the rules would leave the customer without any payment method. It must be available for the order in WooCommerce.', 'beziworld-payment-rules-for-woocommerce' ),
					},
					h( Select, {
						id: 'bwpr-fallback',
						value: settings.fallback_gateway || '',
						onChange: function ( v ) {
							set( 'fallback_gateway', v );
						},
						options: gateways,
					} )
				),
				h(
					'div',
					{ className: 'bw-field' },
					h( 'span', { className: 'bw-field__label' }, __( 'Fallback and hide rules', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( Switch, {
						checked: settings.fallback_overrides_deny,
						label: __( 'Use the fallback even if a rule hides it', 'beziworld-payment-rules-for-woocommerce' ),
						onChange: function ( v ) {
							set( 'fallback_overrides_deny', v );
						},
					} )
				),
				h(
					Field,
					{
						id: 'bwpr-no-methods',
						label: __( 'Message when no payment method is available', 'beziworld-payment-rules-for-woocommerce' ),
						hint: __( 'Leave empty to keep the WooCommerce message.', 'beziworld-payment-rules-for-woocommerce' ),
					},
					h( TextInput, {
						id: 'bwpr-no-methods',
						maxLength: 300,
						value: settings.no_methods_message,
						onChange: function ( v ) {
							set( 'no_methods_message', v );
						},
					} )
				)
			),
			h( 'h3', { className: 'bwpr-section-title' }, __( 'Reasons for the customer', 'beziworld-payment-rules-for-woocommerce' ) ),
			h(
				'div',
				{ className: 'bw-grid' },
				h(
					'div',
					{ className: 'bw-field' },
					h( 'span', { className: 'bw-field__label' }, __( 'Unavailable payment methods', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( Switch, {
						checked: settings.show_unavailable,
						label: __( 'Show unavailable payment methods with the reason', 'beziworld-payment-rules-for-woocommerce' ),
						onChange: function ( v ) {
							set( 'show_unavailable', v );
						},
					} )
				),
				h(
					Field,
					{
						id: 'bwpr-unavailable-title',
						label: __( 'Heading of the list', 'beziworld-payment-rules-for-woocommerce' ),
						hint: __( 'The classic checkout uses the template checkout/unavailable-methods.php, which your theme can override.', 'beziworld-payment-rules-for-woocommerce' ),
					},
					h( TextInput, {
						id: 'bwpr-unavailable-title',
						maxLength: 120,
						value: settings.unavailable_title,
						placeholder: __( 'Not available for this order', 'beziworld-payment-rules-for-woocommerce' ),
						onChange: function ( v ) {
							set( 'unavailable_title', v );
						},
					} )
				)
			),
			h( 'h3', { className: 'bwpr-section-title' }, __( 'Checkout display', 'beziworld-payment-rules-for-woocommerce' ) ),
		h(
			'div',
			{ className: 'bw-grid' },
			h(
				'div',
				{ className: 'bw-field' },
				h( 'span', { className: 'bw-field__label', title: __( 'Fee next to the method name', 'beziworld-payment-rules-for-woocommerce' ) }, __( 'Fee next to the method name', 'beziworld-payment-rules-for-woocommerce' ) ),
				h( Switch, {
					checked: settings.show_fee_in_title,
					label: __( 'Show the fee or discount of every payment method before it is chosen', 'beziworld-payment-rules-for-woocommerce' ),
					onChange: function ( v ) {
						set( 'show_fee_in_title', v );
					},
				} )
			),
			h(
				'div',
				{ className: 'bw-field' },
				h( 'span', { className: 'bw-field__label' }, __( 'Notes in the checkout block', 'beziworld-payment-rules-for-woocommerce' ) ),
				h( Switch, {
					checked: settings.show_block_notes,
					label: __( 'Show badges, fees, texts and reasons below the list of payment methods', 'beziworld-payment-rules-for-woocommerce' ),
					onChange: function ( v ) {
						set( 'show_block_notes', v );
					},
				} )
			),
			h(
				Field,
				{
					id: 'bwpr-express-names',
					label: __( 'Express buttons in the checkout block', 'beziworld-payment-rules-for-woocommerce' ),
					hint: __( 'One per line: client name=payment method id, for example googlepay=stripe. Express buttons follow the rules of that payment method and never get a fee.', 'beziworld-payment-rules-for-woocommerce' ),
				},
				h( 'textarea', {
					id: 'bwpr-express-names',
					className: 'bw-input bwpr-textarea',
					rows: 3,
					value: Object.keys( settings.express_names || {} )
						.map( function ( key ) {
							return key + '=' + settings.express_names[ key ];
						} )
						.join( '\n' ),
					onChange: function ( event ) {
						var map = {};
						event.target.value.split( '\n' ).forEach( function ( line ) {
							var parts = line.split( '=' );
							if ( parts.length === 2 && parts[ 0 ].trim() && parts[ 1 ].trim() ) {
								map[ parts[ 0 ].trim() ] = parts[ 1 ].trim();
							}
						} );
						set( 'express_names', map );
					},
				} )
			)
		),
		h( 'h3', { className: 'bwpr-section-title' }, __( 'Maintenance', 'beziworld-payment-rules-for-woocommerce' ) ),
			h(
				'div',
				{ className: 'bw-grid' },
				h( Switch, {
					checked: settings.debug,
					label: __( 'Write every decision to the WooCommerce log (source: beziworld-payment-rules)', 'beziworld-payment-rules-for-woocommerce' ),
					onChange: function ( v ) {
						set( 'debug', v );
					},
				} ),
				h( Switch, {
					checked: settings.keep_data,
					label: __( 'Keep rules and settings when the plugin is deleted', 'beziworld-payment-rules-for-woocommerce' ),
					onChange: function ( v ) {
						set( 'keep_data', v );
					},
				} )
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Preview                                                             */
	/* ------------------------------------------------------------------ */

	function traceText( entry, schema, names ) {
		var rule = entry.rule ? names[ entry.rule ] || entry.rule : '';
		var gateway = entry.gateway ? gatewayTitle( schema, entry.gateway ) : '';
		switch ( entry.code ) {
			case 'matched':
				/* translators: %s: rule name. */
				return sprintf( __( 'Rule "%s" matched.', 'beziworld-payment-rules-for-woocommerce' ), rule );
			case 'stopped':
				/* translators: %s: rule name. */
				return sprintf( __( 'Rule "%s" stopped further rules.', 'beziworld-payment-rules-for-woocommerce' ), rule );
			case 'removed_hide':
				/* translators: 1: payment method, 2: rule name. */
				return sprintf( __( '%1$s hidden by "%2$s".', 'beziworld-payment-rules-for-woocommerce' ), gateway, rule );
			case 'removed_show_only':
				/* translators: 1: payment method, 2: rule name. */
				return sprintf( __( '%1$s not in the "show only" list of "%2$s".', 'beziworld-payment-rules-for-woocommerce' ), gateway, rule );
			case 'removed_disable':
				/* translators: 1: payment method, 2: rule name. */
				return sprintf( __( '%1$s shown as unavailable by "%2$s".', 'beziworld-payment-rules-for-woocommerce' ), gateway, rule );
			case 'removed_limit':
				/* translators: 1: payment method, 2: rule name. */
				return sprintf( __( '%1$s outside the amount limit of "%2$s".', 'beziworld-payment-rules-for-woocommerce' ), gateway, rule );
			case 'fallback':
				/* translators: %s: payment method. */
				return sprintf( __( 'No method was left, so the fallback %s is offered.', 'beziworld-payment-rules-for-woocommerce' ), gateway );
			case 'none_available':
				return __( 'No payment method is left for this order.', 'beziworld-payment-rules-for-woocommerce' );
			case 'fee':
				/* translators: 1: amount, 2: payment method, 3: rule name. */
				return sprintf( __( 'Fee %1$s for %2$s from "%3$s".', 'beziworld-payment-rules-for-woocommerce' ), money( entry.amount, schema ), gateway, rule );
			case 'fee_restricted_type':
				/* translators: 1: payment method, 2: rule name. */
				return sprintf( __( 'Fee for %1$s from "%2$s" not charged: restricted payment type for consumers.', 'beziworld-payment-rules-for-woocommerce' ), gateway, rule );
			case 'fee_unclassified':
				/* translators: 1: payment method, 2: rule name. */
				return sprintf( __( 'Fee for %1$s from "%2$s" not charged: the payment method has no type.', 'beziworld-payment-rules-for-woocommerce' ), gateway, rule );
			case 'fee_capped':
				/* translators: 1: payment method, 2: rule name. */
				return sprintf( __( 'Fee for %1$s from "%2$s" reduced to the maximum fee.', 'beziworld-payment-rules-for-woocommerce' ), gateway, rule );
			case 'express_no_fee':
				return __( 'Express payments never get a fee.', 'beziworld-payment-rules-for-woocommerce' );
			default:
				return entry.code;
		}
	}

	function PreviewTab( props ) {
		var schema = props.schema;
		var enabled = ( schema.gateways || [] ).filter( function ( g ) {
			return g.enabled;
		} );
		var _form = useState( {
			billing_country: schema.base_country || '',
			shipping_country: schema.base_country || '',
			shipping_rate: '',
			zone_id: '',
			cart_total: '100',
			shipping_total: '0',
			quantity: '1',
			weight: '',
			products: [],
			coupons: [],
			roles: [ 'guest' ],
			order_count: '',
			language: '',
			gateway: enabled.length ? enabled[ 0 ].id : '',
			is_business: false,
			is_express: false,
			logged_in: false,
			needs_shipping: true,
		} );
		var form = _form[ 0 ];
		var setForm = _form[ 1 ];
		var _result = useState( null );
		var result = _result[ 0 ];
		var setResult = _result[ 1 ];
		var _busy = useState( false );
		var busy = _busy[ 0 ];
		var setBusy = _busy[ 1 ];

		function set( key, value ) {
			var copy = Object.assign( {}, form );
			copy[ key ] = value;
			setForm( copy );
		}

		function run() {
			setBusy( true );
			var basket = applyFilters( 'previewBasket', Object.assign( {}, form, { zone_id: form.zone_id } ), form );
			api( '/preview', { method: 'POST', data: { basket: basket } } )
				.then( function ( response ) {
					setResult( response );
				} )
				.catch( function ( error ) {
					props.notify( { type: 'error', text: errorText( error ) } );
				} )
				.finally( function () {
					setBusy( false );
				} );
		}

		var countries = [ { value: '', label: __( 'Unknown', 'beziworld-payment-rules-for-woocommerce' ) } ].concat(
			Object.keys( schema.countries || {} ).map( function ( code ) {
				return { value: code, label: schema.countries[ code ] };
			} )
		);
		var rates = [ { value: '', label: __( 'Not chosen yet', 'beziworld-payment-rules-for-woocommerce' ) } ].concat(
			( schema.shipping_methods || [] ).map( function ( m ) {
				return { value: m.id, label: shippingTitle( schema, m.id ) };
			} ),
			( schema.shipping_rates || [] ).map( function ( r ) {
				return { value: r.id, label: r.title + ' (' + r.zone + ')' };
			} )
		);
		var zones = [ { value: '', label: __( 'Unknown', 'beziworld-payment-rules-for-woocommerce' ) } ].concat(
			( schema.zones || [] ).map( function ( z ) {
				return { value: String( z.id ), label: z.name };
			} )
		);

		var outcome = result ? result.result : null;
		var names = result ? result.rule_names || {} : {};

		function input( key, label, numeric ) {
			return h(
				Field,
				{ id: 'bwpr-p-' + key, label: label },
				h( TextInput, {
					id: 'bwpr-p-' + key,
					numeric: !! numeric,
					value: form[ key ],
					onChange: function ( v ) {
						set( key, v );
					},
				} )
			);
		}

		function select( key, label, options ) {
			return h(
				Field,
				{ id: 'bwpr-p-' + key, label: label },
				h( Select, {
					id: 'bwpr-p-' + key,
					value: form[ key ],
					options: options,
					onChange: function ( v ) {
						set( key, v );
					},
				} )
			);
		}

		var languages = Object.keys( schema.languages || {} );

		return h(
			'div',
			{ className: 'bw-card' },
			h(
				'div',
				{ className: 'bw-card__head' },
				h(
					'div',
					null,
					h( 'span', { className: 'bw-eyebrow' }, __( 'Simulator', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( 'h2', { className: 'bw-card__title' }, __( 'What would the customer see?', 'beziworld-payment-rules-for-woocommerce' ) ),
					h(
						'p',
						{ className: 'bw-card__lead' },
						__( 'Describe an order and see which payment methods remain, which fees apply and which rule decided. The simulator uses the saved configuration.', 'beziworld-payment-rules-for-woocommerce' )
					)
				),
				h(
					'button',
					{ type: 'button', className: 'bw-btn bw-btn--primary', onClick: run, disabled: busy },
					busy ? __( 'Checking...', 'beziworld-payment-rules-for-woocommerce' ) : __( 'Run simulation', 'beziworld-payment-rules-for-woocommerce' )
				)
			),
			h( 'h3', { className: 'bwpr-section-title' }, __( 'Delivery', 'beziworld-payment-rules-for-woocommerce' ) ),
			h(
				'div',
				{ className: 'bw-grid' },
				select( 'billing_country', __( 'Billing country', 'beziworld-payment-rules-for-woocommerce' ), countries ),
				select( 'shipping_country', __( 'Shipping country', 'beziworld-payment-rules-for-woocommerce' ), countries ),
				select( 'shipping_rate', __( 'Shipping method', 'beziworld-payment-rules-for-woocommerce' ), rates ),
				select( 'zone_id', __( 'Shipping zone', 'beziworld-payment-rules-for-woocommerce' ), zones ),
				input( 'shipping_total', __( 'Shipping cost', 'beziworld-payment-rules-for-woocommerce' ), true ),
				h(
					'div',
					{ className: 'bw-field' },
					h( 'span', { className: 'bw-field__label' }, __( 'Shipping', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( Switch, {
						checked: form.needs_shipping,
						label: __( 'Order needs shipping', 'beziworld-payment-rules-for-woocommerce' ),
						onChange: function ( v ) {
							set( 'needs_shipping', v );
						},
					} )
				)
			),
			h( 'h3', { className: 'bwpr-section-title' }, __( 'Cart', 'beziworld-payment-rules-for-woocommerce' ) ),
			h(
				'div',
				{ className: 'bw-grid' },
				input( 'cart_total', __( 'Products total', 'beziworld-payment-rules-for-woocommerce' ), true ),
				input( 'quantity', __( 'Quantity of each product', 'beziworld-payment-rules-for-woocommerce' ), true ),
				/* translators: %s: weight unit. */
				input( 'weight', sprintf( __( 'Weight (%s)', 'beziworld-payment-rules-for-woocommerce' ), schema.weight_unit || '' ), true ),
				h(
					'div',
					{ className: 'bw-field' },
					h( 'span', { className: 'bw-field__label' }, __( 'Products', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( ProductPicker, {
						id: 'bwpr-p-products',
						value: form.products,
						onChange: function ( v ) {
							set( 'products', v );
						},
					} )
				),
				h(
					'div',
					{ className: 'bw-field' },
					h( 'span', { className: 'bw-field__label' }, __( 'Coupons', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( TokenInput, {
						id: 'bwpr-p-coupons',
						value: form.coupons,
						placeholder: __( 'Coupon code', 'beziworld-payment-rules-for-woocommerce' ),
						onChange: function ( v ) {
							set( 'coupons', v );
						},
					} )
				)
			),
			h( 'h3', { className: 'bwpr-section-title' }, __( 'Customer and payment', 'beziworld-payment-rules-for-woocommerce' ) ),
			h(
				'div',
				{ className: 'bw-grid' },
				select(
					'gateway',
					__( 'Chosen payment method', 'beziworld-payment-rules-for-woocommerce' ),
					[ { value: '', label: __( 'Not chosen yet', 'beziworld-payment-rules-for-woocommerce' ) } ].concat(
						enabled.map( function ( g ) {
							return { value: g.id, label: g.title };
						} )
					)
				),
				input( 'order_count', __( 'Previous orders', 'beziworld-payment-rules-for-woocommerce' ), true ),
				languages.length
					? select(
							'language',
							__( 'Language', 'beziworld-payment-rules-for-woocommerce' ),
							[ { value: '', label: __( 'Unknown', 'beziworld-payment-rules-for-woocommerce' ) } ].concat( mapOptions( schema.languages ) )
					  )
					: null,
				h(
					'div',
					{ className: 'bw-field' },
					h( 'span', { className: 'bw-field__label' }, __( 'Customer role', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( CheckList, {
						label: __( 'Customer role', 'beziworld-payment-rules-for-woocommerce' ),
						options: mapOptions( schema.roles ),
						selected: form.roles,
						onChange: function ( v ) {
							set( 'roles', v );
						},
					} )
				),
				h(
					'div',
					{ className: 'bw-field' },
					h( 'span', { className: 'bw-field__label' }, __( 'Customer', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( Switch, {
						checked: form.logged_in,
						label: __( 'Logged in', 'beziworld-payment-rules-for-woocommerce' ),
						onChange: function ( v ) {
							set( 'logged_in', v );
						},
					} ),
					h( Switch, {
						checked: form.is_business,
						label: __( 'Business with a VAT number', 'beziworld-payment-rules-for-woocommerce' ),
						onChange: function ( v ) {
							set( 'is_business', v );
						},
					} ),
					h( Switch, {
						checked: form.is_express,
						label: __( 'Express payment button', 'beziworld-payment-rules-for-woocommerce' ),
						onChange: function ( v ) {
							set( 'is_express', v );
						},
					} )
				)
			),
			outcome
				? h(
						'div',
						{ className: 'bwpr-preview', 'aria-live': 'polite' },
						h( 'h3', { className: 'bwpr-section-title' }, __( 'Payment methods offered', 'beziworld-payment-rules-for-woocommerce' ) ),
						h(
							'div',
							{ className: 'bwpr-chips' },
							outcome.allowed.length
								? outcome.allowed.map( function ( id ) {
										return h(
											'span',
											{ key: id, className: 'bw-badge bw-badge--ok' },
											( outcome.titles && outcome.titles[ id ] ) || gatewayTitle( schema, id ),
											outcome.badges && outcome.badges[ id ] ? ' [' + outcome.badges[ id ] + ']' : '',
											outcome['default'] === id ? ' ' + __( '(preselected)', 'beziworld-payment-rules-for-woocommerce' ) : '',
											outcome.fallback === id ? ' ' + __( '(fallback)', 'beziworld-payment-rules-for-woocommerce' ) : ''
										);
								  } )
								: h( 'span', { className: 'bw-badge bw-badge--danger' }, __( 'None', 'beziworld-payment-rules-for-woocommerce' ) )
						),
						Object.keys( outcome.removed || {} ).length
							? h(
									Fragment,
									null,
									h( 'h3', { className: 'bwpr-section-title' }, __( 'Hidden or unavailable', 'beziworld-payment-rules-for-woocommerce' ) ),
									h(
										'div',
										{ className: 'bwpr-chips' },
										Object.keys( outcome.removed ).map( function ( id ) {
											return h(
												'span',
												{ key: id, className: 'bw-badge bw-badge--warn' },
												gatewayTitle( schema, id ) + ': ' + ( names[ outcome.removed[ id ].rule ] || outcome.removed[ id ].rule )
											);
										} )
									)
							  )
							: null,
						h( 'h3', { className: 'bwpr-section-title' }, __( 'Fees and discounts', 'beziworld-payment-rules-for-woocommerce' ) ),
						outcome.fees.length
							? h(
									'ul',
									{ className: 'bwpr-list' },
									outcome.fees.map( function ( fee, index ) {
										return h( 'li', { key: index }, fee.label + ': ' + money( fee.amount, schema ) );
									} )
							  )
							: h(
									'p',
									{ className: 'bw-field__hint' },
									form.gateway ? __( 'No fee for the chosen payment method.', 'beziworld-payment-rules-for-woocommerce' ) : __( 'Fees apply only after the customer chooses a payment method.', 'beziworld-payment-rules-for-woocommerce' )
							  ),
						h( 'h3', { className: 'bwpr-section-title' }, __( 'How the decision was made', 'beziworld-payment-rules-for-woocommerce' ) ),
						h(
							'ol',
							{ className: 'bwpr-list bwpr-trace' },
							( outcome.trace || [] ).length
								? outcome.trace.map( function ( entry, index ) {
										return h( 'li', { key: index }, traceText( entry, schema, names ) );
								  } )
								: h( 'li', null, __( 'No rule matched this order.', 'beziworld-payment-rules-for-woocommerce' ) )
						)
				  )
				: null
		);
	}

	/* ------------------------------------------------------------------ */
	/* Report                                                              */
	/* ------------------------------------------------------------------ */

	function ReportTab( props ) {
		var schema = props.schema;
		var _days = useState( '30' );
		var days = _days[ 0 ];
		var setDays = _days[ 1 ];
		var _data = useState( null );
		var data = _data[ 0 ];
		var setData = _data[ 1 ];

		useEffect(
			function () {
				setData( null );
				api( '/report?days=' + encodeURIComponent( days ) )
					.then( setData )
					.catch( function ( error ) {
						props.notify( { type: 'error', text: errorText( error ) } );
					} );
			},
			[ days ]
		);

		var gateways = data ? Object.keys( data.gateways || {} ) : [];
		var rules = data ? Object.keys( data.rules || {} ) : [];

		return h(
			'div',
			{ className: 'bw-card' },
			h(
				'div',
				{ className: 'bw-card__head' },
				h(
					'div',
					null,
					h( 'span', { className: 'bw-eyebrow' }, __( 'Report', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( 'h2', { className: 'bw-card__title' }, __( 'Payment methods in placed orders', 'beziworld-payment-rules-for-woocommerce' ) ),
					h(
						'p',
						{ className: 'bw-card__lead' },
						__( 'Counted when an order is placed, in the store currency. Orders placed before the plugin was installed are not included.', 'beziworld-payment-rules-for-woocommerce' )
					)
				),
				h( Select, {
					id: 'bwpr-report-days',
					value: days,
					onChange: setDays,
					options: [
						{ value: '7', label: __( 'Last 7 days', 'beziworld-payment-rules-for-woocommerce' ) },
						{ value: '30', label: __( 'Last 30 days', 'beziworld-payment-rules-for-woocommerce' ) },
						{ value: '90', label: __( 'Last 90 days', 'beziworld-payment-rules-for-woocommerce' ) },
						{ value: '365', label: __( 'Last 365 days', 'beziworld-payment-rules-for-woocommerce' ) },
					],
				} )
			),
			! data
				? h( 'p', { className: 'bw-loading' }, __( 'Loading...', 'beziworld-payment-rules-for-woocommerce' ) )
				: ! gateways.length
				? h(
						'div',
						{ className: 'bw-empty' },
						h( 'p', { className: 'bw-empty__title' }, __( 'No orders in this period', 'beziworld-payment-rules-for-woocommerce' ) )
				  )
				: h(
						Fragment,
						null,
						h(
							'table',
							{ className: 'bw-table bwpr-report-table' },
							h(
								'thead',
								null,
								h(
									'tr',
									null,
									h( 'th', { scope: 'col' }, __( 'Payment method', 'beziworld-payment-rules-for-woocommerce' ) ),
									h( 'th', { scope: 'col' }, __( 'Orders', 'beziworld-payment-rules-for-woocommerce' ) ),
									h( 'th', { scope: 'col' }, __( 'Share', 'beziworld-payment-rules-for-woocommerce' ) ),
									h( 'th', { scope: 'col' }, __( 'Revenue', 'beziworld-payment-rules-for-woocommerce' ) ),
									h( 'th', { scope: 'col' }, __( 'Fees and discounts', 'beziworld-payment-rules-for-woocommerce' ) )
								)
							),
							h(
								'tbody',
								null,
								gateways.map( function ( id ) {
									var row = data.gateways[ id ];
									var share = data.orders ? Math.round( ( row.orders / data.orders ) * 100 ) : 0;
									return h(
										'tr',
										{ key: id },
										h( 'td', null, id ? gatewayTitle( schema, id ) : __( 'No payment needed', 'beziworld-payment-rules-for-woocommerce' ) ),
										h( 'td', null, String( row.orders ) ),
										h( 'td', null, h( 'span', { className: 'bwpr-bar', style: { '--bwpr-bar': share + '%' } }, share + '%' ) ),
										h( 'td', null, money( row.revenue, schema ) ),
										h( 'td', null, money( row.fees, schema ) )
									);
								} )
							)
						),
						rules.length
							? h(
									Fragment,
									null,
									h( 'h3', { className: 'bwpr-section-title' }, __( 'Rules matched in placed orders', 'beziworld-payment-rules-for-woocommerce' ) ),
									h(
										'ul',
										{ className: 'bwpr-list' },
										rules.map( function ( id ) {
											return h( 'li', { key: id }, ( data.rule_names[ id ] || id ) + ': ' + data.rules[ id ] );
										} )
									)
							  )
							: null
				  )
		);
	}

	/* ------------------------------------------------------------------ */
	/* Tools                                                               */
	/* ------------------------------------------------------------------ */

	function ToolsTab( props ) {
		var _issues = useState( null );
		var issues = _issues[ 0 ];
		var setIssues = _issues[ 1 ];
		var _busy = useState( false );
		var busy = _busy[ 0 ];
		var setBusy = _busy[ 1 ];

		function check() {
			setIssues( null );
			api( '/diagnostics' )
				.then( setIssues )
				.catch( function ( error ) {
					props.notify( { type: 'error', text: errorText( error ) } );
				} );
		}

		useEffect( check, [] );

		function download() {
			api( '/export' )
				.then( function ( data ) {
					var blob = new window.Blob( [ JSON.stringify( data, null, 2 ) ], { type: 'application/json' } );
					var url = window.URL.createObjectURL( blob );
					var link = document.createElement( 'a' );
					link.href = url;
					link.download = 'payment-rules-' + new Date().toISOString().slice( 0, 10 ) + '.json';
					document.body.appendChild( link );
					link.click();
					document.body.removeChild( link );
					window.URL.revokeObjectURL( url );
				} )
				.catch( function ( error ) {
					props.notify( { type: 'error', text: errorText( error ) } );
				} );
		}

		function upload( event ) {
			var file = event.target.files && event.target.files[ 0 ];
			event.target.value = '';
			if ( ! file ) {
				return;
			}
			var reader = new window.FileReader();
			reader.onload = function () {
				var data;
				try {
					data = JSON.parse( String( reader.result ) );
				} catch ( e ) {
					props.notify( { type: 'error', text: __( 'The file is not valid JSON.', 'beziworld-payment-rules-for-woocommerce' ) } );
					return;
				}
				setBusy( true );
				api( '/import', { method: 'POST', data: { data: data, revision: props.revision } } )
					.then( function ( response ) {
						props.onImported();
						props.notify(
							response.warnings && response.warnings.length
								? { type: 'warn', text: __( 'Imported with corrections:', 'beziworld-payment-rules-for-woocommerce' ), items: response.warnings }
								: { type: 'success', text: __( 'Configuration imported.', 'beziworld-payment-rules-for-woocommerce' ) }
						);
						check();
					} )
					.catch( function ( error ) {
						props.notify( { type: 'error', text: errorText( error ) } );
					} )
					.finally( function () {
						setBusy( false );
					} );
			};
			reader.readAsText( file );
		}

		var levels = {
			error: { cls: 'danger', label: __( 'Error', 'beziworld-payment-rules-for-woocommerce' ) },
			warn: { cls: 'warn', label: __( 'Warning', 'beziworld-payment-rules-for-woocommerce' ) },
			info: { cls: 'info', label: __( 'Note', 'beziworld-payment-rules-for-woocommerce' ) },
		};

		return h(
			Fragment,
			null,
			h(
				'div',
				{ className: 'bw-card' },
				h(
					'div',
					{ className: 'bw-card__head' },
					h(
						'div',
						null,
						h( 'span', { className: 'bw-eyebrow' }, __( 'Diagnostics', 'beziworld-payment-rules-for-woocommerce' ) ),
						h( 'h2', { className: 'bw-card__title' }, __( 'Configuration check', 'beziworld-payment-rules-for-woocommerce' ) ),
						h(
							'p',
							{ className: 'bw-card__lead' },
							__( 'Finds rules that point to removed payment or shipping methods, fees that will not be charged and settings that leave customers without a way to pay.', 'beziworld-payment-rules-for-woocommerce' )
						)
					),
					h( 'button', { type: 'button', className: 'bw-btn', onClick: check }, __( 'Check again', 'beziworld-payment-rules-for-woocommerce' ) )
				),
				issues === null
					? h( 'p', { className: 'bw-loading' }, __( 'Checking...', 'beziworld-payment-rules-for-woocommerce' ) )
					: issues.length
					? h(
							'ul',
							{ className: 'bwpr-issues' },
							issues.map( function ( issue, index ) {
								var level = levels[ issue.level ] || levels.info;
								return h(
									'li',
									{ key: index, className: 'bwpr-issue' },
									h( 'span', { className: 'bw-badge bw-badge--' + level.cls }, level.label ),
									' ',
									issue.message
								);
							} )
					  )
					: h( Notice, { notice: { type: 'success', text: __( 'No problems found.', 'beziworld-payment-rules-for-woocommerce' ) } } )
			),
			h(
				'div',
				{ className: 'bw-card' },
				h(
					'div',
					{ className: 'bw-card__head' },
					h(
						'div',
						null,
						h( 'span', { className: 'bw-eyebrow' }, __( 'Import and export', 'beziworld-payment-rules-for-woocommerce' ) ),
						h( 'h2', { className: 'bw-card__title' }, __( 'Move the configuration between stores', 'beziworld-payment-rules-for-woocommerce' ) ),
						h(
							'p',
							{ className: 'bw-card__lead' },
							__( 'The file holds the rules, the quick matrix and the settings. Importing replaces all three. Payment method ids must match in the target store.', 'beziworld-payment-rules-for-woocommerce' )
						)
					)
				),
				h(
					'div',
					{ className: 'bw-row' },
					h( 'button', { type: 'button', className: 'bw-btn bw-btn--primary', onClick: download }, __( 'Download export', 'beziworld-payment-rules-for-woocommerce' ) ),
					h(
						'label',
						{ className: 'bw-btn' + ( busy ? ' is-disabled' : '' ) },
						busy ? __( 'Importing...', 'beziworld-payment-rules-for-woocommerce' ) : __( 'Import from file', 'beziworld-payment-rules-for-woocommerce' ),
						h( 'input', { type: 'file', accept: 'application/json,.json', className: 'screen-reader-text', onChange: upload, disabled: busy } )
					)
				),
				h(
					'p',
					{ className: 'bw-field__hint' },
					__( 'The same is available from the command line: wp bwpr export, wp bwpr import, wp bwpr diagnose and wp bwpr simulate.', 'beziworld-payment-rules-for-woocommerce' )
				)
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* About the author                                                    */
	/* ------------------------------------------------------------------ */

	function CopyButton( props ) {
		var _done = useState( false );
		var done = _done[ 0 ];
		var setDone = _done[ 1 ];
		// Progressive enhancement: without the Clipboard API the button is not shown at all.
		if ( ! window.navigator || ! window.navigator.clipboard || typeof window.navigator.clipboard.writeText !== 'function' ) {
			return null;
		}
		return h(
			'button',
			{
				type: 'button',
				className: 'bw-btn bw-btn--sm',
				onClick: function () {
					window.navigator.clipboard.writeText( props.value ).then( function () {
						setDone( true );
						window.setTimeout( function () {
							setDone( false );
						}, 2000 );
					} );
				},
			},
			done ? __( 'Copied', 'beziworld-payment-rules-for-woocommerce' ) : __( 'Copy', 'beziworld-payment-rules-for-woocommerce' )
		);
	}

	function AboutTab() {
		var about = config.about || {};
		function line( label, value, copy ) {
			return h(
				Fragment,
				null,
				h( 'dt', null, label ),
				h(
					'dd',
					null,
					h( 'span', { className: 'bwpr-about__value' }, value ),
					copy ? h( CopyButton, { value: copy } ) : null
				)
			);
		}
		return h(
			'div',
			{ className: 'bwpr-about' },
			h(
				'div',
				{ className: 'bw-card' },
				h(
					'div',
					{ className: 'bw-card__head' },
					h(
						'div',
						null,
						h( 'span', { className: 'bw-eyebrow' }, __( 'About the author', 'beziworld-payment-rules-for-woocommerce' ) ),
						h( 'h2', { className: 'bw-card__title' }, about.company ),
						h(
							'p',
							{ className: 'bw-card__lead' },
							__( 'Beziworld - Payment Rules for WooCommerce is designed, built and maintained by Beziworld, a software studio from Poland.', 'beziworld-payment-rules-for-woocommerce' )
						)
					)
				),
				h(
					'address',
					{ className: 'bwpr-about__address' },
					h( 'strong', null, about.company ),
					h( 'span', null, about.address ),
					h( 'span', null, about.ids ),
					h( 'a', { href: 'mailto:' + about.email }, about.email )
				),
				h(
					'div',
					{ className: 'bw-row' },
					h( 'a', { className: 'bw-btn', href: about.site, target: '_blank', rel: 'noopener noreferrer' }, __( 'Visit beziworld.eu', 'beziworld-payment-rules-for-woocommerce' ) ),
					h( 'a', { className: 'bw-btn', href: about.product, target: '_blank', rel: 'noopener noreferrer' }, __( 'Plugin page', 'beziworld-payment-rules-for-woocommerce' ) )
				)
			),
			h(
				'div',
				{ className: 'bw-card' },
				h(
					'div',
					{ className: 'bw-card__head' },
					h(
						'div',
						null,
						h( 'span', { className: 'bw-eyebrow' }, __( 'Support the development', 'beziworld-payment-rules-for-woocommerce' ) ),
						h( 'h2', { className: 'bw-card__title' }, __( 'Voluntary bank transfer', 'beziworld-payment-rules-for-woocommerce' ) ),
						h(
							'p',
							{ className: 'bw-card__lead' },
							__( 'The plugin is free and stays free. If it saves you time, you can support its further development with a voluntary bank transfer. It is entirely optional and does not unlock any features.', 'beziworld-payment-rules-for-woocommerce' )
						)
					)
				),
				h(
					'dl',
					{ className: 'bwpr-about__bank' },
					line( __( 'Recipient', 'beziworld-payment-rules-for-woocommerce' ), about.recipient ),
					line( __( 'Account number', 'beziworld-payment-rules-for-woocommerce' ), h( 'code', null, about.account ), String( about.account || '' ).replace( / /g, '' ) ),
					line( __( 'IBAN (transfers from abroad)', 'beziworld-payment-rules-for-woocommerce' ), h( 'code', null, about.iban ), String( about.iban || '' ).replace( / /g, '' ) ),
					line( __( 'SWIFT', 'beziworld-payment-rules-for-woocommerce' ), h( 'code', null, about.swift ), about.swift ),
					line( __( 'Transfer title', 'beziworld-payment-rules-for-woocommerce' ), about.title, about.title )
				),
				h( 'p', { className: 'bw-field__hint' }, __( 'Thank you. Every contribution goes into maintenance, compatibility updates and new features.', 'beziworld-payment-rules-for-woocommerce' ) )
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Application                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Section menu for narrow screens: the current section name and a button
	 * that opens the list of sections. Closes on selection, Escape and outside
	 * click; focus moves into the list and back to the button.
	 */
	function MobileNav( props ) {
		var _open = useState( false );
		var open = _open[ 0 ];
		var wrap = useRef( null );
		var button = useRef( null );
		var current = props.tabs.filter( function ( item ) {
			return item.id === props.tab;
		} )[ 0 ] || props.tabs[ 0 ];

		function close( focusButton ) {
			_open[ 1 ]( false );
			if ( focusButton && button.current ) {
				button.current.focus();
			}
		}

		useEffect(
			function () {
				if ( ! open ) {
					return undefined;
				}
				var first = wrap.current ? wrap.current.querySelector( '[aria-current="page"], .bw-nav-sheet button' ) : null;
				if ( first ) {
					first.focus();
				}
				function onKey( event ) {
					if ( 'Escape' === event.key ) {
						close( true );
					}
				}
				function onClick( event ) {
					if ( wrap.current && ! wrap.current.contains( event.target ) ) {
						close( false );
					}
				}
				document.addEventListener( 'keydown', onKey );
				document.addEventListener( 'mousedown', onClick );
				return function () {
					document.removeEventListener( 'keydown', onKey );
					document.removeEventListener( 'mousedown', onClick );
				};
			},
			[ open ]
		);

		return h(
			'div',
			{ className: 'bw-nav-mobile', ref: wrap },
			h( 'span', { className: 'bw-nav-mobile__current' }, current.label, current.badge ? h( 'span', { className: 'bw-badge bw-badge--warn' }, String( current.badge ) ) : null ),
			h(
				'button',
				{
					type: 'button',
					ref: button,
					className: 'bw-btn bw-btn--sm bw-nav-mobile__toggle',
					'aria-expanded': open ? 'true' : 'false',
					'aria-controls': 'bwpr-nav-sheet',
					onClick: function () {
						_open[ 1 ]( ! open );
					},
				},
				h( Icon, { name: 'menu' } ),
				h( 'span', null, __( 'Sections', 'beziworld-payment-rules-for-woocommerce' ) )
			),
			open
				? h(
						'ul',
						{ className: 'bw-nav-sheet', id: 'bwpr-nav-sheet', 'aria-label': __( 'Payment rules sections', 'beziworld-payment-rules-for-woocommerce' ) },
						props.tabs.map( function ( item ) {
							var active = item.id === props.tab;
							return h(
								'li',
								{ key: item.id },
								h(
									'button',
									{
										type: 'button',
										className: 'bw-nav-sheet__item' + ( active ? ' is-active' : '' ),
										'aria-current': active ? 'page' : undefined,
										onClick: function () {
											props.onSelect( item.id );
											close( true );
										},
									},
									h( 'span', null, item.label ),
									item.badge ? h( 'span', { className: 'bw-badge bw-badge--warn' }, String( item.badge ) ) : null
								)
							);
						} )
				  )
				: null
		);
	}

	/**
	 * Moves WordPress admin notices below the tabs, so they share the inset
	 * and spacing of the cards instead of sitting above the header.
	 */
	function adoptWpNotices( slot ) {
		if ( ! slot ) {
			return;
		}
		var move = function () {
			var parked = document.querySelector( '.bw-wp-notices' );
			if ( ! parked ) {
				return;
			}
			parked.querySelectorAll( '.notice, .update-nag, .updated, .error' ).forEach( function ( node ) {
				slot.appendChild( node );
			} );
		};
		move();
		window.setTimeout( move, 400 );
	}

	function App( props ) {
		var _state = useState( { loading: true, error: null, schema: null, doc: null, matrix: null, settings: null } );
		var state = _state[ 0 ];
		var setState = _state[ 1 ];
		var _tab = useState( function () {
			var fromUrl = '';
			try {
				fromUrl = new window.URLSearchParams( window.location.search ).get( 'tab' ) || '';
			} catch ( e ) {
				fromUrl = '';
			}
			return fromUrl || storageGet( TAB_KEY, 'matrix' );
		} );
		var tab = _tab[ 0 ];
		var setTab = _tab[ 1 ];
		var _theme = useState( storageGet( THEME_KEY, 'dark' ) );
		var theme = _theme[ 0 ];
		var setTheme = _theme[ 1 ];
		var _notice = useState( null );
		var notice = _notice[ 0 ];
		var setNotice = _notice[ 1 ];
		var _more = useState( '' );
		var moreTabs = _more[ 0 ];
		var setMoreTabs = _more[ 1 ];

		function measureTabs( strip ) {
			if ( strip ) {
				var before = strip.scrollLeft > 2;
				var after = strip.scrollLeft + strip.clientWidth < strip.scrollWidth - 2;
				setMoreTabs( ( before ? ' bw-tabs--before' : '' ) + ( after ? ' bw-tabs--more' : '' ) );
			}
		}

		useEffect(
			function () {
				var strip = props.root.querySelector( '.bw-tabs' );
				var active = strip ? strip.querySelector( '[aria-selected="true"]' ) : null;
				if ( strip && active && strip.scrollWidth > strip.clientWidth ) {
					strip.scrollLeft = Math.max( 0, active.offsetLeft - ( strip.clientWidth - active.offsetWidth ) / 2 );
				}
				measureTabs( strip );
			},
			[ tab, state.loading ]
		);

		useEffect(
			function () {
				props.root.setAttribute( 'data-bw-theme', theme );
				storageSet( THEME_KEY, theme );
			},
			[ theme ]
		);

		function load() {
			return Promise.all( [ api( '/schema' ), api( '/rules' ), api( '/matrix' ), api( '/settings' ) ] )
				.then( function ( responses ) {
					activeSchema = responses[ 0 ];
					setState( { loading: false, error: null, schema: responses[ 0 ], doc: responses[ 1 ], matrix: responses[ 2 ], settings: responses[ 3 ] } );
					doAction( 'loaded', responses[ 0 ] );
				} )
				.catch( function ( error ) {
					setState( { loading: false, error: errorText( error ) } );
				} );
		}

		useEffect( function () {
			load();
		}, [] );

		function selectTab( next ) {
			setTab( next );
			storageSet( TAB_KEY, next );
			setNotice( null );
		}

		function saveSettings( settings ) {
			return api( '/settings', { method: 'PUT', data: { settings: settings } } )
				.then( function ( saved ) {
					setState( Object.assign( {}, state, { settings: saved } ) );
					setNotice( { type: 'success', text: __( 'Settings saved.', 'beziworld-payment-rules-for-woocommerce' ) } );
					return saved;
				} )
				.catch( function ( error ) {
					setNotice( { type: 'error', text: errorText( error ) } );
					return settings;
				} );
		}

		var tabs = [
			{ id: 'matrix', label: __( 'Quick matrix', 'beziworld-payment-rules-for-woocommerce' ) },
			{ id: 'rules', label: __( 'Rules', 'beziworld-payment-rules-for-woocommerce' ) },
			{ id: 'restriction', label: __( 'Surcharge restriction', 'beziworld-payment-rules-for-woocommerce' ) },
			{ id: 'settings', label: __( 'Settings', 'beziworld-payment-rules-for-woocommerce' ) },
			{ id: 'preview', label: __( 'Simulator', 'beziworld-payment-rules-for-woocommerce' ) },
			{ id: 'report', label: __( 'Report', 'beziworld-payment-rules-for-woocommerce' ) },
			{ id: 'tools', label: __( 'Tools', 'beziworld-payment-rules-for-woocommerce' ) },
			{ id: 'about', label: __( 'About the author', 'beziworld-payment-rules-for-woocommerce' ) },
		];
		/*
		 * Extensions add tabs as { id, label, render( props ) } where props
		 * holds schema, settings, saveSettings, notify and the h() factory.
		 */
		tabs = applyFilters( 'tabs', tabs );
		if (
			! tabs.some( function ( item ) {
				return item.id === tab;
			} )
		) {
			tab = 'matrix';
		}

		var themeNames = {
			dark: __( 'Dark', 'beziworld-payment-rules-for-woocommerce' ),
			light: __( 'Light', 'beziworld-payment-rules-for-woocommerce' ),
			auto: __( 'Auto', 'beziworld-payment-rules-for-woocommerce' ),
		};
		var themeOrder = [ 'dark', 'light', 'auto' ];

		var header = h(
			'header',
			{ className: 'bw-header' },
			h(
				'div',
				{ className: 'bw-header__brand' },
				h( Logo ),
				h(
					'div',
					null,
					h( 'h2', { className: 'bw-header__title' }, __( 'Payment rules', 'beziworld-payment-rules-for-woocommerce' ) ),
					h(
						'div',
						{ className: 'bw-header__meta' },
						h( 'span', { className: 'bw-badge bw-badge--info' }, 'v' + config.version ),
						applyFilters( 'headerMeta', null )
					)
				)
			),
			h(
				'div',
				{ className: 'bw-header__actions' },
				h( IconButton, {
					icon: 'theme',
					/* translators: %s: theme name. */
					label: sprintf( __( 'Theme: %s', 'beziworld-payment-rules-for-woocommerce' ), themeNames[ theme ] || theme ),
					onClick: function () {
						setTheme( themeOrder[ ( themeOrder.indexOf( theme ) + 1 ) % themeOrder.length ] );
					},
				} )
			)
		);

		var body;
		if ( state.loading ) {
			body = h( 'p', { className: 'bw-loading' }, __( 'Loading payment rules...', 'beziworld-payment-rules-for-woocommerce' ) );
		} else if ( state.error ) {
			body = h( Notice, { notice: { type: 'error', text: state.error } } );
		} else {
			var common = { schema: state.schema, notify: setNotice };
			switch ( tab ) {
				case 'rules':
					body = h(
						RulesTab,
						Object.assign( {}, common, {
							doc: state.doc,
							onSaved: function ( doc ) {
								setState( Object.assign( {}, state, { doc: { revision: doc.revision, rules: doc.rules } } ) );
							},
						} )
					);
					break;
				case 'restriction':
					body = h( RestrictionTab, Object.assign( {}, common, { settings: state.settings, saveSettings: saveSettings } ) );
					break;
				case 'settings':
					body = h( SettingsTab, Object.assign( {}, common, { settings: state.settings, saveSettings: saveSettings } ) );
					break;
				case 'preview':
					body = h( PreviewTab, common );
					break;
				case 'report':
					body = h( ReportTab, common );
					break;
				case 'tools':
					body = h(
						ToolsTab,
						Object.assign( {}, common, {
							revision: state.doc.revision,
							onImported: load,
						} )
					);
					break;
				case 'about':
					body = h( AboutTab );
					break;
				case 'matrix':
					body = h(
						MatrixTab,
						Object.assign( {}, common, {
							matrix: state.matrix,
							onSaved: function ( matrix ) {
								setState( Object.assign( {}, state, { matrix: matrix } ) );
							},
						} )
					);
					break;
				default:
					var custom = tabs.filter( function ( item ) {
						return item.id === tab;
					} )[ 0 ];
					body = custom && typeof custom.render === 'function'
						? custom.render( Object.assign( {}, common, { settings: state.settings, saveSettings: saveSettings, h: h } ) )
						: null;
			}
		}

		return h(
			Fragment,
			null,
			header,
			h( MobileNav, { tabs: tabs, tab: tab, onSelect: selectTab } ),
			h(
				'nav',
				{
					className: 'bw-tabs' + moreTabs,
					role: 'tablist',
					'aria-label': __( 'Payment rules sections', 'beziworld-payment-rules-for-woocommerce' ),
					onScroll: function ( event ) {
						measureTabs( event.currentTarget );
					},
				},
				tabs.map( function ( item, position ) {
					return h(
						'button',
						{
							key: item.id,
							type: 'button',
							role: 'tab',
							className: 'bw-tab',
							'aria-selected': tab === item.id ? 'true' : 'false',
							tabIndex: tab === item.id ? 0 : -1,
							onClick: function () {
								selectTab( item.id );
							},
							onKeyDown: function ( event ) {
								var step = { ArrowRight: 1, ArrowLeft: -1 }[ event.key ];
								var target = null;
								if ( step ) {
									target = tabs[ ( position + step + tabs.length ) % tabs.length ];
								} else if ( 'Home' === event.key ) {
									target = tabs[ 0 ];
								} else if ( 'End' === event.key ) {
									target = tabs[ tabs.length - 1 ];
								}
								if ( target ) {
									event.preventDefault();
									selectTab( target.id );
									window.setTimeout( function () {
										var next = props.root.querySelector( '.bw-tab[aria-selected="true"]' );
										if ( next ) {
											next.focus();
										}
									}, 0 );
								}
							},
						},
						item.label
					);
				} )
			),
			h( 'div', { className: 'bw-wp-notices-slot', ref: adoptWpNotices } ),
			h( Notice, {
				notice: notice,
				onClose: function () {
					setNotice( null );
				},
			} ),
			body,
			h(
				'footer',
				{ className: 'bw-footer' },
				h( 'span', null, 'Beziworld - Payment Rules for WooCommerce' ),
				h( 'a', { href: config.links.product, target: '_blank', rel: 'noopener noreferrer' }, __( 'Documentation', 'beziworld-payment-rules-for-woocommerce' ) ),
				h( 'a', { href: config.links.support, target: '_blank', rel: 'noopener noreferrer' }, __( 'Support', 'beziworld-payment-rules-for-woocommerce' ) ),
				h( 'a', { href: config.links.site, target: '_blank', rel: 'noopener noreferrer' }, 'beziworld.eu' )
			)
		);
	}

	/**
	 * Components shared with add-ons through window.bwprAdminUI, so their
	 * screens use the same Beziworld Admin UI controls.
	 */
	window.bwprAdminUI = {
		h: h,
		api: api,
		Field: Field,
		Select: Select,
		TextInput: TextInput,
		Switch: Switch,
		CheckList: CheckList,
		Notice: Notice,
		BaseOptions: BaseOptions,
		TokenInput: TokenInput,
		ProductPicker: ProductPicker,
		money: money,
		ruleSummary: ruleSummary,
		actionSummary: actionSummary,
		conditionSummary: conditionSummary,
		ruleTemplates: ruleTemplates,
		setSchema: function ( schema ) {
			activeSchema = schema;
		},
	};

	function mount() {
		var root = document.getElementById( 'bwpr-app' );
		if ( ! root ) {
			return;
		}
		var app = h( App, { root: root.closest( '.bw-ui' ) || root } );
		if ( typeof el.createRoot === 'function' ) {
			el.createRoot( root ).render( app );
		} else {
			el.render( app, root );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', mount );
	} else {
		mount();
	}
} )( window.wp, window.bwprAdmin );
