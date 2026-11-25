=== Checkout Field Visibility for eCommerce ===
Contributors: zamartz
Donate link: https://bt.zamartz.com/WooChecFielVis
Tags: checkout field, ecommerce, billing, shipping, checkout block
Requires at least: 7.0
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 11.3
WC tested up to: 11.3
Stable tag: 4.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Hides WooCommerce billing and shipping fields at checkout, on the classic checkout and the Checkout block.

== Description ==

Checkout Field Visibility for eCommerce hides the billing and shipping fields your shop does not need, such as the company or the second address line, with no code.

What the free plugin does:

* One rule set for billing fields and one for shipping fields.
* Each rule set hides any of: first name, last name, email address, phone number, company, address lines 1 and 2, country, state or region, city and postal code.
* Each rule set can have an order total condition (less than, greater than, less than or equal to, greater than or equal to, or equal to an amount), or no condition, so it is always used.
* Works on the classic (shortcode) checkout and on the Checkout block. A hidden field is also removed when the order is placed, not only hidden on the page.
* Settings under WooCommerce > Settings > Billing and WooCommerce > Settings > Shipping > Shipping Field Visibility, and the same settings under ZAMARTZ > Settings > Plugins. Administrators and WooCommerce Shop Managers can change them.

= Paid add-on =

A separate paid add-on, from [zamartz.com](https://zamartz.com/product/checkout-field-visibility-for-woocommerce/), adds:

* More rule sets for each section, with a priority and "Stop other rules".
* More conditions: order subtotal, shipping amount, tax amount, customer roles, products, product variations, product categories and coupons.
* Making fields required or optional.
* Hiding the whole billing or shipping section on the Checkout block.
* Hiding the terms and conditions box, hiding or requiring "Create an account", and requiring the customer to be signed in.
* Messages shown at checkout when a rule set applies.
* Import from the older WooCommerce Hide Billing Fields plugin.

The free plugin works fully without it.

= What this plugin sends =

Nothing, unless the site owner says yes to "Share anonymous events for ZAMARTZ plugins" (asked once in the admin, and changed any time under ZAMARTZ > Settings > General). With a yes, it sends an anonymous event to zamartz.com when the plugin is activated, deactivated (with the reason picked, if any) or deleted: the plugin's name, the event, and a one-way code made from the site's address (not the address itself). No email, user, order or shop data is sent. With the same yes, the ZAMARTZ dashboard loads news from zamartz.com once a day. Zamartz's privacy policy: https://zamartz.com/privacy-policy/

== Installation ==

1. Install and activate WooCommerce.
1. Install this plugin from Plugins > Add New, or upload the plugin folder to /wp-content/plugins/, and activate it.
1. Go to WooCommerce > Settings > Billing (or WooCommerce > Settings > Shipping > Shipping Field Visibility), turn on "Hide billing fields" (or "Hide shipping fields"), tick the fields to hide, choose a condition if you want one, and save.

== Frequently Asked Questions ==

= What is in the free plugin? =

One billing rule set and one shipping rule set, each hiding any fields, with an order total condition or none, on both checkouts.

= What does the paid add-on add? =

See "Paid add-on" above, and the [product page](https://zamartz.com/product/checkout-field-visibility-for-woocommerce/).

= Does it work with the Checkout block? =

Yes. The Checkout block uses one field setup for its billing and shipping forms. When a field is hidden in one form only, the plugin hides it there with a small script and empties it on the server when the order is placed.

= How do I remove the dashboard ads? =

They are not shown on sites with an active paid add-on license, and each box can be closed.

== Screenshots ==

1. The billing rule set under WooCommerce > Settings > Billing.
2. The same settings under ZAMARTZ > Settings > Plugins.

== Changelog ==

= 4.0.2 =

* WordPress.org Plugin Check fixes: escaping at the point of output, direct file access protection; no change in behaviour.
* Shared ZAMARTZ admin 2.4.3.
* Security hardening for WordPress.org's plugin check: every file now refuses to run when opened directly, the messages a checkout refusal sends are escaped (the Checkout block shows them exactly as before), the admin notice is escaped where it is printed, and the Checkout block's hiding style is handed to WordPress instead of being printed by the plugin.
* Fixed (with the paid add-on): a field a rule set makes required that the store hides (such as Company on the Checkout block) is now shown in that address form, so the order can be placed.
* Changed: the plugin no longer creates a global variable for itself.
* Shorter upgrade notices, within WordPress.org's 300-character limit.
* The changes of 4.0.0 and earlier moved to changelog.txt, to keep this readme within WordPress.org's size limit.

= 4.0.1 =

* New plugin icon, banners and ZAMARTZ dashboard picture.
* New: on the Checkout block, screen readers are told when fields are no longer needed or are needed again after a cart change.
* Changed: on the Checkout block, a field a cart change would hide stays until the shopper leaves it, so it never disappears while being typed in.
* Fixed: the Checkout block on a page other than the shop's checkout page now hides fields in the browser too.
* Changed: a rule set saved with an operator that does not fit its condition is no longer used at checkout until you choose an operator on the settings screen. Earlier versions used such a rule set on every order (list conditions) or never (amount conditions). The settings screen says which rule sets need an operator, and ZAMARTZ > Status counts them.
* Fixed: saving the settings without changing them no longer changes a stored amount or operator. An operator that does not fit the rule set's condition is now shown as such instead of the first choice, and it is not kept when you change the condition.
* The translation template file is no longer empty.
* Removed the one-time notice about the paid add-on.
* Changed: a rule set whose saved condition this plugin does not check now says so in plain words, without naming the paid add-on.
* Removed the "Paid add-on" row from the plugin's table on ZAMARTZ > Status (the add-on adds its own rows when it is installed).

= Earlier versions =

See changelog.txt in the plugin folder.

== Upgrade Notice ==

= 4.0.2 =
Security hardening for WordPress.org's plugin check. Nothing to do; your settings are unchanged.

= 4.0.1 =
New images and better Checkout block accessibility. A rule set whose operator does not fit its condition is no longer used until you choose an operator on the settings screen. Your saved settings are not changed.

= 4.0.0 =
Paid features move to a separate paid add-on from zamartz.com; your rule sets and license are kept. Licensed sites: install the add-on before updating. "Stop other rules" now stops only when its own rule set applies.
