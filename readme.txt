=== CartBond – COD Advance Payment for WooCommerce ===
Contributors: pluginnest
Tags: cash on delivery, advance payment, cod, partial payment, deposit
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Ask cash on delivery buyers to pay a small advance online. The rest is paid in cash on delivery. Fewer refused parcels.

== Description ==

A buyer who pays even a small part of the order online really wants the parcel. CartBond adds a payment method, **Cash on delivery with advance**: the buyer pays an advance now with any online payment method you already use, and the rest in cash when the parcel arrives.

= How it works =

1. At checkout the buyer picks "Cash on delivery with advance" and sees how much to pay now and how much on delivery.
2. After Place order, they pay the advance with one of your online payment methods, or by bank transfer.
3. Once the advance is paid, the order moves to Processing. The order shows "Pay on delivery" with the rest, so your courier collects only that amount.
4. If the advance is not paid, WooCommerce cancels the order after your "Hold stock" minutes, and the stock goes back.

= How much to ask =

* A part of the order total, for example 20%.
* A fixed amount, for example Rs 500 on every order.
* The delivery fee: the buyer pays the delivery now and the products on delivery.
* Only for orders from an amount you choose. Smaller orders stay plain cash on delivery.

= Plain cash on delivery: hide it or keep it =

Make the advance required (cash on delivery without an advance is hidden), or keep both and let the buyer choose.

= Clear for the buyer and for you =

* The buyer sees "Paid now" and "Pay on delivery" on the thank-you page, in My Account and in the order emails.
* Bank transfer advances show your bank details. The order waits until you press **Mark advance as received**.
* On every order, a small box shows the advance, its state and a link to it. An **Advance** column on the orders list shows which orders are paid.
* You choose which payment methods can take the advance, and you can change every text the buyer sees.

= Works with your shop =

* Classic checkout and the block checkout.
* WooCommerce order tables (HPOS) and the classic order screen.
* Any payment method that can take an online payment, plus bank transfer.
* Translation ready. No outside services, no tracking.

= Pro =

[CartBond Pro](https://oneclickorderpro.com/cartbond/) is a separate add-on with: rules for which products, categories, cities or buyers need an advance, a bigger advance for risky buyers (with CartFence), a discount for buyers who pay in full, a payment receipt upload for bank transfers, a reminder email and your own wait time, and a report. The free plugin works fully on its own.

== Installation ==

1. Go to **Plugins → Add New**, search for "CartBond" and click **Install**, then **Activate**.
2. Go to **WooCommerce → CartBond**, switch on "Offer it at checkout" and choose how much to ask.
3. Make sure at least one online payment method or bank transfer is switched on in **WooCommerce → Settings → Payments**.

WooCommerce must be installed and active.

== Frequently Asked Questions ==

= How is the advance paid? =

With any online payment method you have switched on in WooCommerce, or by bank transfer. On the CartBond settings page you can choose which ones. Cash on delivery is never offered for the advance.

= Why does the advance show as its own order? =

The advance is a small order of its own, linked to the buyer's order, so any payment method can take it. It sends no emails of its own and is hidden from the buyer's My Account. In WooCommerce Analytics it counts as a separate order.

= What if the buyer does not pay the advance? =

Their order waits. WooCommerce cancels unpaid orders after the "Hold stock (minutes)" time in **WooCommerce → Settings → Products → Inventory**, when "Manage stock" is on. CartBond then cancels the buyer's order too. If the payment arrives later, the order comes back.

= How do I refund an advance? =

Open the advance order from the box on the buyer's order and refund it there, like any other payment. If you cancel an order whose advance was paid, CartBond adds a note to remind you.

= What does my courier collect? =

The order total. A line "Advance payment" takes the advance off the total, so the total is exactly what is left to pay.

= Do I need CartFence? =

No. CartBond works on its own. CartBond Pro can use CartFence's buyer history to ask risky buyers for a bigger advance.

= What happens to the data when I delete the plugin? =

Your orders are never touched. CartBond's settings stay, unless you tick "Remove the settings" on the Help tab before you delete the plugin.

== Screenshots ==

1. Cash on delivery with advance at checkout.
2. The page where the buyer pays the advance.
3. The thank-you page: paid now and pay on delivery.
4. The advance box on an order.
5. The settings page.

== Changelog ==

= 1.0.0 =
* First release.
