# Beziworld - Payment Rules for WooCommerce: developer reference

The plugin is built as a core that other plugins extend. Every decision goes
through registries, filters and actions, so an add-on adds or replaces
behaviour without copying code.

## How a decision is made

1. `ContextFactory` builds an immutable `Engine\Context` from the cart, an
   order or a simulated basket. Unknown facts stay `null`; a condition on an
   unknown fact never matches.
2. `Decisions::evaluate()` runs the evaluator once per context and request
   (memoised, with a re-entrancy guard).
3. The evaluator matches rules (quick matrix first, then rules by priority)
   and applies their actions in stages: visibility, limits, fallback,
   presentation, fees.
4. `Engine\Result` carries the outcome: allowed gateways, removed gateways
   with the deciding rule, disabled gateways, fees, blocked fees, badges,
   titles, descriptions, positions, the default gateway and a trace.
5. WooCommerce integrations read the result: `GatewayFilter`, `FeeApplier`,
   `Presentation`, `Placement` (verify and reject), `Blocks` (Store API) and
   `OrderRecorder`.

## PHP filters

| Filter | Arguments | Purpose |
|---|---|---|
| `bwpr_condition_types` | `array $types` | Add or replace condition types: type key => class name or instance of `Engine\Condition\ConditionInterface`. |
| `bwpr_action_types` | `array $types` | Add action types: type => `array( 'stage' => ..., 'sanitize' => callable )`. |
| `bwpr_evaluator` | `EvaluatorInterface $evaluator` | Replace the whole evaluator. |
| `bwpr_pre_evaluate` | `null, Context, array $available` | Return a `Result` to short-circuit the evaluation. |
| `bwpr_evaluation_result` | `Result, Context, array $available` | Change the result after evaluation. |
| `bwpr_rules` | `array $rules` | Rules used for evaluation, including the compiled quick matrix. |
| `bwpr_context_data` | `array $data, int $user_id` | Facts before the context is built; put custom facts under `extra`. |
| `bwpr_allowed_gateways` | `array $ids, Result, Context` | Gateway ids shown to the customer, in display order. |
| `bwpr_surcharge_policy_settings` | `array $settings` | Types, restricted types and caps of the surcharge restriction. |
| `bwpr_business_fields` | `array $fields` | Checkout fields that hold a VAT number. |
| `bwpr_is_valid_vat_number` | `bool $valid, string $value, string $country, string $field` | Accept or refuse the number that makes a customer a business. |
| `bwpr_counted_order_statuses` | `array $statuses, int $user_id` | Order statuses counted as previous orders; every status except drafts by default. |
| `bwpr_currency_rate` | `float $rate, string $base, string $active` | Rate from the store currency to the current currency. |
| `bwpr_language` | `string $language` | Current language code. |
| `bwpr_languages` | `array $languages` | Languages offered by the language condition. |
| `bwpr_sanitize_rule` | `array $rule, array $raw` | Sanitised rule before storage. |
| `bwpr_sanitize_condition` | `array $condition, array $raw` | Sanitised condition. |
| `bwpr_sanitize_action` | `array $action, array $raw` | Sanitised action. |
| `bwpr_sanitize_settings` | `array $settings, array $raw` | Sanitised settings. |
| `bwpr_template_path` | `string $path` | Theme folder for template overrides. |
| `bwpr_locate_template` | `string $file, string $name` | Template file used for rendering. |
| `bwpr_enqueue_frontend_styles` | `bool $enqueue` | Return false to drop the front-end stylesheet. |
| `bwpr_payment_methods_list` | `array $methods` | Methods shown by the shortcode, block and Elementor widget. |
| `bwpr_block_checkout_notes` | `array $notes, Result` | Texts shown below the payment methods of the checkout block: `methods`, `heading`, `unavailable`. |
| `bwpr_blocks_payment_method_names` | `array $names` | Checkout block client names mapped to gateway ids. |
| `bwpr_admin_schema` | `array $schema` | Choices sent to the admin screen. |
| `bwpr_diagnostics` | `array $issues` | Configuration issues shown under Tools. |

## PHP actions

| Action | Arguments | When |
|---|---|---|
| `bwpr_apply_action` | `string $stage, array $action, array $rule, Context, Result` | An action of a type registered through `bwpr_action_types` runs. |
| `bwpr_rules_saved` | `array $rules, int $revision` | Rules were saved. |
| `bwpr_matrix_saved` | `array $matrix` | The quick matrix was saved. |
| `bwpr_settings_saved` | `array $settings` | Settings were saved. |
| `bwpr_order_recorded` | `WC_Order $order` | A placed order was added to the report. |
| `bwpr_rest_routes` | `string $namespace` | REST routes are registered; add your own under the same namespace. |

## Adding a condition

```php
add_filter( 'bwpr_condition_types', function ( array $types ) {
	$types['loyalty_tier'] = My_Loyalty_Condition::class;
	return $types;
} );
```

`My_Loyalty_Condition` implements `Beziworld\PaymentRules\Engine\Condition\ConditionInterface`
or extends `SetCondition` / `NumberCondition`. Its `kind()` (`set`, `number`,
`bool`, `time`, `date`) decides how the value is sanitised and which editor
the admin screen shows. Put the fact it needs into the context with
`bwpr_context_data` under `extra`.

## Adding an action

```php
add_filter( 'bwpr_action_types', function ( array $types ) {
	$types['note'] = array(
		'stage'    => 'presentation',
		'sanitize' => function ( array $raw ) {
			return array( 'gateways' => array_map( 'sanitize_key', (array) ( $raw['gateways'] ?? array() ) ), 'text' => sanitize_text_field( $raw['text'] ?? '' ) );
		},
	);
	return $types;
} );

add_action( 'bwpr_apply_action', function ( $stage, $action, $rule, $context, $result ) {
	if ( 'note' === $action['type'] ) {
		$result->extra['notes'][] = $action['text'];
	}
}, 10, 5 );
```

## Admin screen extension points (wp.hooks)

The admin application is plain `wp.element` without a build step. Every list
and editor passes through a `wp.hooks` filter named `bwpr.admin.<name>`:

| Filter | Value | Purpose |
|---|---|---|
| `bwpr.admin.tabs` | `[{ id, label, render( props ) }]` | Add a tab. `props` holds `schema`, `settings`, `saveSettings`, `notify` and `h`. |
| `bwpr.admin.conditionGroups` | groups of condition types | Place a condition type in the picker. |
| `bwpr.admin.conditionLabels` | `{ type: label }` | Label of a condition type. |
| `bwpr.admin.conditionOptions` | options or null, type, schema | Choices of a set condition. |
| `bwpr.admin.conditionEditor` | null, `{ condition, set, schema, id, h }` | Return an element to replace the editor body. |
| `bwpr.admin.conditionSummary` | null, condition, schema | Text shown in the rule list. |
| `bwpr.admin.newCondition` | condition, type | Default values of a new condition. |
| `bwpr.admin.actionLabels` | `{ type: label }` | Label of an action type. |
| `bwpr.admin.actionEditor` | null, `{ action, set, schema, id, h }` | Return an element to replace the action details. |
| `bwpr.admin.actionSummary` | null, action, schema | Text shown in the rule list. |
| `bwpr.admin.newAction` | action, type | Default values of a new action. |
| `bwpr.admin.templates` | templates | Rule templates. |
| `bwpr.admin.previewBasket` | basket, form | Basket sent by the simulator. |
| `bwpr.admin.headerMeta` | null | Element shown next to the version. |

The action `bwpr.admin.loaded` fires with the schema once the screen loaded.
`window.bwprAdminUI` exposes the controls (`Field`, `Select`, `TextInput`,
`Switch`, `CheckList`, `Notice`, `TokenInput`, `ProductPicker`, `api`, `h`)
so add-on screens look the same.

## Beziworld Admin UI kit

`assets/admin/beziworld-admin-ui.css` is the shared design kit of Beziworld
plugins, matching beziworld.eu. All rules are scoped under `.bw-ui`, colours
are tokens (`--bw-*`) and the theme is set with `data-bw-theme` (`dark`,
`light`, `auto`). Components: header, tabs, card, button, field, input,
select, switch, checklist, badge, notice, table, matrix, empty state, footer.

## REST API

Namespace `beziworld-payment-rules/v1`, capability `manage_woocommerce`:
`GET|PUT /rules` (with `revision`, 409 on conflict), `GET|PUT /matrix`,
`GET|PUT /settings`, `GET /schema`, `GET /products`, `POST /preview`,
`GET /diagnostics`, `GET /report`, `GET /export`, `POST /import`.

## Store API

The cart response carries `extensions.bwpr.allowed`, `extensions.bwpr.revision`
and `extensions.bwpr.fee_state` (`gateway|fee total` of the totals in that
response, or `none`). The checkout block reports the chosen payment method,
including the default selection, with
`extensionCartUpdate( { namespace: 'bwpr', data: { payment_method } } )`, and
posts the fingerprint it displayed as `extensions.bwpr.fee_state` with the
order. An order whose fee differs from that fingerprint is refused; an order
posted without it is placed without any payment fee.

Payment fees are calculated only on the checkout routes, the bwpr extension
update and Store API requests that carry the header `X-BWPR-Checkout: 1`
(added by the bridge script on the checkout page). The cart and mini-cart
never show a payment fee. A headless checkout that wants the fee in its cart
totals sends the same header.

On the checkout the response also carries `extensions.bwpr.notes`: `methods`
(`id`, `name`, `badge`, `fee`, `title`, `description`) for the available payment
methods that rules describe, and `unavailable` (`id`, `title`, `notice`) with a
`heading` for the methods shown as unavailable. The plugin renders them below
the list of payment methods, because WooCommerce Blocks has no public way to
change the items of that list.

## Fee tax

A fee action stores `tax_mode`: `class` uses `tax_class`, `cart` follows the
products the way WooCommerce taxes shipping (the standard class when any product
uses it, otherwise the first class in the order of the tax settings; no tax
without taxable products). Actions without the key behave as `class`. The fact
behind it is `products_tax_class` in the context.

## WP-CLI

`wp bwpr list`, `wp bwpr export [<file>]`, `wp bwpr import <file> [--yes]`,
`wp bwpr diagnose`, `wp bwpr simulate [--shipping=] [--country=] [--total=] [--gateway=] [--products=] [--business]`,
`wp bwpr report [--days=] [--reset]`.

## Templates

| Template | Used by |
|---|---|
| `checkout/unavailable-methods.php` | Classic checkout and order-pay page, list of methods that are not available. |
| `payment-methods.php` | Shortcode, block and Elementor widget. |

Copy a template to `yourtheme/beziworld-payment-rules/` to override it.
