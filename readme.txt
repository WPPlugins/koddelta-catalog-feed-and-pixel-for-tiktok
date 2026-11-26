=== Koddelta Catalog Feed and Pixel for TikTok ===
Contributors: koddelta
Tags: tiktok, woocommerce, product feed, tiktok pixel, tiktok shop
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

TikTok product catalog feed, TikTok Pixel and Events API for WooCommerce. No account login to break: paste your Pixel ID, add the feed URL, done.

== Description ==

**TikTok catalog feed, TikTok Pixel and Events API for WooCommerce, without the "Connect to TikTok" login that keeps failing.**

The usual complaints about TikTok plugins for WooCommerce are the same: the Connect button does nothing or ends in an error, products are "disapproved" with no reason given, settings disappear after an update, and the plugin gets in the way of product pages. This plugin has no account connection to break. It writes a standard catalog file that TikTok downloads from a URL and loads your Pixel from its ID. A status page lists the products TikTok would reject, and why, before you upload. Note that it feeds TikTok Ads catalogs and the Pixel; it does not open a TikTok Shop seller account.

= What problem does it solve? =

* "Connect" fails or ends in an error: there is nothing to connect.
* Your catalog stopped syncing and you do not know why.
* Products are disapproved and you only find out after uploading.
* Pixel events fire before cookie consent, or do not fire at all.
* The catalog IDs and the Pixel IDs do not match, so ads cannot show the right product.

= Features (free) =

* Product catalog feed (CSV) for TikTok, rebuilt daily or hourly in the background in batches of 200, so large stores do not time out.
* Variable products: one row per variation with a shared group ID.
* TikTok Pixel with ViewContent, AddToCart, InitiateCheckout and Purchase events. Works with the classic checkout and the block checkout.
* Events API: the Purchase event is also sent from your server with the same event ID as the Pixel, so TikTok counts it once (de-duplication).
* Cookie consent: with a WP Consent API plugin the Pixel loads only after the visitor accepts marketing cookies, and no server event is sent for an order placed without consent.
* Status page: feed health, last run, product count, the products TikTok would reject (with edit links), and the last Events API results.
* A catalog product ID and the Pixel content ID are always the same value.
* HPOS (High-Performance Order Storage) compatible. Removes all of its data when you delete it.

= Free and Pro =

The free version covers everything above. Pro adds server-side ViewContent, AddToCart and InitiateCheckout events, advanced matching for Purchase, category exclusion and custom labels in the feed; see the Upgrade link inside the plugin.

= Not affiliated =

This plugin is made by Koddelta and is not affiliated with, endorsed by or sponsored by TikTok or ByteDance. TikTok is a trademark of its owner.

== External services ==

This plugin works with TikTok services. It does not send any data to the plugin author.

**1. TikTok catalog feed.** The plugin writes a CSV file in your uploads folder. TikTok downloads that file from the URL you give it in your TikTok account. The plugin does not contact TikTok for this; TikTok contacts your site.

**2. TikTok Pixel (only when you enter a Pixel ID).** The plugin loads the Pixel script from analytics.tiktok.com on your store pages. In the visitor's browser the script sends the Pixel ID, the page address, the event (for example a purchase with product IDs, value and currency) and the identifiers TikTok's script sets (for example cookies) to TikTok. With a WP Consent API plugin active, this starts only after marketing consent. Terms: https://www.tiktok.com/legal/page/global/terms-of-service/en. Privacy: https://www.tiktok.com/legal/page/row/privacy-policy/en.

**3. TikTok Events API (only when you turn it on and enter an access token).** After an order is paid, your server sends the Purchase event to business-api.tiktok.com: the Pixel ID, an event ID, the time, the order value, currency and product IDs, the visitor's IP address and browser user agent, the TikTok click ID and cookie value if present, and the billing email as a one-way SHA-256 hash. Events are sent only for orders placed with marketing consent. The access token is sent as a request header and is never shown again after saving. The "Send test event" button sends one test ViewContent event. Terms and privacy: same links as above.

== Installation ==

1. In WordPress go to Plugins > Add New, search for "Koddelta Catalog Feed and Pixel for TikTok", install and activate. WooCommerce must be active.
2. Open WooCommerce > TikTok.
3. Paste your TikTok Pixel ID, tick "Generate the feed file" and save.
4. Copy the feed URL and add it in TikTok Ads Manager (or TikTok Shop) under Catalogs, as a scheduled CSV feed.
5. Optional: paste an Events API access token to also send Purchase events from your server.

== Frequently Asked Questions ==

= TikTok for WooCommerce will not connect or sync my products. Will this work? =

Yes, if the failure is the connection or the sync. This plugin never connects to your TikTok account: you paste the Pixel ID and give TikTok the feed URL. TikTok still decides whether to approve each product and your ad account; the status page tells you which products are left out of the feed and why.

= Can I use this for TikTok Shop? =

No. It builds a catalog for TikTok Ads and loads the Pixel and Events API. It does not create or connect a TikTok Shop seller account.

= Why is there no "Connect to TikTok" button? =

Account connections are the most common reason TikTok plugins stop working: expired tokens, blocked callbacks, accounts that will not link. A feed is just a file that TikTok downloads, and a Pixel ID is just a number, so there is nothing to break.

= Where do I find my Pixel ID? =

In TikTok Ads Manager open Assets > Events > Web events, create or open your Pixel, and copy the Pixel ID (a code such as C4ABC12345).

= Where do I get the Events API access token? =

In the same Pixel, open Settings > Generate access token. You can paste a test event code in the plugin and use "Send test event" to see the event in TikTok's Test events tab.

= How do I give the feed URL to TikTok? =

Copy the feed URL from the plugin page. In TikTok Ads Manager open Catalogs, create a catalog and choose a scheduled data feed with a CSV file, then paste the URL.

= A product is missing from the feed. Why? =

The status page lists every product that was left out and why: no image, no price, not published, hidden from the catalog, out of stock, an image that is not .jpg or .png, no brand, or a variable product without variations. Each has an edit link.

= Where does the brand come from? =

From the product brand taxonomy if you have one, then a "brand" attribute, then the default brand you set, then your site name. TikTok requires a brand.

= Will it slow down my store? =

No. The feed is built in the background in small batches, using Action Scheduler when available. The Pixel loads asynchronously and the server event is sent in a background task, not while the customer waits.

= Does it respect cookie consent? =

Yes. With a plugin that supports the WP Consent API the Pixel loads only after the visitor accepts marketing cookies. Without one, developers can use the `kdtt_has_consent` filter. Orders placed without consent are never sent from the server.

= Can I use it with another TikTok plugin? =

Use only one plugin for the Pixel, otherwise events are counted twice. Turn the Pixel off in the other plugin or leave the Pixel ID empty here.

== Screenshots ==

1. Settings: Pixel ID, feed options and Events API.
2. Feed status, feed URL and the Events API log.

== Changelog ==

= 0.1.0 =
* First release: catalog feed, Pixel events, Events API with event ID de-duplication, consent handling.
