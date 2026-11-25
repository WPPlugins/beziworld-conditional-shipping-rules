# Beziworld Conditional Shipping Rules: developer notes

All hooks use the `bwts/` prefix. Services are available through `bwts()`:
`conditions()`, `contexts()`, `calculator()`, `methods()`, `rates()`, `currency()`, `transfer()`.
Every service can be replaced with the `bwts/service/<name>` filter.

## Data model

* Method id: `bwts_table_rate`. Any number of instances per shipping zone.
* The configuration of an instance is stored in the WooCommerce instance option
  `woocommerce_bwts_table_rate_<instance>_settings` under the key `bwts_config`, next to
  `title` and `tax_status` edited in the zone modal.
* A rule: `id`, `enabled`, `label`, `match` (`all` or `any`), `conditions` (list of
  `{ type, ...parameters, negate? }`), `cost` (`fixed`, `percent`, `min`, `max`, `steps`), `action`
  (`none`, `stop`, `free`, `cancel`).
* A step: `amount`, `per`, `basis` (`weight`, `quantity`, `lines`, `value`, `volume`), `mode`
  (`started`, `full`, `exact`), `above`.

## Adding a condition

```php
add_filter( 'bwts/conditions', function ( $conditions ) {
	$conditions['my_condition'] = new \Beziworld\TableRateShipping\Rules\CallbackCondition(
		array(
			'id'       => 'my_condition',
			'label'    => __( 'My condition', 'my-addon' ),
			'group'    => 'cart',
			'fields'   => array(
				array( 'key' => 'min', 'type' => 'number', 'label' => __( 'Minimum', 'my-addon' ) ),
			),
			'matches'  => function ( array $params, \Beziworld\TableRateShipping\Rules\Context $context ) {
				return $context->quantity() >= (float) $params['min'];
			},
			'observed' => function ( array $params, $context ) {
				return (string) $context->quantity();
			},
		)
	);
	return $conditions;
} );
```

Field types: `number`, `select` (with `options`), `multiselect` (with `source`: `classes`, `categories`,
`tags`, `products`, `roles`, `stock`, `days`, or your own source added with `bwts/editor_sources`),
`text`, `textarea`, `time`, `date`. Any class implementing `ConditionInterface` works as well.

## Filters

| Filter | Purpose |
|---|---|
| `bwts/conditions` | Register or replace conditions |
| `bwts/condition_groups` | Groups of the condition list in the editor |
| `bwts/editor_sources` | Option lists of multiselect fields |
| `bwts/cost_bases` | Bases of per unit costs; return the amount with `bwts/basis_amount` |
| `bwts/basis_amount` | Amount of a custom basis for a context |
| `bwts/context_item` | One normalised cart item (weight of bundles, composite products) |
| `bwts/context_items` | All items of a package |
| `bwts/context_shared` | Destination, coupons, roles, time and currency rate of a package |
| `bwts/condition_matches` | Result of one condition |
| `bwts/rule_matches` | Whether a rule applies |
| `bwts/rule_cost` | Cost of a matching rule |
| `bwts/calculation_result` | Final result (availability, cost, free shipping, trace) |
| `bwts/rate_args` | Arguments passed to `add_rate()` |
| `bwts/rates_after_hiding` | Rates left after "hide other methods" |
| `bwts/pickup_methods` | Method ids kept in the "except local pickup" mode |
| `bwts/free_shipping_notice` | Data of the free shipping notice |
| `bwts/currency_rate` | Rate from the store currency to the cart currency |
| `bwts/debug_active` | Whether the debug view is shown |
| `bwts/method_defaults`, `bwts/sanitize_method`, `bwts/sanitize_rule` | Configuration defaults and sanitising |
| `bwts/default_settings`, `bwts/sanitize_settings` | Global settings |
| `bwts/admin_tabs`, `bwts/admin_script_data` | Admin screen |
| `bwts/capability` | Capability of screens, forms and REST routes (default `manage_woocommerce`) |
| `bwts/template_path`, `bwts/locate_template` | Template overrides |
| `bwts/is_pro` | Lets add-ons announce themselves; the plugin never limits features with it |

## Actions

`bwts/loaded`, `bwts/upgraded`, `bwts/method_saved`, `bwts/before_template`, `bwts/after_template`,
`bwts/admin/after_tab`.

## Templates

Copy a file from `templates/` to `yourtheme/beziworld-conditional-shipping-rules/` keeping the
relative path: `front/free-shipping-notice.php`, `front/rate-details.php`, `front/debug.php` and every
admin view.

## Store API

The cart response carries `extensions.bwts` with `notice` (state, message, percent, bar, button,
shop_url, shop_label), `cart`, `checkout` (where the notice is shown) and `debug` (only for users
who can manage the rules while debug mode is on).

## REST API (`bwts/v1`, capability required)

* `GET /methods`, `POST /methods` (`zone_id`, `config`)
* `GET|PUT|DELETE /methods/<id>`
* `POST /methods/<id>/simulate` (`items` [{product_id or sku, quantity}], `country`, `state`,
  `postcode`, `city`, `coupons`, `roles`, optional unsaved `config`)
* `GET /export?instances=1,2&format=json|csv`, `POST /import` (`content`, `target` zone, original or
  replace, `id`, `enabled`)
* `GET /conditions`, `GET|PUT /settings`

## WP-CLI

```
wp bwts list
wp bwts add <zone> [--title=<title>]
wp bwts simulate <instance> --products=12:2,SKU-1 [--country=PL] [--postcode=30-001] [--coupons=a,b] [--roles=customer]
wp bwts export [<instance>...] [--format=json|csv] [--save]
wp bwts import <file> [--zone=<id>|--replace=<instance>|--original-zones] [--enable]
wp bwts migrate [--dry-run] [--enable]
```
