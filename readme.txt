=== DROVNE Cart Recovery and Order Preparation for WooCommerce ===
Contributors: drovne
Tags: woocommerce, abandoned cart, cart recovery, checkout, consent
Requires at least: 7.0
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Recovers abandoned WooCommerce carts with reminder emails, and lets you prepare a cart for a customer to review and order.

== Description ==

DROVNE Cart Recovery and Order Preparation for WooCommerce is an independent plugin. It is not affiliated with or endorsed by Automattic, WooCommerce or the WordPress Foundation.

One plugin for the two ways a cart comes back to your shop: the carts customers leave behind, and the carts you prepare for a customer who asked by phone, by email or at the counter. Both are reopened with a signed link, both are followed until they become an order, and both stay in your own database.

= Carts customers leave behind =

* Saves the cart of every customer whose email is known: logged-in customers, and guests as soon as they type their email at checkout. Carts without an email are never stored.
* Works with the block checkout and the classic checkout.
* An optional, unticked consent box under the email field. The time the customer ticks it is recorded, and removed if they untick it.
* A background job, through WooCommerce's Action Scheduler, marks idle carts as abandoned, lets old ones expire and deletes carts after the period you choose.
* Up to three reminder emails for each abandoned cart, at the hours you choose. They are WooCommerce emails: they use your email template, can be edited under WooCommerce > Settings > Emails and go out through whatever sends your other emails.
* Each reminder carries a signed link that puts the products back in the cart on any device and fills in the email at checkout. A visitor who already has other products chooses whether to replace or add.
* A link to stop reminders in every email, plus the one-click unsubscribe headers that mail programs understand (RFC 8058). The opt-out list keeps a one-way hash, not the address.
* An optional discount from the reminder you choose, as a WooCommerce coupon limited to the customer's email and to one use.

= Carts you prepare =

* Choose a registered customer or type an email, search products and variations, set quantities, a message and how long the link works.
* Agreed prices per line. The price is read from your database at every calculation, never from the browser, and only for the customer who opened the link.
* A discount as a WooCommerce coupon limited to the customer's email and to one use, applied by the link.
* Optional stock reservation: other customers cannot buy the reserved units until the customer orders, the link expires or you cancel the cart. It uses WooCommerce's own count of held stock, so cart checks and checkout respect it.
* Send it by email, or copy the link for WhatsApp, a text message or a chat.
* The customer opens it on the cart page, sees your message, can change it, and orders through the normal checkout. Registered customers also see a notice in the shop and in My Account.
* Turn an abandoned cart into a prepared one in one click, to adjust it and send it back.

= For the shop =

* An overview with what is open right now and what happened in the last 7, 30 or 90 days: carts abandoned, recovered, recovery rate, recovered revenue, prepared carts ordered.
* A list of every cart, with filters, and a page for each cart with its products and a timeline of what happened.
* Orders are marked with the cart they came from, so you can find them later.
* Exports and erases saved carts through the WordPress privacy tools.
* Works with High-Performance Order Storage and with the legacy order tables.
* English and Italian included.
* The whole plugin is free. There is no paid version.

= Privacy and external services =

This plugin does not contact any external service and does not track visitors. Saved carts stay in your database. Emails go out through your site, like WooCommerce's own emails. The plugin suggests a paragraph for your privacy policy under Settings > Privacy.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate this plugin from Plugins > Add New.
3. Open Cart Recovery > Settings to review the consent box, the reminders and the timing.
4. Optional: edit the text of the "Cart reminder" and "Prepared cart" emails under WooCommerce > Settings > Emails.

== Frequently Asked Questions ==

= When is a cart abandoned? =

After the number of minutes without changes set in Cart Recovery > Settings (60 by default). If the customer comes back, the cart is in progress again. Abandoned carts expire after 14 days and every cart is deleted after 90 days, both adjustable.

= Who receives reminders? =

Only customers of abandoned carts who ticked the consent box, unless you turn the box off. Nobody on the opt-out list, and nobody whose cart became an order. Set the number of reminders, from 0 to 3, in Cart Recovery > Settings.

= Which carts are saved? =

Only carts with at least one product whose customer is logged in or has typed an email at checkout. On the classic checkout without the consent box, the email arrives with the address fields, as WooCommerce sends them.

= Can a customer change the price of a prepared cart? =

No. The cart item carries only the number of the cart and of the line. The price comes from your database, and only while the cart is open and opened through its link. A product removed and added again has the shop price.

= Does the shop page show the reserved stock? =

The product page shows the stock number as WooCommerce keeps it, as it does for its own holds during payment. The reservation is enforced in the cart and at checkout.

= Does this plugin make my shop legally compliant? =

No plugin can make a shop fully compliant. This plugin helps: it gives you a consent box, a record of when consent was given, an opt-out list, a stop link in every reminder and tools to export and erase saved carts. Whether you need consent, and what the box must say, depends on the law that applies to your shop, and that stays your responsibility.

= What happens to my data when I uninstall the plugin? =

By default the saved carts and the settings are kept. Turn on "Data on uninstall" in the settings to delete them on uninstall. What the plugin saved on orders (the cart number and the consent answer) stays with the orders.

== Screenshots ==

1. The overview: what is open right now and what happened in the period.
2. Every cart in one list, with filters.
3. One cart with its timeline, from saved to ordered.
4. Preparing a cart: agreed price, discount and stock reservation.
5. Settings for reminder emails and timing.
6. The consent box under the email field of the block checkout.
7. A reminder email with the link that reopens the cart.
8. A prepared cart opened by the customer, with the agreed price and the coupon applied.

== Changelog ==

= 0.1.0 =
* First version: saved carts, consent box, abandoned and expired carts, reminder emails with recovery and stop links, recovered orders, carts prepared by the shop with agreed prices, coupons and stock reservation, retention, opt-out list, overview, cart list and cart timeline, privacy tools.

== Upgrade Notice ==

= 0.1.0 =
First version.
