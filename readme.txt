=== Beziworld - Payment Rules ===
Contributors: beziworld
Tags: payment methods, payment gateways, conditional payments, cash on delivery, checkout fees
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Hide, limit, sort and rename WooCommerce payment methods by cart, shipping or customer. Add fees and discounts. Classic and block checkout.

== Description ==

Beziworld - Payment Rules decides which payment methods a customer sees at checkout and what they cost. The same rules decide in the classic checkout, the checkout block, the order-pay page and the Store API, and the server refuses a payment method a rule does not allow.

= Quick matrix =

Tick which payment methods are not available for each shipping method. Cash on delivery for parcel lockers, bank transfer for local pickup: a common setup takes a minute.

= Rules =

Every rule has conditions and actions. Conditions in a group must all match, and a rule applies when any of its groups matches.

Conditions:

* Shipping: shipping method or rate, shipping zone, shipping country, whether the order needs shipping.
* Cart: cart total (with or without discounts, tax and shipping), number of items, weight, coupons.
* Products: product, category, tag, shipping class, product type (including virtual and downloadable), stock status.
* Customer: billing country, logged in, role, number of previous orders, total spent, business customer with a VAT number.
* Store: currency, language (WPML, Polylang), day of the week, time of day, date range.

Actions:

* Hide payment methods, or show only some of them.
* Show a payment method as unavailable, with a reason the customer can read, also on the order-pay page.
* Allow a payment method only between a minimum and a maximum order amount.
* Add a fee or a discount: fixed, percentage, per item or in tiers by order amount, with a minimum, a maximum and amounts per currency. Tax it with a class you choose or like the products in the cart.
* Highlight a payment method with a badge, change its position, preselect it, or change its title and description.

= What the checkout block shows =

WooCommerce gives plugins no way to change the items in the payment list of the checkout block. The list keeps the original names, and everything else is shown in a panel right below it:

* badges, new titles and descriptions of the available payment methods,
* the fee or discount of every payment method, when you switch it on,
* payment methods that are unavailable, with the reason.

Hiding, limits, fees, position and the preselected payment method work in the block itself. The position is set when the page opens. In the classic checkout all texts appear in the payment list.

= Built for real checkouts =

* Fees are added only after the customer actually chooses a payment method, and express payment buttons never get a fee.
* When the fee changed between the moment the customer saw the total and the moment they placed the order, the order is stopped with a message instead of being charged a different amount.
* On the order-pay page only payment methods with the same fee as the order are offered, so a placed order is never repriced.
* "Number of previous orders" never counts the order being placed, so a rule for the first order does not change its mind when the customer pays.
* A fallback payment method keeps customers able to pay when the rules leave nothing.
* Every decision can be written to the WooCommerce log.

= Surcharge restriction for the EU =

EU and Polish law do not allow a consumer surcharge for most payment cards and for bank transfers in euro. The rules for other methods, such as BLIK, are less clear, so the plugin restricts them for consumers as a precaution. Assign a type to every payment method and the plugin will not charge consumers a fee for restricted types. Business customers, recognised by a correctly built VAT number (NIP check digit, EU number structure), can still be charged, and discounts are always allowed. Payment methods without a type count as restricted until you classify them.

= Tools =

* Simulator: describe an order and see which payment methods remain, which fees apply and which rule decided.
* Diagnostics: finds rules that point to removed payment or shipping methods, fees that will not be charged and settings that leave customers without a way to pay.
* Report: orders, revenue and fees per payment method.
* Ready-made rules: cash on delivery fees and free thresholds, cash on delivery for returning customers, products on backorder, heavy parcels, a bank transfer discount, bank transfer first for companies and more. Every one can be edited before you save it.
* Import and export as JSON, from the screen, from WP-CLI or through GraphQL.

= Display anywhere =

* Shortcode `[bwpr_payment_methods]`, a "Payment methods" block and an Elementor widget show which payment methods the current cart can use.
* All front-end output comes from templates a theme can override, and the small stylesheet can be switched off, so classic themes and page builders can restyle everything.

= For developers =

Every part can be extended or replaced with WordPress filters and actions: condition types, action types, the evaluator, the context, the result, the surcharge policy, the templates, the REST routes and the admin screen (through wp.hooks). See the hooks reference in docs/developers.md.

= Integrations =

* WooCommerce checkout block and Store API, classic checkout, order-pay page, HPOS.
* WPML, Polylang, WPML Multi-Currency, CURCY, Aelia Currency Switcher and WOOCS for language and currency.
* WP-CLI: `wp bwpr list`, `export`, `import`, `diagnose`, `simulate`, `report`.
* WPGraphQL: the decision for the current cart and the configuration for shop managers.

Documentation and support: https://beziworld.eu/projekty/payment-rules

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin folder to `/wp-content/plugins/` or install it from the Plugins screen, then activate it.
3. Go to WooCommerce > Payment rules.
4. Start with the quick matrix or add a rule, then check the result in the Simulator.

== Frequently Asked Questions ==

= Does it work with the checkout block? =

Yes. The block receives the decision from the server with the cart, so the available payment methods, the fees and the totals match the classic checkout. Badges, changed titles and reasons appear in a panel below the payment list, because WooCommerce does not let plugins change the list itself. You can switch the panel off.

= Can I charge a fee for card or bank transfer payments? =

Not to consumers in the EU. The surcharge restriction is on by default and blocks such fees for consumers. You can classify your payment methods, set a maximum fee for allowed types or switch the restriction off if your store is outside the EU. This is not legal advice; check the rules that apply to your store.

= How is a fee taxed? =

You enter net amounts and choose a tax class for every fee, or "Same as the products in the cart". The second option follows the way WooCommerce taxes shipping: the standard rate when any product uses it, otherwise the first class from your tax settings. Rules saved before version 1.1.0 keep their tax class. Ask your accountant which option fits your store.

= Which orders does "number of previous orders" count? =

All orders of a logged in customer except the one being placed and abandoned drafts. Cancelled and failed orders count too; a developer can change the list with the `bwpr_counted_order_statuses` filter. Guests always have 0.

= What happens if no payment method is left? =

The fallback payment method from the settings is offered. Without a fallback the customer sees the message you set, or the standard WooCommerce message.

= Will my rules be removed when I delete the plugin? =

No, unless you switch off "Keep rules and settings when the plugin is deleted". Data stored on orders is never removed.

= Can I change how the lists look in my theme? =

Copy a file from `templates/` in the plugin folder to `beziworld-payment-rules/` in your theme and edit the copy. To drop the plugin stylesheet, use `add_filter( 'bwpr_enqueue_frontend_styles', '__return_false' );`.

= Does it slow down the checkout? =

Rules are evaluated in memory once per request and cached for that request. Customer history is read only when a rule uses it.

= Where do I report a problem? =

Use the "Report a problem" form on the plugin page: https://beziworld.eu/projekty/payment-rules. Please include your WooCommerce version, the checkout you use (classic or block) and, if you can, an export of your rules from Tools.

== Screenshots ==

1. Quick matrix: choose which payment methods go with each shipping method.
2. Rule editor with conditions, actions, fees and a readable summary of every rule.
3. Surcharge restriction: payment types that consumers are never charged a fee for.
4. Simulator: describe an order and see which payment methods remain and why.
5. Report: orders, revenue and fees per payment method.
6. About the author, with an optional way to support the development.

== Changelog ==

= 1.1.1 =
* Improved: even spacing between cards, sections, fields and buttons on every screen of the plugin, also on phones.
* Improved: on narrow screens tables scroll inside their card.
* Fixed: the report table ran past the edge of its card on phones.

= 1.1.0 =
* New: the checkout block shows badges, changed titles and descriptions, fees and the reasons of unavailable payment methods in a panel below the payment list.
* New: the position of payment methods works in the checkout block.
* New: a fee can be taxed like the products in the cart. Existing rules keep their tax class.
* New: six more ready-made rules, including a cash on delivery fee that falls with the order and cash on delivery for returning customers.
* New: a tax number makes a customer a business only when it is correctly built. The check can be switched off.
* Fix: a payment method shown as unavailable can no longer be used to pay on the order-pay page, and the page shows the reason.
* Fix: "number of previous orders" counted the order being placed, so a payment method for the first order was refused when the customer paid.
* Fix: the fee next to a payment method includes tax when the cart shows prices with tax.
* Fix: a tiered discount without a label is called a discount, not a fee.
* Fix: diagnostics report tiered fees blocked by the surcharge restriction.
* Fix: the classic checkout works on any page with the shortcode, also when the main checkout page uses the block.

= 1.0.2 =
* Fix: the checkout block no longer stops responding with a "Maximum call stack size exceeded" error after an order is refused.

= 1.0.1 =
* Fix: select fields in the settings screen keep readable colours on hover, on focus and in the opened list, in both the dark and the light theme.
* Fix: links styled as buttons are no longer underlined or recoloured on hover.
* Change: the plugin name is now "Beziworld - Payment Rules".
* Change: the text domain now matches the plugin slug, beziworld-payment-rules-for-woocommerce.

= 1.0.0 =
* First release.
* "About the author" tab with the author details and an optional way to support the development, linked from the Plugins screen.

== Upgrade Notice ==

= 1.1.1 =
Even spacing on every screen of the plugin and better layouts on phones. Settings and data stay as they are.

= 1.1.0 =
Fixes unavailable payment methods on the order-pay page and rules for the first order. The checkout block now shows badges and reasons below the payment list.

= 1.0.2 =
The checkout block keeps working after a refused order.

= 1.0.1 =
Readable select fields and button links in the settings screen.

= 1.0.0 =
First release.
