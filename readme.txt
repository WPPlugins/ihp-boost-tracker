=== IHP Boost Tracker ===
Contributors: bditzone, bdit247, ihpbd
Tags: server-side tracking, conversion api, woocommerce, analytics, ecommerce
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Zero-GTM server-side tracking for WooCommerce (Meta CAPI, TikTok & GA4) with Smart Anti-Fake-Order Purchase verification.

== Description ==

**IHP Boost Tracker** connects your WordPress / WooCommerce store to **IHP Boost** (`boost.ihp.bd`) for reliable server-side conversion tracking without Google Tag Manager (GTM).

### Key Features

* **Zero-GTM Server-Side Tracking:** Automatically tracks `PageView`, `ViewContent`, `AddToCart`, `InitiateCheckout`, `Lead`, and `Purchase` events.
* **Smart Purchase Mode (Anti-Fake-Order):** Optionally sends `Lead` on the Thank You page and fires verified `Purchase` only when an order is marked *Processing* or *Completed*.
* **Multi-Platform Ready:** Forwards deduplicated events (`event_id`) to Meta Conversions API (CAPI), TikTok Events API, and Google Analytics 4 (GA4) Measurement Protocol from your IHP Boost dashboard.
* **Secure OAuth & Scoped API Key:** Connect in one click via OAuth authorization on `boost.ihp.bd` or paste a scoped read-only WordPress API Key. Your `boost.ihp.bd` password never needs to be stored in WordPress, and the plugin cannot log in to your dashboard or billing account.
* **Live Report Summary:** View live visitors, event quota, CAPI delivery, and recent EMQ scores directly inside your WordPress Admin panel.
* **WooCommerce HPOS Compatible:** Fully compatible with WooCommerce High-Performance Order Storage (Custom Order Tables).

== External Services ==

This plugin connects to the **IHP Boost** external SaaS tracking service (`https://boost.ihp.bd`) to process server-side conversion events and display live tracking statistics inside WordPress.

* **What data is sent and when:**
  * *On store pages (frontend):* Loads the lightweight tracking script (`https://boost.ihp.bd/t.js`) using your public Tracker Key and sends non-blocking server-side WooCommerce events (`ViewContent`, `AddToCart`, `InitiateCheckout`, `Lead`, `Purchase`) to `https://boost.ihp.bd/api/event.php`. For order events, order total, currency, product names, and billing contact fields (hashed before forwarding to ad networks) are transmitted to enable server-side conversion matching.
  * *In WordPress Admin:* When connecting your store, requests are sent to `https://boost.ihp.bd/wp_authorize.php`, `https://boost.ihp.bd/api/wp_exchange.php`, or `https://boost.ihp.bd/api/wp_connect.php`. When viewing the plugin dashboard, read-only summary metrics are fetched from `https://boost.ihp.bd/api/wp_stats.php` using your scoped API key.
* **Service Provider:** IHP Boost (BDiTZone) — [https://boost.ihp.bd/](https://boost.ihp.bd/)
* **Terms of Service:** [https://boost.ihp.bd/terms](https://boost.ihp.bd/terms)
* **Privacy Policy:** [https://boost.ihp.bd/privacy](https://boost.ihp.bd/privacy)

== Installation ==

1. Upload the `ihp-boost-tracker` folder to `/wp-content/plugins/` or install the ZIP file via **Plugins → Add New → Upload Plugin**.
2. Activate **IHP Boost Tracker** through the **Plugins** menu in WordPress.
3. Open **IHP Boost** in the WordPress Admin menu and click **Connect with boost.ihp.bd** (or paste your Tracker Key & Scoped WordPress API Key from `boost.ihp.bd → Settings`).
4. Configure your Meta Pixel/CAPI, TikTok, or GA4 credentials in your `boost.ihp.bd` dashboard.

== Frequently Asked Questions ==

= Do I need Google Tag Manager (GTM)? =
No. IHP Boost Tracker works directly with WooCommerce hooks and sends server-side events automatically without GTM.

= Is it compatible with WooCommerce HPOS? =
Yes, the plugin declares full compatibility with WooCommerce High-Performance Order Storage (Custom Order Tables).

= Can I revoke WordPress access anytime? =
Yes. Go to `boost.ihp.bd → Settings` and click **Regenerate** next to your WordPress API Key to immediately revoke access from any connected site.

== Changelog ==

= 1.4.1 =
* Security hardening: Strictly enforce HTTPS-only tracking domain URLs (rejecting HTTP and invalid hosts) and restrict custom tracking domain changes to users with `unfiltered_html` capability (Super Administrators on Multisite).

= 1.4.0 =
* Full WordPress.org Plugin Check (PCP) compliance: enqueued scripts & styles properly, removed all inline JS/CSS, added `readme.txt` with External Services disclosure, added `uninstall.php`, full `i18n` escaping, and WooCommerce HPOS compatibility.

= 1.3.0 =
* Replaced remote SSO with OAuth-style 1-click store authorization and scoped read-only WordPress API Key.

= 1.1.1 =
* Added interactive Package & Billing Period selector and live dashboard report inside WordPress.

= 1.0.0 =
* Initial release.
