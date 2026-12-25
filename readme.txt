=== Beziworld - Cookie Consent ===
Contributors: beziworld
Tags: cookie consent, gdpr, ccpa, consent mode, cookie banner
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fully local cookie consent: scanner, blocking before consent, Google Consent Mode v2, GPC and regional laws. No cloud, no limits.

== Description ==

Beziworld - Cookie Consent runs entirely on your own server. It scans your site, recognises services and cookies with a built-in database, holds back scripts, frames and pixels until the visitor agrees, shows a banner with the rules of the visitor's region and keeps a proof of every decision. No account, no external scanner, no banner loaded from a third-party CDN, no page-view or page limits.

= Scanner without external services =

* The server crawls the site as a first-time visitor: home, posts, pages, shop, product, cart, checkout, My Account, archives, pages with forms and search. It reads scripts, inline snippets, iframes, pixels, stylesheets, resource hints and Set-Cookie headers.
* A browser scanner for administrators reports what scripts set in the browser (cookie, localStorage, sessionStorage and IndexedDB names, requested domains). No values and no personal data are sent.
* Services are recognised with a local signature database (GA4, GTM, Google Ads, AdSense, Meta Pixel, TikTok, LinkedIn, Pinterest, Microsoft UET and Clarity, Hotjar, Matomo, YouTube, Vimeo, Google Maps, reCAPTCHA, Turnstile, Stripe, PayPal, Przelewy24, WooCommerce, Jetpack, Mailchimp, HubSpot, Klaviyo, live chats and many more) and the Open Cookie Database bundled with the plugin.
* Unknown hosts and cookies are listed for review; you assign a category in one click. Scheduled scans and a notice when something new appears.
* Resources that send the IP address to third parties without cookies are reported too: Google Fonts, the WordPress emoji CDN, Gravatar, font and library CDNs, video and map embeds.

= Blocking before consent =

* The page HTML is rewritten on the server: scripts get type="text/plain" with their category, keeping src, async, defer, module type and the original order; iframes become placeholders; tracking pixels, avatars and stylesheets of blocked services wait. The HTML is the same for every visitor, so page caches keep working.
* Scripts and iframes injected later by other scripts are held back too (createElement, appendChild, insertBefore and a MutationObserver).
* After consent everything is restored without reloading the page, in the original order. Refusing or withdrawing consent deletes the cookies of the category (also on parent domains), even before the first scan, and reloads the page when scripts of that category already ran.
* Safe mode (default) reports unknown external scripts; strict mode blocks every unknown script from another domain. Scripts of WordPress, the theme and plugins on your domain are never blocked unless they match a tracking signature.
* Necessary services (payment gateways, CAPTCHA on forms, WooCommerce, library CDNs) are never blocked.
* Placeholders for YouTube, Vimeo and maps use a generic graphic or, when you switch on thumbnail downloads, a preview image stored on your server, never an image from the video platform before consent.
* Optionally, Google Fonts found on the site are copied to your server and served locally from then on (switch it on in the settings or click "Host locally" in the Tools tab); switch off the emoji CDN and hold back Gravatar.
* Manual mode for developers: add data-bwcc-category to a script or iframe that is already in your theme markup and the plugin delays it until consent (data-bwcc-ignore excludes one). The plugin never stores script or HTML code: there are no code fields in its settings.
* Consent gate (the [bwcc_block] shortcode or the Consent gate block): text and images shown after consent, plus an optional YouTube, Vimeo or Google Maps embed that the plugin builds from the URL you enter. Gated content is filtered like post content, so scripts, iframes and custom HTML are removed.

= Banner and preference centre =

* "Accept all", "Reject all" and "Settings" on the first layer with the same visual weight; categories without pre-ticked boxes; services and cookies with provider, purpose, lifetime and country on the second layer.
* A permanent settings button, a "Cookie settings" link for menus (#bwcc-settings), a shortcode and a block, and the "Your Privacy Choices" link with the official icon in US opt-out regions.
* Bar, corner box or dialog; light, dark or automatic theme; colours from theme.json or your own with a contrast check; live preview.
* Accessible (WCAG 2.2 AA goal): keyboard operation, focus trap only in the dialog, ARIA, switches with role="switch", reduced motion, no scroll lock by default, no layout shift, the banner comes first in the tab order and never hides the focused element.
* Small: no jQuery, no external requests; the banner script loads deferred and the stylesheet does not block rendering. Hidden from search engine crawlers without changing the page content.
* Every text is translatable and Polish and German translations are included; custom texts work with WPML and Polylang string translation.

= Laws of every region =

Legal presets map countries and US states to the rules of their law: GDPR and ePrivacy (EU/EEA, with 6-month validity for France/CNIL and 12 months elsewhere), UK PECR, Swiss nFADP, CCPA/CPRA and the other US state laws (opt-out with Global Privacy Control), Quebec Law 25, PIPEDA, LGPD, APPI, PIPA, PIPL, DPDP, Australia, New Zealand, POPIA, KVKK, Israel and notice-only regions. Unknown regions get the strictest opt-in rules.

* Region detection without external services: CDN headers (Cloudflare, CloudFront, Vercel, Fastly, Akamai or your own list) or a local MMDB database you upload (GeoLite2, GeoIP2, IP2Location), read by the plugin itself.
* Detection happens in the browser through a small, never-cached endpoint, so full page caching keeps working. The device time zone can only make the rules stricter.
* Global Privacy Control is honoured as an opt-out of sale, sharing and targeted advertising in US regions, and switches marketing off in consent regions.
* Consent is asked again after the period of the preset, after you raise the policy version and, optionally, when a new service joins a category the visitor accepted.

This plugin helps you comply; it is not legal advice.

= Google, GTM and other platforms =

* Google Consent Mode v2: consent default as the first script of the head (before GTM and gtag) with the stored choice of returning visitors, regional defaults, wait_for_update, ads_data_redaction and url_passthrough; consent update after every decision. Basic mode (tags wait) or advanced mode (tags load with denied consent).
* Google Tag Manager: bwcc_consent_default and bwcc_consent_update dataLayer events for the Consent Initialization trigger, optional container.
* WP Consent API, used by WooCommerce, Site Kit and others. WooCommerce order attribution (sbjs cookies) is treated as statistics.
* Microsoft UET consent mode and Clarity consent API, Meta Pixel, TikTok Pixel, Matomo and Hotjar adapters.
* Warning when another consent plugin is active.

= Proof of consent =

* Local consent log: random consent ID (shown to the visitor), time, versions of the policy and the banner, categories, region, method (click, GPC, placeholder), keyed hashes of the IP address and the browser instead of the values.
* Search by consent ID, CSV export, configurable retention, personal data export and erasure for logged-in users.
* A decision that could not be saved because of a network or server error is sent again, so the proof is not lost.
* The consent cookie is signed (HMAC), so PHP can trust it: bwcc_has_consent( 'statistics' ).

= Consent statistics =

* How many decisions accept all, some or no categories, per category, region and day, week or month, for 7, 30, 90 or 365 days.
* Only daily totals are stored, on your server: no consent ID, address, browser or page. They count decisions, not visitors, and can be switched off.

= Works with cache plugins =

* The plugin excludes its own scripts from delay, defer and combine options of WP Rocket, LiteSpeed Cache, W3 Total Cache, Autoptimize, SiteGround Optimizer, Breeze, Hummingbird and WP-Optimize. Nothing to set up.
* The page HTML is the same for every visitor, so pages can be cached. The page cache is cleared when the banner or the services change.

= Documents and tools =

* Cookie declaration generated from the scan (shortcode and block) and a suggested privacy policy text.
* Setup wizard, diagnostics and a before-consent check that loads your pages as a first-time visitor from the EU and lists every cookie, script, frame and third-party request with an OK or "to fix" status. It also runs after every scan.
* WP-CLI: wp bwcc scan, services, consents, stats, export, import, diagnose and reconsent. REST API with permissions. JSON export and import. Multisite with per-site or shared settings.

== External services ==

Out of the box the plugin does not contact any external service, does not load fonts, stylesheets, scripts or images from other servers and sends no data anywhere. The banner, its script, stylesheet and images are served from your own site. Each service below is contacted only after you, the site owner, switch on or configure the related feature.

= Google Tag Manager (optional container) =

* What and why: when you enter a GTM container ID in Integrations, the plugin adds the Google Tag Manager container to your pages so that your tags can run.
* When: in the default (basic) Consent Mode the container stays inert and is loaded only after the visitor accepts the statistics or the marketing category. Only if you choose the advanced Consent Mode does it load before the decision, with all consent signals set to "denied".
* Data: the visitor's browser requests https://www.googletagmanager.com/gtm.js with your container ID; Google receives the visitor's IP address, browser data and the page address.
* Terms: https://marketingplatform.google.com/about/analytics/tag-manager/use-policy/ and https://policies.google.com/terms. Privacy policy: https://policies.google.com/privacy

= YouTube, Vimeo and Google Maps (consent gate embeds) =

* What and why: when you enter a video or map URL in the Consent gate block or the [bwcc_block] shortcode, the plugin shows that video or map.
* When: only after the visitor accepts the category of the gate (or clicks "Load and accept"). Nothing is loaded before that.
* Data: the visitor's browser loads the player or the map from www.youtube-nocookie.com, player.vimeo.com (with the do-not-track parameter) or www.google.com/maps; the provider receives the IP address, browser data and may set cookies.
* YouTube terms: https://www.youtube.com/t/terms Google privacy policy: https://policies.google.com/privacy Vimeo terms: https://vimeo.com/terms Vimeo privacy policy: https://vimeo.com/privacy Google Maps terms: https://policies.google.com/terms

= Video thumbnails (optional, off by default) =

* What and why: when you switch on "Download video thumbnails during the scan", placeholders of embedded videos show a preview image stored on your server instead of a grey graphic.
* When: only during a scan you start or schedule, for videos the scan finds on your site.
* Data: your server (not the visitor's browser) downloads https://i.ytimg.com/vi/VIDEO_ID/hqdefault.jpg for YouTube and asks https://vimeo.com/api/oembed.json for the Vimeo preview address. Only the public video ID is sent; no visitor data.
* YouTube terms: https://www.youtube.com/t/terms Google privacy policy: https://policies.google.com/privacy Vimeo terms: https://vimeo.com/terms Vimeo API terms: https://vimeo.com/legal/service-terms/api Vimeo privacy policy: https://vimeo.com/privacy

= Google Fonts (optional, off by default) =

* What and why: when you switch on "Serve hosted Google Fonts locally" or click "Host locally" in Tools, the plugin copies Google Fonts that your theme or plugins already use to your server, so visitors no longer contact Google for them.
* When: once per stylesheet, after you switch the option on or click the button.
* Data: your server (not the visitor's browser) downloads the stylesheet from fonts.googleapis.com and the font files from fonts.gstatic.com. No visitor data is sent.
* Terms: https://developers.google.com/terms Privacy: https://developers.google.com/fonts/faq/privacy and https://policies.google.com/privacy

= Not external services =

* Region detection reads the country header of your own CDN or proxy, or a MaxMind/IP2Location MMDB file that you upload yourself. No geolocation API is called and no database is downloaded.
* The scanner, the before-consent check and the browser scanner only request pages and endpoints of your own site.
* The admin screens contain plain links to the plugin home page (beziworld.eu) and, when AdSense is found, to the Google AdSense help centre (support.google.com). Nothing is requested from these sites.

= Bundled reference data (no connection is made) =

The folder data/ holds an offline reference database that ships with the plugin and changes only with plugin releases. It is never downloaded, updated or synchronised at run time, and the plugin never sends a request to any host or address it contains. Automated scans may report these files as remote calls or third-party services; they are lookup tables, not network code.

* data/services.php lists third-party services with the host names their scripts, frames, images and stylesheets use. The plugin compares these names with the markup of your own pages so that it can recognise a service your site already embeds and hold it back until the visitor consents. The privacy policy address of each service is printed as a plain link in the admin screens and in the cookie declaration, for your visitors to read.
* data/open-cookie-database.php contains more than 2,200 cookie names with their purpose, retention and data controller, plus the privacy policy addresses of those controllers (stored once each), from the Open Cookie Database by Jaap Kwakman and contributors (https://github.com/jkwakman/Open-Cookie-Database), Apache License 2.0. The plugin matches the names with cookies found on your site and prints the descriptions and privacy links in the admin screens and the cookie declaration. It is loaded only in the admin, during scans and in WP-CLI.
* data/presets.php holds the legal presets of the regions, with links to the official texts of the laws and guidelines, shown as plain links in the Regions tab.

Every host name that appears in these files is listed in docs/bundled-hosts.md in the plugin folder.

== Installation ==

1. Install and activate the plugin.
2. Open Settings > Cookie Consent. The wizard asks about regions, scans the site, shows what was found, lets you choose the look and publishes the banner.
3. Add the Cookie declaration block (or [bwcc_cookie_declaration]) to your cookie or privacy policy page and a "Cookie settings" link (#bwcc-settings) to the footer menu.
4. Clear the page cache.

== Frequently Asked Questions ==

= Does the plugin send anything to an external service? =

No. Scanning, classification, geolocation, the banner and the consent log run on your server. See "External services" for the optional features that you can switch on.

= Can I paste a script or embed code into the consent gate? =

No. The gate accepts text and images (filtered like post content) and the URL of a YouTube or Vimeo video or a Google Maps embed; the plugin builds the embed itself. To delay a script your theme already prints, add data-bwcc-category="statistics" (or another category) to its script tag, or add its URL or host to a service in the Services tab.

= Does it work with page caching? =

Yes. Every visitor gets the same HTML; the region is detected by the browser through a never-cached endpoint and the decision is made in the browser. In WP Rocket, LiteSpeed Cache, W3 Total Cache, Autoptimize, SiteGround Optimizer, Breeze, Hummingbird and WP-Optimize the plugin excludes its scripts from JavaScript optimisation itself. In other optimisation plugins exclude them by hand: Tools > Caching and optimisation lists the entries.

= My site is behind Cloudflare, a CDN or a load balancer. Do I need to set anything? =

If your server does not restore the visitor address itself, open the Consent log tab and choose Cloudflare or enter the addresses of your proxy under "Visitors behind a proxy or CDN". Otherwise all visitors seem to share one address and one limit of decisions. Proxy headers are ignored unless the connection comes from a proxy you named, because anyone can send such a header.

= How do I use it with Google Tag Manager or Site Kit? =

Either keep the container your theme or Site Kit adds, or enter its ID in Integrations, not both. In both cases Consent Mode v2 defaults are set before Google tags load. In GTM use the bwcc_consent_update event for tags that need consent. Site Kit reads the decision through the WP Consent API plugin.

= How do I switch from another consent plugin? =

Deactivate the other plugin first, because two banners block each other's scripts. Then run the wizard: it scans the site and fills in the services. Visitors are asked once more, since the cookie of another plugin cannot be taken over as proof of consent.

= What is free? =

Everything in the plugin. There are no page, visitor or domain limits, no account and no locked settings.

= How is the region detected without a geolocation service? =

From the country header of your CDN or proxy (Cloudflare CF-IPCountry, CloudFront, Vercel, Fastly, Akamai or a header you add) or from a local MMDB database you upload. Without either, every visitor gets the strictest opt-in rules, which is lawful everywhere.

= Will it break my site? =

Necessary services, your own scripts and the scripts of WordPress, the theme and plugins are never blocked. Unknown external scripts are only reported in the default safe mode. The before-consent check shows exactly what loads before consent.

= Can I use it for AdSense? =

Publishers that show Google ads (AdSense, Ad Manager, AdMob) to visitors in the EEA, the UK and Switzerland must use a consent management platform certified by Google that implements IAB TCF and is registered with IAB Europe under its own CMP ID. This plugin is not certified and does not implement TCF, so it is not suitable for serving Google ads in those regions; the plugin warns you when it finds AdSense. Advertisers that use Google Ads conversion tracking or GA4 only need Consent Mode v2, which is fully supported.

= What does the plugin store about visitors? =

The plugin itself does not track visitors and sends nothing to third parties.

* Cookies: only the two necessary first-party cookies described in "Where are the cookies of the plugin?" (bwcc_consent after a decision, bwcc_region for the browser session). No identifiers are created before the visitor decides, apart from the random consent ID generated when the decision is saved.
* Before a decision the browser only asks your own site for the region (/wp-json/bwcc/v1/geo). Third-party scripts, frames, pixels and the optional GTM container wait for consent.
* Consent log (can be switched off in Settings): for each decision it stores the random consent ID, the time, the policy and banner versions, the chosen categories, the region and legal preset, the method (button, GPC signal, placeholder), whether GPC was sent, the path of the page (without the query string), the user ID for logged-in users, and keyed hashes (HMAC with a secret of your site) of the IP address and the browser user agent. The IP address and the user agent themselves are never stored. Records are deleted after the retention period you choose (24 months by default) and can be exported or erased with the WordPress personal data tools for logged-in users.
* Statistics (can be switched off): daily totals per region, method and categories, without a consent ID, address, user or page. They are kept for 36 months.
* Rate limiting of the public consent endpoint uses a short-lived keyed hash of the IP address, never the address itself.
* The browser scanner reports only names of cookies and storage keys and requested host names, never values, to your own site. For visitors it is off by default.
* A suggested text for your privacy policy is added to Settings > Privacy.

= Can developers extend the plugin? =

Every part can be extended: legal presets, geolocation providers, signature sources, integration adapters, categories, scanner sources, the consent log storage and a consent framework interface prepared for IAB TCF. PHP hooks (bwcc/loaded, bwcc/is_pro, bwcc/blocking/decision, bwcc/regions/preset, bwcc/consent/valid and many more), a JavaScript API (window.bwcc.getConsent(), setConsent(), open(), onChange()) and the bwcc:ready and bwcc:consent events. All front-end output comes from templates you can override in yourtheme/beziworld-cookie-consent/. See docs/developers.md in the plugin folder.

= Where are the cookies of the plugin? =

bwcc_consent holds the decision and the consent ID (signed, first-party, SameSite=Lax, Secure on HTTPS, lifetime of the legal preset). bwcc_region holds the detected region for the browser session. Both are necessary. The plugin sets no tracking, analytics or advertising cookies.

== Screenshots ==

1. Consent banner as a bar: Accept all and Reject all with the same weight.
2. Banner as a box in the corner.
3. Banner as a centred dialog.
4. Preference centre with categories, services and cookies.
5. YouTube and Google Maps placeholders: nothing loads from the providers before consent.
6. Scanner with the before-consent check.
7. Services and cookies with categories to review.
8. Legal presets per region.
9. Consent log with search by consent ID.
10. Cookie declaration generated from the scan.

== Changelog ==

= 1.1.1 =
* Improved: even spacing between cards, sections, fields and buttons on every screen of the plugin, also on phones.
* Improved: on narrow screens tables scroll inside their card and the tab of the open screen scrolls into view.

= 1.1.0 =
* New: consent statistics with outcomes, categories, regions and time, built from daily totals without personal data. Decisions already in the log are counted once after the update. Also in REST and WP-CLI (wp bwcc stats).
* New: automatic exclusions from JavaScript optimisation in WP Rocket, LiteSpeed Cache, W3 Total Cache, Autoptimize, SiteGround Optimizer, Breeze, Hummingbird and WP-Optimize. The page cache of Breeze, WP-Optimize and NitroPack is now cleared too.
* New: trusted proxy setting for sites behind Cloudflare, a CDN or a load balancer, so visitors do not share one limit of decisions. It is off by default.
* Fixed: withdrawing consent deletes the cookies of known services even before the first scan.
* Fixed: "Reject all" as a first decision deletes statistics and marketing cookies left from before.
* Fixed: a decision that could not be saved because of a network or server error is sent again and keeps its own time.
* Fixed: withdrawing consent stops the GTM container added by the plugin: the page reloads without it.
* Fixed: visitors in Iceland, the Faroe Islands, the Canary Islands, Madeira and the Azores get the European rules when only the time zone is known.
* Fixed: load and error handlers of delayed scripts run with the original element.
* Fixed: pages no longer hang when another plugin opens an output buffer that cannot be closed.
* Fixed: the focus returns to the settings button after the banner closes.
* Faster blocking of scripts on large pages with PHP 7.4 to 8.1.
* Fixed: the WP-CLI command wp bwcc diagnose takes the page as --page, because --url is reserved by WP-CLI.
* CSV export protects cells that start with a tab or a carriage return; the personal data export works in pages; old log records are deleted in small batches.

= 1.0.7 =
* Fixed the banner coming back after a decision on sites with a page cache: pages cached before and after a change of the service list no longer invalidate each other's consent.
* Services found by the scanner ask visitors again only after you review them; until then they stay blocked. Removing a service no longer asks again.
* The page cache of LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest Cache, Cache Enabler, Hummingbird and SiteGround Optimizer is emptied when services or settings change and after an update. New filter bwcc/page_cache/purge and action bwcc/page_cache/purged.

= 1.0.6 =
* German translation included: the banner, the preference centre, the cookie declaration, the admin screens and the blocks follow the site language. Language packs from translate.wordpress.org take precedence when available.

= 1.0.5 =
* Polish translation included: the banner, the preference centre, the cookie declaration, the admin screens and the blocks follow the site language. Language packs from translate.wordpress.org take precedence when available.
* The dashboard shows the result of the latest before-consent check, also when the check was run after the last scan.
* The names and notes of the remaining legal presets can be translated.

= 1.0.4 =
* The service catalogue stores the Cloudflare privacy policy address once.

= 1.0.3 =
* Admin screens escape every value at the point of output; badges and category selects are printed by dedicated escaping methods.
* The head bootstrap is printed with wp_print_inline_script_tag(); integrations extend it through the new bwcc/head_scripts filter, which replaces bwcc/head_markup.
* The consent log CSV export is written with fputcsv().
* The bundled Open Cookie Database no longer stores the unused domain column and keeps each privacy policy address once.
* Documented the bundled reference data and every host name it recognises; the privacy, developer and IAB TCF notes moved to the FAQ.

= 1.0.2 =
* The consent gate accepts only content allowed in posts plus a YouTube, Vimeo or Google Maps URL; the plugin builds the embed itself and never runs scripts from gated content.
* Held iframes of placeholders are filtered on output.
* Request data is read key by key and sanitised before it reaches filters and geolocation providers.
* Inline configuration uses the default JSON escaping.
* The optional Google Tag Manager container waits for consent in the basic Consent Mode.
* Google Fonts and video thumbnail downloads are now opt-in.
* Documented every external service and the privacy of the consent log.

= 1.0.1 =
* Fixed saving settings on multisite installations that share the main site's configuration.
* Added safe support for alpha colours in 4/8-digit hex and rgba() formats.
* Improved the colour editor, live preview, field visibility and save error feedback.
* Bound each settings nonce to its exact section and field list.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.1.1 =
Even spacing on every screen of the plugin and better layouts on phones. Settings and data stay as they are.

= 1.1.0 =
Withdrawal and rejection now delete cookies even before the first scan, failed saves are repeated. Adds statistics, cache plugin exclusions and trusted proxies.

= 1.0.7 =
Fixes the banner that kept coming back on sites with a page cache.

= 1.0.6 =
Adds the German translation. Clear the page cache after updating so visitors see the translated banner.

= 1.0.5 =
Adds the Polish translation. Clear the page cache after updating so visitors see the translated banner.

= 1.0.4 =
Review fixes; no functional changes.

= 1.0.3 =
Output escaping in the admin screens, inline script API for the head bootstrap and documented reference data.

= 1.0.2 =
Safer consent gate (no scripts or custom HTML, embeds from a URL), opt-in downloads and documented external services.

= 1.0.1 =
Fixes settings and colour saving, especially for shared multisite configurations.

= 1.0.0 =
First release.

== Credits ==

Cookie descriptions include data from the Open Cookie Database by Jaap Kwakman and contributors (https://github.com/jkwakman/Open-Cookie-Database), licensed under the Apache License, Version 2.0 (https://www.apache.org/licenses/LICENSE-2.0). A copy of the licence is included in data/LICENSE-open-cookie-database.txt. The data was modified: it was converted from CSV to a PHP array, long descriptions were shortened and categories were mapped to the categories of this plugin. The data is used only for local lookups; the plugin never requests the database or any address listed in it.
