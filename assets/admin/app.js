/**
 * Beziworld Conditional Shipping Rules: admin screens.
 *
 * Builds the rule table of the editor (conditions, costs, drag and drop
 * ordering, duplicating and switching rules off), runs the test calculator
 * through the REST API and adds small behaviours to the other tabs. The
 * rules are serialised into a hidden field when the form is submitted, so
 * saving is a normal form post protected by a nonce.
 */
( function () {
	'use strict';

	var data = window.bwtsAdmin || {};
	var i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;
	var __ = i18n ? i18n.__ : function ( text ) {
		return text;
	};
	var sprintf = i18n ? i18n.sprintf : function ( text ) {
		return text;
	};

	/**
	 * First element matching a selector.
	 *
	 * @param {string}  selector Selector.
	 * @param {Element} root     Root element.
	 * @return {Element|null} Element.
	 */
	function $( selector, root ) {
		return ( root || document ).querySelector( selector );
	}

	/**
	 * All elements matching a selector.
	 *
	 * @param {string}  selector Selector.
	 * @param {Element} root     Root element.
	 * @return {Array} Elements.
	 */
	function $$( selector, root ) {
		return Array.prototype.slice.call( ( root || document ).querySelectorAll( selector ) );
	}

	/**
	 * Creates an element.
	 *
	 * @param {string} tag   Tag name.
	 * @param {Object} attrs Attributes; "text" sets the text content.
	 * @param {Array}  kids  Children.
	 * @return {Element} Element.
	 */
	function el( tag, attrs, kids ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			var value = attrs[ key ];
			if ( null === value || undefined === value || false === value ) {
				return;
			}
			if ( 'text' === key ) {
				node.textContent = value;
			} else if ( 'className' === key ) {
				node.className = value;
			} else if ( true === value ) {
				node.setAttribute( key, '' );
			} else {
				node.setAttribute( key, String( value ) );
			}
		} );
		( kids || [] ).forEach( function ( kid ) {
			if ( null === kid || undefined === kid ) {
				return;
			}
			node.appendChild( 'string' === typeof kid ? document.createTextNode( kid ) : kid );
		} );
		return node;
	}

	/**
	 * Inline icon markup (static strings only).
	 *
	 * @param {string} name Icon name.
	 * @return {Element} Icon.
	 */
	function icon( name ) {
		var paths = {
			grip: 'M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01',
			copy: 'M9 9h11v11H9zM5 15V5a2 2 0 0 1 2-2h8',
			trash: 'M4 7h16M9 7V4h6v3m-8 0 1 13h8l1-13',
			up: 'm6 15 6-6 6 6',
			down: 'm6 9 6 6 6-6',
			plus: 'M12 5v14M5 12h14',
			close: 'M6 6l12 12M18 6 6 18',
		};
		var svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		svg.setAttribute( 'class', 'bw-icon' );
		svg.setAttribute( 'viewBox', '0 0 24 24' );
		svg.setAttribute( 'width', '16' );
		svg.setAttribute( 'height', '16' );
		svg.setAttribute( 'aria-hidden', 'true' );
		svg.setAttribute( 'fill', 'none' );
		svg.setAttribute( 'stroke', 'currentColor' );
		svg.setAttribute( 'stroke-width', '2' );
		svg.setAttribute( 'stroke-linecap', 'round' );
		svg.setAttribute( 'stroke-linejoin', 'round' );
		var path = document.createElementNS( 'http://www.w3.org/2000/svg', 'path' );
		path.setAttribute( 'd', paths[ name ] || '' );
		svg.appendChild( path );
		return svg;
	}

	/**
	 * Small icon button.
	 *
	 * @param {string} name   Icon.
	 * @param {string} label  Accessible label.
	 * @param {string} action Data action.
	 * @return {Element} Button.
	 */
	function iconButton( name, label, action ) {
		var button = el( 'button', { type: 'button', className: 'bw-btn bw-btn--sm bw-btn--icon', title: label, 'aria-label': label, 'data-act': action } );
		button.appendChild( icon( name ) );
		return button;
	}

	/* ------------------------------------------------------------------ */
	/* Shared behaviours                                                   */
	/* ------------------------------------------------------------------ */

	document.addEventListener( 'click', function ( event ) {
		var target = event.target.closest ? event.target.closest( '[data-confirm]' ) : null;
		if ( target && ! window.confirm( target.getAttribute( 'data-confirm' ) ) ) {
			event.preventDefault();
		}
	} );

	$$( '[data-copy]' ).forEach( function ( button ) {
		if ( ! navigator.clipboard ) {
			return;
		}
		button.hidden = false;
		button.addEventListener( 'click', function () {
			navigator.clipboard.writeText( button.getAttribute( 'data-copy' ) ).then( function () {
				var label = button.textContent;
				button.textContent = button.getAttribute( 'data-done' ) || label;
				window.setTimeout( function () {
					button.textContent = label;
				}, 1500 );
			} );
		} );
	} );

	$$( '.bwts-file__input' ).forEach( function ( input ) {
		input.addEventListener( 'change', function () {
			var name = input.parentNode.querySelector( '[data-file-name]' );
			if ( name && input.files && input.files[ 0 ] ) {
				name.textContent = input.files[ 0 ].name;
			}
		} );
	} );

	/**
	 * Shows fields whose data-show-when rule ("name=value,value") matches.
	 */
	function showWhen() {
		$$( '[data-show-when]' ).forEach( function ( field ) {
			var rule = field.getAttribute( 'data-show-when' ).split( '=' );
			var form = field.closest( 'form' ) || document;
			var control = form.querySelector( '[name="' + rule[ 0 ] + '"]' );
			var values = ( rule[ 1 ] || '' ).split( ',' );
			field.hidden = ! control || values.indexOf( control.value ) === -1;
		} );
	}
	document.addEventListener( 'change', showWhen );
	showWhen();

	/* ------------------------------------------------------------------ */
	/* Rule editor                                                         */
	/* ------------------------------------------------------------------ */

	var editor = $( '[data-bwts-editor]' );
	if ( ! editor ) {
		return;
	}
	var list = $( '[data-rules]', editor );
	var conditions = {};
	( data.conditions || [] ).forEach( function ( condition ) {
		conditions[ condition.id ] = condition;
	} );
	var sources = data.sources || {};
	var uid = 0;

	/**
	 * Unique id for labels.
	 *
	 * @param {string} prefix Prefix.
	 * @return {string} Id.
	 */
	function nextId( prefix ) {
		uid += 1;
		return 'bwts-' + prefix + '-' + uid;
	}

	/**
	 * Random rule id.
	 *
	 * @return {string} Id.
	 */
	function ruleId() {
		return 'r' + Math.random().toString( 36 ).slice( 2, 10 );
	}

	/**
	 * Labelled control wrapper.
	 *
	 * @param {string}  label   Label.
	 * @param {Element} control Control.
	 * @param {string}  unit    Unit suffix.
	 * @param {string}  extra   Extra class.
	 * @return {Element} Wrapper.
	 */
	function field( label, control, unit, extra ) {
		var id = control.id || nextId( 'f' );
		control.id = id;
		var inner = unit ? el( 'span', { className: 'bwts-unit' }, [ control, el( 'span', { className: 'bwts-unit__text', text: unit } ) ] ) : control;
		return el( 'div', { className: 'bwts-mini' + ( extra ? ' ' + extra : '' ) }, [ el( 'label', { className: 'bwts-mini__label', for: id, text: label } ), inner ] );
	}

	/**
	 * Select element.
	 *
	 * @param {Array}  options List of [value, label].
	 * @param {string} value   Selected value.
	 * @param {Object} attrs   Attributes.
	 * @return {Element} Select.
	 */
	function select( options, value, attrs ) {
		var node = el( 'select', Object.assign( { className: 'bw-select' }, attrs || {} ) );
		options.forEach( function ( option ) {
			var opt = el( 'option', { value: option[ 0 ], text: option[ 1 ] } );
			if ( String( option[ 0 ] ) === String( value ) ) {
				opt.selected = true;
			}
			node.appendChild( opt );
		} );
		return node;
	}

	/**
	 * Pairs of an object map.
	 *
	 * @param {Object} map Map.
	 * @return {Array} Pairs.
	 */
	function pairs( map ) {
		return Object.keys( map || {} ).map( function ( key ) {
			return [ key, map[ key ] ];
		} );
	}

	/**
	 * Control of one condition field.
	 *
	 * @param {Object} def    Field definition.
	 * @param {*}      value  Current value.
	 * @return {Element} Wrapped control.
	 */
	function conditionField( def, value ) {
		var control;
		var attrs = { 'data-key': def.key };
		if ( 'select' === def.type ) {
			control = select( pairs( def.options ), undefined === value ? def.default : value, attrs );
		} else if ( 'multiselect' === def.type ) {
			var selected = ( Array.isArray( value ) ? value : [] ).map( String );
			var isProducts = 'products' === def.source;
			control = el(
				'select',
				Object.assign( attrs, {
					multiple: true,
					className: isProducts ? 'wc-product-search bwts-multi' : 'wc-enhanced-select bwts-multi',
					'data-action': isProducts ? 'woocommerce_json_search_products_and_variations' : null,
					'data-placeholder': isProducts ? __( 'Search for a product', 'beziworld-conditional-shipping-rules' ) : __( 'Choose', 'beziworld-conditional-shipping-rules' ),
					'data-multiple': 'true',
				} )
			);
			( sources[ def.source ] || [] ).forEach( function ( option ) {
				if ( isProducts && selected.indexOf( String( option.v ) ) === -1 ) {
					return;
				}
				var opt = el( 'option', { value: option.v, text: option.l } );
				opt.selected = selected.indexOf( String( option.v ) ) !== -1;
				control.appendChild( opt );
			} );
		} else if ( 'textarea' === def.type ) {
			control = el( 'textarea', Object.assign( attrs, { className: 'bw-textarea', rows: 2 } ) );
			control.value = undefined === value ? '' : value;
		} else {
			var type = 'time' === def.type || 'date' === def.type ? def.type : 'text';
			control = el( 'input', Object.assign( attrs, { type: type, className: 'bw-input' + ( 'number' === def.type ? ' bw-input--num' : '' ), inputmode: 'number' === def.type ? 'decimal' : null } ) );
			control.value = undefined === value || null === value ? ( def.default || '' ) : value;
		}
		return field( def.label, control, def.unit || '', 'multiselect' === def.type || 'textarea' === def.type ? 'bwts-mini--wide' : '' );
	}

	/**
	 * Select of the condition types, grouped.
	 *
	 * @param {string} value Selected type.
	 * @return {Element} Select.
	 */
	function typeSelect( value ) {
		var node = el( 'select', { className: 'bw-select', 'data-type-select': '', 'aria-label': __( 'Condition', 'beziworld-conditional-shipping-rules' ) } );
		var groups = data.groups || {};
		Object.keys( groups ).forEach( function ( group ) {
			var optgroup = el( 'optgroup', { label: groups[ group ] } );
			( data.conditions || [] ).forEach( function ( condition ) {
				if ( condition.group !== group ) {
					return;
				}
				var opt = el( 'option', { value: condition.id, text: condition.label } );
				opt.selected = condition.id === value;
				optgroup.appendChild( opt );
			} );
			if ( optgroup.children.length ) {
				node.appendChild( optgroup );
			}
		} );
		( data.conditions || [] ).forEach( function ( condition ) {
			if ( ! groups[ condition.group ] ) {
				var opt = el( 'option', { value: condition.id, text: condition.label } );
				opt.selected = condition.id === value;
				node.appendChild( opt );
			}
		} );
		return node;
	}

	/**
	 * Initialises enhanced selects inside a node.
	 */
	function enhance() {
		if ( window.jQuery ) {
			window.jQuery( document.body ).trigger( 'wc-enhanced-select-init' );
		}
	}

	/**
	 * One condition row.
	 *
	 * @param {Object} condition Stored condition.
	 * @return {Element} Row.
	 */
	function conditionRow( condition ) {
		var type = conditions[ condition.type ] ? condition.type : 'always';
		var row = el( 'div', { className: 'bwts-condition', 'data-condition': '' } );
		var head = el( 'div', { className: 'bwts-condition__head' } );
		var types = typeSelect( type );
		var negateId = nextId( 'neg' );
		var negate = el( 'input', { type: 'checkbox', id: negateId, 'data-negate': '' } );
		negate.checked = !! condition.negate;
		head.appendChild( types );
		head.appendChild( el( 'label', { className: 'bwts-negate', for: negateId, title: __( 'Reverse the condition: the rule applies when it does not match.', 'beziworld-conditional-shipping-rules' ) }, [ negate, ' ' + __( 'not', 'beziworld-conditional-shipping-rules' ) ] ) );
		head.appendChild( iconButton( 'close', __( 'Remove condition', 'beziworld-conditional-shipping-rules' ), 'remove-condition' ) );
		row.appendChild( head );
		var fields = el( 'div', { className: 'bwts-condition__fields', 'data-fields': '' } );
		row.appendChild( fields );
		renderFields( fields, type, condition );
		types.addEventListener( 'change', function () {
			renderFields( fields, types.value, {} );
			enhance();
			refresh();
		} );
		return row;
	}

	/**
	 * Renders the fields of a condition type.
	 *
	 * @param {Element} container Container.
	 * @param {string}  type      Type.
	 * @param {Object}  values    Values.
	 */
	function renderFields( container, type, values ) {
		container.textContent = '';
		var def = conditions[ type ];
		if ( ! def ) {
			return;
		}
		( def.fields || [] ).forEach( function ( fieldDef ) {
			container.appendChild( conditionField( fieldDef, values[ fieldDef.key ] ) );
		} );
		if ( ! def.fields || ! def.fields.length ) {
			container.appendChild( el( 'p', { className: 'bwts-muted', text: __( 'Always matches.', 'beziworld-conditional-shipping-rules' ) } ) );
		}
	}

	/**
	 * One per unit cost row.
	 *
	 * @param {Object} step Step.
	 * @return {Element} Row.
	 */
	function stepRow( step ) {
		step = step || {};
		var row = el( 'div', { className: 'bwts-step', 'data-step': '' } );
		var amount = el( 'input', { type: 'text', className: 'bw-input bw-input--num', inputmode: 'decimal', 'data-key': 'amount' } );
		amount.value = step.amount || '';
		var per = el( 'input', { type: 'text', className: 'bw-input bw-input--num', inputmode: 'decimal', 'data-key': 'per' } );
		per.value = step.per || '1';
		var above = el( 'input', { type: 'text', className: 'bw-input bw-input--num', inputmode: 'decimal', 'data-key': 'above' } );
		above.value = step.above || '';
		row.appendChild( field( __( 'Add', 'beziworld-conditional-shipping-rules' ), amount, data.currency ) );
		row.appendChild( field( __( 'for every', 'beziworld-conditional-shipping-rules' ), per ) );
		row.appendChild( field( __( 'of', 'beziworld-conditional-shipping-rules' ), select( pairs( data.bases ), step.basis || 'weight', { 'data-key': 'basis' } ) ) );
		row.appendChild(
			field(
				__( 'counting', 'beziworld-conditional-shipping-rules' ),
				select(
					[
						[ 'started', __( 'every started unit', 'beziworld-conditional-shipping-rules' ) ],
						[ 'full', __( 'full units only', 'beziworld-conditional-shipping-rules' ) ],
						[ 'exact', __( 'proportionally', 'beziworld-conditional-shipping-rules' ) ],
					],
					step.mode || 'started',
					{ 'data-key': 'mode' }
				)
			)
		);
		row.appendChild( field( __( 'above', 'beziworld-conditional-shipping-rules' ), above ) );
		row.appendChild( iconButton( 'close', __( 'Remove cost', 'beziworld-conditional-shipping-rules' ), 'remove-step' ) );
		return row;
	}

	/**
	 * Text input with a key.
	 *
	 * @param {string} key   Key.
	 * @param {string} value Value.
	 * @return {Element} Input.
	 */
	function money( key, value ) {
		var input = el( 'input', { type: 'text', className: 'bw-input bw-input--num', inputmode: 'decimal', 'data-cost': key } );
		input.value = undefined === value || null === value ? '' : value;
		return input;
	}

	/**
	 * One rule card.
	 *
	 * @param {Object} rule Rule.
	 * @return {Element} Card.
	 */
	function ruleCard( rule ) {
		rule = rule || {};
		var cost = rule.cost || {};
		var card = el( 'div', { className: 'bwts-rule', 'data-rule': '', 'data-id': rule.id || ruleId() } );
		if ( false === rule.enabled ) {
			card.classList.add( 'is-off' );
		}

		var head = el( 'div', { className: 'bwts-rule__head' } );
		var grip = el( 'span', { className: 'bwts-rule__grip', title: __( 'Drag to reorder', 'beziworld-conditional-shipping-rules' ), 'aria-hidden': 'true' } );
		grip.appendChild( icon( 'grip' ) );
		var number = el( 'span', { className: 'bwts-rule__number', 'data-number': '' } );
		var label = el( 'input', { type: 'text', className: 'bw-input bwts-rule__label', 'data-label': '', placeholder: __( 'Rule name (optional)', 'beziworld-conditional-shipping-rules' ), 'aria-label': __( 'Rule name', 'beziworld-conditional-shipping-rules' ) } );
		label.value = rule.label || '';
		var enabledId = nextId( 'on' );
		var enabled = el( 'input', { type: 'checkbox', id: enabledId, 'data-enabled': '' } );
		enabled.checked = false !== rule.enabled;
		var toggle = el( 'label', { className: 'bw-switch', for: enabledId }, [ enabled, el( 'span', { className: 'bw-switch__track', 'aria-hidden': 'true' } ), el( 'span', { text: __( 'On', 'beziworld-conditional-shipping-rules' ) } ) ] );
		var summary = el( 'span', { className: 'bwts-rule__summary', 'data-summary': '' } );
		var actions = el( 'span', { className: 'bwts-rule__actions' }, [
			iconButton( 'up', __( 'Move up', 'beziworld-conditional-shipping-rules' ), 'up' ),
			iconButton( 'down', __( 'Move down', 'beziworld-conditional-shipping-rules' ), 'down' ),
			iconButton( 'copy', __( 'Duplicate rule', 'beziworld-conditional-shipping-rules' ), 'duplicate' ),
			iconButton( 'trash', __( 'Delete rule', 'beziworld-conditional-shipping-rules' ), 'delete' ),
		] );
		var collapse = el( 'button', { type: 'button', className: 'bw-btn bw-btn--sm bw-btn--ghost', 'data-act': 'collapse', 'aria-expanded': 'true', text: __( 'Hide', 'beziworld-conditional-shipping-rules' ) } );
		head.appendChild( grip );
		head.appendChild( number );
		head.appendChild( label );
		head.appendChild( summary );
		head.appendChild( toggle );
		head.appendChild( actions );
		head.appendChild( collapse );
		card.appendChild( head );

		var body = el( 'div', { className: 'bwts-rule__body', 'data-body': '' } );

		var condBox = el( 'div', { className: 'bwts-rule__section' } );
		condBox.appendChild(
			el( 'div', { className: 'bwts-rule__section-head' }, [
				el( 'span', { className: 'bwts-rule__section-title', text: __( 'Conditions', 'beziworld-conditional-shipping-rules' ) } ),
				select(
					[
						[ 'all', __( 'all must match', 'beziworld-conditional-shipping-rules' ) ],
						[ 'any', __( 'any may match', 'beziworld-conditional-shipping-rules' ) ],
					],
					rule.match || 'all',
					{ 'data-match': '', 'aria-label': __( 'How conditions combine', 'beziworld-conditional-shipping-rules' ), className: 'bw-select bwts-inline-select' }
				),
			] )
		);
		var condList = el( 'div', { className: 'bwts-conditions', 'data-conditions': '' } );
		( rule.conditions && rule.conditions.length ? rule.conditions : [ { type: 'always' } ] ).forEach( function ( condition ) {
			condList.appendChild( conditionRow( condition ) );
		} );
		condBox.appendChild( condList );
		var addCondition = el( 'button', { type: 'button', className: 'bw-btn bw-btn--sm', 'data-act': 'add-condition' } );
		addCondition.appendChild( icon( 'plus' ) );
		addCondition.appendChild( document.createTextNode( __( 'Add condition', 'beziworld-conditional-shipping-rules' ) ) );
		condBox.appendChild( addCondition );
		body.appendChild( condBox );

		var costBox = el( 'div', { className: 'bwts-rule__section' } );
		costBox.appendChild( el( 'div', { className: 'bwts-rule__section-head' }, [ el( 'span', { className: 'bwts-rule__section-title', text: __( 'Cost', 'beziworld-conditional-shipping-rules' ) } ) ] ) );
		costBox.appendChild(
			el( 'div', { className: 'bwts-cost-grid' }, [
				field( __( 'Fixed cost', 'beziworld-conditional-shipping-rules' ), money( 'fixed', cost.fixed ), data.currency ),
				field( __( 'Percentage of cart value', 'beziworld-conditional-shipping-rules' ), money( 'percent', cost.percent ), '%' ),
				field( __( 'Minimum', 'beziworld-conditional-shipping-rules' ), money( 'min', cost.min ), data.currency ),
				field( __( 'Maximum', 'beziworld-conditional-shipping-rules' ), money( 'max', cost.max ), data.currency ),
			] )
		);
		var steps = el( 'div', { className: 'bwts-steps', 'data-steps': '' } );
		( cost.steps || [] ).forEach( function ( step ) {
			steps.appendChild( stepRow( step ) );
		} );
		costBox.appendChild( steps );
		var addStep = el( 'button', { type: 'button', className: 'bw-btn bw-btn--sm bwts-add-step', 'data-act': 'add-step' } );
		addStep.appendChild( icon( 'plus' ) );
		addStep.appendChild( document.createTextNode( __( 'Add per unit cost', 'beziworld-conditional-shipping-rules' ) ) );
		costBox.appendChild( addStep );
		costBox.appendChild( field( __( 'Then', 'beziworld-conditional-shipping-rules' ), select( pairs( data.actions ), rule.action || 'none', { 'data-action-select': '' } ), '', 'bwts-mini--action' ) );
		body.appendChild( costBox );

		card.appendChild( body );
		bindDrag( card, grip );
		return card;
	}

	/**
	 * Reads a rule card.
	 *
	 * @param {Element} card Card.
	 * @return {Object} Rule.
	 */
	function readRule( card ) {
		var rule = {
			id: card.getAttribute( 'data-id' ),
			enabled: $( '[data-enabled]', card ).checked,
			label: $( '[data-label]', card ).value,
			match: $( '[data-match]', card ).value,
			action: $( '[data-action-select]', card ).value,
			conditions: [],
			cost: { steps: [] },
		};
		$$( '[data-condition]', card ).forEach( function ( row ) {
			var condition = { type: $( '[data-type-select]', row ).value };
			if ( $( '[data-negate]', row ).checked ) {
				condition.negate = true;
			}
			$$( '[data-key]', $( '[data-fields]', row ) ).forEach( function ( input ) {
				if ( input.multiple ) {
					condition[ input.getAttribute( 'data-key' ) ] = Array.prototype.slice.call( input.selectedOptions ).map( function ( opt ) {
						return opt.value;
					} );
				} else {
					condition[ input.getAttribute( 'data-key' ) ] = input.value;
				}
			} );
			rule.conditions.push( condition );
		} );
		$$( '[data-cost]', card ).forEach( function ( input ) {
			rule.cost[ input.getAttribute( 'data-cost' ) ] = input.value;
		} );
		$$( '[data-step]', card ).forEach( function ( row ) {
			var step = {};
			$$( '[data-key]', row ).forEach( function ( input ) {
				step[ input.getAttribute( 'data-key' ) ] = input.value;
			} );
			rule.cost.steps.push( step );
		} );
		return rule;
	}

	/**
	 * All rules in their current order.
	 *
	 * @return {Array} Rules.
	 */
	function readRules() {
		return $$( '[data-rule]', list ).map( readRule );
	}

	/**
	 * Short summary of a rule for its header.
	 *
	 * @param {Object} rule Rule.
	 * @return {string} Summary.
	 */
	function summarize( rule ) {
		var parts = rule.conditions.map( function ( condition ) {
			var def = conditions[ condition.type ];
			var text = def ? def.label : condition.type;
			if ( undefined !== condition.min || undefined !== condition.max ) {
				text += ' ' + ( condition.min || '0' ) + ' - ' + ( condition.max || '∞' );
			} else if ( Array.isArray( condition.values ) && condition.values.length ) {
				text += ' (' + condition.values.length + ')';
			}
			return ( condition.negate ? __( 'not', 'beziworld-conditional-shipping-rules' ) + ' ' : '' ) + text;
		} );
		var cost = [];
		if ( rule.cost.fixed ) {
			cost.push( rule.cost.fixed + ' ' + data.currency );
		}
		if ( rule.cost.percent ) {
			cost.push( rule.cost.percent + '%' );
		}
		if ( rule.cost.steps.length ) {
			/* translators: %d: number of per unit costs. */
			cost.push( sprintf( __( '%d per unit cost', 'beziworld-conditional-shipping-rules' ), rule.cost.steps.length ) );
		}
		var action = data.actions && 'none' !== rule.action ? data.actions[ rule.action ] : '';
		return parts.join( ' & ' ) + ( cost.length ? ' → ' + cost.join( ' + ' ) : '' ) + ( action ? ' · ' + action : '' );
	}

	/**
	 * Updates numbers, summaries and the hidden field.
	 */
	function refresh() {
		$$( '[data-rule]', list ).forEach( function ( card, index ) {
			$( '[data-number]', card ).textContent = '#' + ( index + 1 );
			$( '[data-summary]', card ).textContent = summarize( readRule( card ) );
			card.classList.toggle( 'is-off', ! $( '[data-enabled]', card ).checked );
			var action = $( '[data-action-select]', card ).value;
			card.classList.toggle( 'is-nocost', 'cancel' === action || 'free' === action );
		} );
		if ( ! $( '[data-rule]', list ) ) {
			list.appendChild( el( 'p', { className: 'bw-empty bwts-no-rules', 'data-empty': '', text: __( 'No rules yet. Without rules the method is hidden or free, depending on the setting above.', 'beziworld-conditional-shipping-rules' ) } ) );
		} else {
			$$( '[data-empty]', list ).forEach( function ( node ) {
				node.remove();
			} );
		}
	}

	var dragging = null;

	/**
	 * Enables dragging a card by its grip.
	 *
	 * @param {Element} card Card.
	 * @param {Element} grip Grip.
	 */
	function bindDrag( card, grip ) {
		grip.addEventListener( 'mousedown', function () {
			card.setAttribute( 'draggable', 'true' );
		} );
		card.addEventListener( 'dragstart', function ( event ) {
			dragging = card;
			card.classList.add( 'is-dragging' );
			event.dataTransfer.effectAllowed = 'move';
			event.dataTransfer.setData( 'text/plain', card.getAttribute( 'data-id' ) );
		} );
		card.addEventListener( 'dragend', function () {
			card.classList.remove( 'is-dragging' );
			card.removeAttribute( 'draggable' );
			dragging = null;
			refresh();
		} );
		card.addEventListener( 'dragover', function ( event ) {
			if ( ! dragging || dragging === card ) {
				return;
			}
			event.preventDefault();
			var box = card.getBoundingClientRect();
			var after = event.clientY > box.top + box.height / 2;
			list.insertBefore( dragging, after ? card.nextSibling : card );
		} );
	}

	list.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-act]' );
		if ( ! button ) {
			return;
		}
		var card = button.closest( '[data-rule]' );
		var act = button.getAttribute( 'data-act' );
		if ( 'remove-condition' === act ) {
			var rows = $$( '[data-condition]', card );
			if ( rows.length > 1 ) {
				button.closest( '[data-condition]' ).remove();
			} else {
				var fresh = conditionRow( { type: 'always' } );
				rows[ 0 ].replaceWith( fresh );
			}
		} else if ( 'add-condition' === act ) {
			$( '[data-conditions]', card ).appendChild( conditionRow( { type: 'weight' } ) );
			enhance();
		} else if ( 'add-step' === act ) {
			$( '[data-steps]', card ).appendChild( stepRow( { basis: 'weight', per: '1', mode: 'started' } ) );
		} else if ( 'remove-step' === act ) {
			button.closest( '[data-step]' ).remove();
		} else if ( 'duplicate' === act ) {
			var copy = readRule( card );
			copy.id = ruleId();
			/* translators: %s: name of the copied method or rule. */
			copy.label = copy.label ? sprintf( __( '%s (copy)', 'beziworld-conditional-shipping-rules' ), copy.label ) : '';
			card.after( ruleCard( copy ) );
			enhance();
		} else if ( 'delete' === act ) {
			if ( window.confirm( __( 'Delete this rule?', 'beziworld-conditional-shipping-rules' ) ) ) {
				card.remove();
			}
		} else if ( 'up' === act && card.previousElementSibling ) {
			list.insertBefore( card, card.previousElementSibling );
			button.focus();
		} else if ( 'down' === act && card.nextElementSibling ) {
			list.insertBefore( card.nextElementSibling, card );
			button.focus();
		} else if ( 'collapse' === act ) {
			setCollapsed( card, ! card.classList.contains( 'is-collapsed' ) );
		}
		refresh();
	} );

	/**
	 * Collapses or expands a card.
	 *
	 * @param {Element} card      Card.
	 * @param {boolean} collapsed State.
	 */
	function setCollapsed( card, collapsed ) {
		card.classList.toggle( 'is-collapsed', collapsed );
		var button = $( '[data-act="collapse"]', card );
		button.setAttribute( 'aria-expanded', collapsed ? 'false' : 'true' );
		button.textContent = collapsed ? __( 'Show', 'beziworld-conditional-shipping-rules' ) : __( 'Hide', 'beziworld-conditional-shipping-rules' );
	}

	list.addEventListener( 'change', refresh );
	list.addEventListener( 'input', function ( event ) {
		if ( event.target.matches( '[data-label], [data-cost], [data-key]' ) ) {
			refresh();
		}
	} );

	$( '[data-add-rule]', editor ).addEventListener( 'click', function () {
		var card = ruleCard( { conditions: [ { type: 'weight' } ], cost: { fixed: '' } } );
		list.appendChild( card );
		enhance();
		refresh();
		$( '[data-label]', card ).focus();
	} );
	$( '[data-collapse-all]', editor ).addEventListener( 'click', function () {
		$$( '[data-rule]', list ).forEach( function ( card ) {
			setCollapsed( card, true );
		} );
	} );
	$( '[data-expand-all]', editor ).addEventListener( 'click', function () {
		$$( '[data-rule]', list ).forEach( function ( card ) {
			setCollapsed( card, false );
		} );
	} );

	( data.rules || [] ).forEach( function ( rule ) {
		var card = ruleCard( rule );
		list.appendChild( card );
		if ( ( data.rules || [] ).length > 6 ) {
			setCollapsed( card, true );
		}
	} );
	enhance();
	refresh();

	editor.addEventListener( 'submit', function () {
		$( '[data-rules-json]', editor ).value = JSON.stringify( readRules() );
	} );

	/* ------------------------------------------------------------------ */
	/* Test calculator                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Configuration currently in the form, without saving it.
	 *
	 * @return {Object} Configuration.
	 */
	function readConfig() {
		var config = {};
		new window.FormData( editor ).forEach( function ( value, name ) {
			var match = /^config\[([a-z_]+)\]$/.exec( name );
			if ( match ) {
				config[ match[ 1 ] ] = value;
			}
		} );
		config.rules = readRules();
		return config;
	}

	/**
	 * Renders the test result.
	 *
	 * @param {Element} box Result container.
	 * @param {Object}  res Response.
	 */
	function renderResult( box, res ) {
		box.textContent = '';
		var debug = res.debug || {};
		/* translators: %s: shipping cost. */
		var head = debug.available ? sprintf( __( 'Cost: %s', 'beziworld-conditional-shipping-rules' ), debug.cost ) : __( 'The method is not available for this cart.', 'beziworld-conditional-shipping-rules' );
		box.appendChild( el( 'p', { className: 'bwts-test-result__head', text: head } ) );
		if ( debug.reason ) {
			box.appendChild( el( 'p', { text: debug.reason } ) );
		}
		if ( debug.free ) {
			box.appendChild( el( 'p', { text: debug.free } ) );
		}
		var facts = el( 'ul', { className: 'bwts-facts' } );
		Object.keys( debug.summary || {} ).forEach( function ( key ) {
			facts.appendChild( el( 'li', null, [ key + ': ', el( 'strong', { text: debug.summary[ key ] || '-' } ) ] ) );
		} );
		box.appendChild( facts );
		( debug.parts || [] ).forEach( function ( part ) {
			if ( part.label ) {
				box.appendChild( el( 'p', { className: 'bwts-subtitle', text: part.label + ': ' + part.cost } ) );
			}
			var ol = el( 'ol', { className: 'bwts-trace' } );
			part.rules.forEach( function ( rule ) {
				var li = el( 'li', { className: rule.matched ? 'is-match' : '' }, [
					/* translators: %d: rule number. */
					( rule.label || sprintf( __( 'Rule %d', 'beziworld-conditional-shipping-rules' ), rule.index ) ) + ': ',
					el( 'em', { text: rule.status } ),
					rule.cost ? ' (' + rule.cost + ')' : '',
				] );
				if ( rule.conditions.length ) {
					var ul = el( 'ul' );
					rule.conditions.forEach( function ( c ) {
						ul.appendChild( el( 'li', { className: c.ok ? 'is-ok' : 'is-fail', text: ( c.ok ? '✓ ' : '✗ ' ) + c.label + ( c.observed ? ': ' + c.observed : '' ) } ) );
					} );
					li.appendChild( ul );
				}
				ol.appendChild( li );
			} );
			box.appendChild( ol );
		} );
	}

	var tester = $( '[data-tester]', editor );
	if ( tester && window.wp && window.wp.apiFetch ) {
		$( '[data-run-test]', tester ).addEventListener( 'click', function () {
			var box = $( '[data-test-result]', tester );
			var value = function ( key ) {
				var input = $( '[data-test="' + key + '"]', tester );
				return input ? input.value.trim() : '';
			};
			var items = value( 'products' ).split( ',' ).map( function ( part ) {
				var bits = part.trim().split( ':' );
				if ( ! bits[ 0 ] ) {
					return null;
				}
				var numeric = /^\d+$/.test( bits[ 0 ] );
				return { product_id: numeric ? parseInt( bits[ 0 ], 10 ) : 0, sku: numeric ? '' : bits[ 0 ], quantity: bits[ 1 ] ? parseFloat( bits[ 1 ] ) : 1 };
			} ).filter( Boolean );
			box.textContent = __( 'Calculating...', 'beziworld-conditional-shipping-rules' );
			window.wp.apiFetch( {
				path: data.restPath + '/methods/' + data.instance + '/simulate',
				method: 'POST',
				data: {
					items: items,
					country: value( 'country' ),
					postcode: value( 'postcode' ),
					city: value( 'city' ),
					coupons: value( 'coupons' ) ? value( 'coupons' ).split( ',' ) : [],
					roles: [ value( 'role' ) || 'guest' ],
					config: readConfig(),
				},
			} ).then( function ( res ) {
				renderResult( box, res );
			} ).catch( function ( error ) {
				box.textContent = error && error.message ? error.message : __( 'The calculation failed.', 'beziworld-conditional-shipping-rules' );
			} );
		} );
	}
}() );
