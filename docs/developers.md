# Beziworld - Cookie Consent: developer guide

Everything runs on the site itself. This guide lists the extension points: PHP
hooks, the service container, the registries with their interfaces, the
JavaScript API, the markup attributes and the template overrides.

## Architecture in short

| Part | Class | Service id |
| --- | --- | --- |
| Settings (`bwcc_settings`, autoloaded) | `Settings\Settings`, `Settings\Schema` | `settings` |
| Consent categories | `Consent\Categories` | `categories` |
| Legal presets (`data/presets.php`) | `Regions\PresetRegistry`, `Regions\PresetInterface` | `presets` |
| Region to preset mapping | `Regions\RegionResolver` | `regions` |
| Geolocation chain (CDN headers, MMDB) | `Geo\GeoLocator`, `Geo\GeoProviderInterface` | `geo` |
| Signature database (`data/services.php`, Open Cookie Database) | `Signatures\SignatureRegistry`, `Signatures\SignatureSourceInterface` | `signatures` |
| Services of the site (`bwcc_services`) | `Services\ServiceStore` | `services` |
| Compiled blocking rules (`bwcc_rules`) | `Blocking\Rules` | `rules` |
| HTML rewriter | `Blocking\HtmlRewriter` | `rewriter` |
| Signed consent cookie | `Consent\ConsentCookie` | `consent_cookie` |
| Consent log (`{prefix}bwcc_consents`) | `Consent\DbConsentStore`, `Consent\ConsentStoreInterface` | `consent_store` |
| Integration adapters | `Integrations\IntegrationRegistry`, `Integrations\AdapterInterface` | `integrations` |
| Consent frameworks (IAB TCF and similar) | `Frameworks\FrameworkRegistry`, `Frameworks\ConsentFrameworkInterface` | `frameworks` |
| Scanner and its sources | `Scanner\Scanner`, `Scanner\SourceInterface` | `scanner` |
| Diagnostics and the before-consent check | `Diagnostics\Diagnostics` | `diagnostics` |
| Local Google Fonts, video thumbnails | `Privacy\LocalFonts`, `Privacy\Thumbnails` | `fonts`, `thumbnails` |

No class is `final`. Replace any service before it is used:

```php
add_action( 'bwcc/register_services', function ( $container ) {
	$container->set( 'consent_store', function () {
		return new My_Remote_Log_Store(); // implements ConsentStoreInterface
	} );
} );
```

Every created service also passes through the `bwcc/service/{id}` filter.

## Server-side consent

```php
if ( function_exists( 'bwcc_has_consent' ) && bwcc_has_consent( 'statistics' ) ) {
	// The visitor accepted statistics.
}
$consent = bwcc_get_consent(); // id, v, ts, cats, region, preset, method, gpc, sh; or null.
```

Only cookies signed by the site (HMAC) are trusted. On sites with full page
caching PHP does not run for every visitor, so decisions in PHP are not
reliable there: use the JavaScript API instead.

## PHP actions

| Hook | Arguments | When |
| --- | --- | --- |
| `bwcc/register_services` | `Container $c, Plugin $plugin` | Before any service is used. |
| `bwcc/loaded` | `Plugin $plugin` | Plugin ready. |
| `bwcc/settings/updated` | `array $stored` | Settings saved. |
| `bwcc/services/updated` | `array $data` | Services changed. |
| `bwcc/consent/saved` | `array $consent, bool $logged` | A decision was validated (and logged). A decision sent again after a failed attempt fires it once, as long as the log is on. |
| `bwcc/scan/started`, `bwcc/scan/finished` | `array $state` | Scan lifecycle. |
| `bwcc/before_template`, `bwcc/after_template` | `string $name, array $args` | Around every template. |

## PHP filters

| Filter | Value | Notes |
| --- | --- | --- |
| `bwcc/is_pro` | `bool` | A Pro add-on returns true. |
| `bwcc/capability` | `string` | Capability of the screens and REST routes (default `manage_options`). |
| `bwcc/modules` | `string[]` | Module classes created on boot. |
| `bwcc/settings`, `bwcc/settings/defaults`, `bwcc/settings/fields` | arrays | Effective values, defaults, field definitions. |
| `bwcc/categories` | `array` | Add or change categories (`label`, `description`, `required`, `gcm`, `wpca`). |
| `bwcc/consent_mode/map` | `array` | Consent Mode signal => categories. |
| `bwcc/presets/data`, `bwcc/presets` | arrays | Raw preset data, preset objects (`PresetInterface`). |
| `bwcc/regions/map` | `array` | Region code => preset id. |
| `bwcc/regions/preset` | `PresetInterface, string $code` | Preset chosen for a region. |
| `bwcc/geo/providers` | `array` | Geolocation providers (`GeoProviderInterface`). |
| `bwcc/geo/region` | `array{code, source}, array $values` | Detected region; `$values` holds only the sanitised keys of `bwcc/geo/server_keys`. |
| `bwcc/geo/server_keys` | `string[]` | Server variable keys passed, sanitised, to the providers (`REMOTE_ADDR`, proxy headers, configured geolocation headers). Providers never receive the raw `$_SERVER` array. |
| `bwcc/client_ip` | `string $ip, array $values` | IP address from `REMOTE_ADDR`, or from the header of a proxy trusted in the settings, validated. `$values` holds sanitised `REMOTE_ADDR` and proxy headers (`Request::PROXY_KEYS`). The result is validated with `FILTER_VALIDATE_IP`. |
| `bwcc/trusted_proxy/ranges` | `string[] $ranges, string $name` | CIDR ranges behind the names `cloudflare` and `private` in the proxy settings. |
| `bwcc/cache/auto_exclude` | `bool` | Whether the scripts are excluded from the JavaScript options of supported cache plugins. |
| `bwcc/stats/report` | `array` | Totals shown in the Statistics tab, REST and WP-CLI. |
| `bwcc/stats/retention_months` | `int` | How long daily totals are kept (default 36). |
| `bwcc/signatures/sources`, `bwcc/signatures` | arrays | Signature sources and service definitions (see `data/services.php`). |
| `bwcc/services/active` | `array` | Services shown and used. |
| `bwcc/service/category` | `string, array $service` | Category of a service. |
| `bwcc/blocking/rules` | `array` | Compiled rules (`id`, `c`, `h`, `i`, `hd`, `e`, `n`). |
| `bwcc/blocking/decision` | `?array $rule, string $tag, array $attributes, string $content` | Per-tag decision of the rewriter; return null to allow. |
| `bwcc/blocking/handle` | `?array $rule, string $handle, string $src` | Decision for registered script handles. |
| `bwcc/buffer/enabled` | `bool` | Whether the page is buffered and rewritten. |
| `bwcc/buffer/output` | `string $result, string $html` | Rewritten page. |
| `bwcc/first_party_hosts` | `string[]` | Hosts treated as the site (CDN for static files). |
| `bwcc/fonts/auto_localize` | `bool $auto, string $url` | Whether a Google Fonts stylesheet seen on the site is downloaded in the background (WP-Cron event `bwcc_localize_fonts`). |
| `bwcc/front/active` | `bool` | Whether the banner and the bootstrap are printed. |
| `bwcc/head_scripts` | `array` | Inline scripts printed first in `<head>`: entries with `code` and tag `attributes`, output with `wp_get_inline_script_tag()` / `wp_print_inline_script_tag()`. |
| `bwcc/config/head`, `bwcc/config/ui` | arrays | Browser configuration. |
| `bwcc/texts` | `array` | Banner texts. |
| `bwcc/banner/classes`, `bwcc/banner/css_properties` | arrays | CSS classes and custom properties of the banner. |
| `bwcc/placeholder/args` | `array, array $rule` | Variables of an iframe placeholder. |
| `bwcc/front/grouped` | `array` | Categories with services shown to visitors. |
| `bwcc/consent/valid` | `bool, array $consent` | Whether a stored consent is still valid. |
| `bwcc/consent/before_save` | `?array, array $input` | Change or reject a decision before it is signed. |
| `bwcc/consent/record` | `array $record, array $consent` | Log record before it is stored. |
| `bwcc/has_consent` | `bool, string $category, ?array $consent` | Server-side check. |
| `bwcc/integrations` | `array` | Adapters (`AdapterInterface`). |
| `bwcc/frameworks` | `array` | Consent frameworks (`ConsentFrameworkInterface`). |
| `bwcc/conflicts/known` | `array` | Plugins treated as conflicting. |
| `bwcc/scanner/sources`, `bwcc/scanner/urls`, `bwcc/scanner/request_url` | various | Scanner sources, pages and the URL actually requested. |
| `bwcc/template_path`, `bwcc/locate_template`, `bwcc/template_args` | various | Template overrides. |
| `bwcc/admin/tabs` | `array` | Tabs of the settings screen. |

## Templates

Copy a file from `templates/` to `yourtheme/beziworld-cookie-consent/` and edit
the copy: `banner.php` (banner and preference centre), `reopen.php`,
`placeholder.php`, `declaration.php`, `privacy-choices.php`, `gate.php`. Keep the
ids and the `data-bwcc-*` attributes the script uses. Colours are CSS custom
properties: `--bwcc-bg`, `--bwcc-fg`, `--bwcc-accent`, `--bwcc-accent-fg`,
`--bwcc-radius`, `--bwcc-font`, `--bwcc-line`, `--bwcc-z`.

## Markup attributes

* `<script data-bwcc-category="statistics">` or `<iframe data-bwcc-category="marketing">`: hold back your own code until the category is accepted (several categories separated by spaces: any one unblocks).
* `data-bwcc-ignore`: never block this script, iframe, image or link.
* `<a href="#bwcc-settings">`, `.bwcc-open-settings` or `data-bwcc-open`: open the preference centre.
* `[bwcc_block category="marketing" embed="https://youtu.be/ID" title="Product video"]…[/bwcc_block]` or the Consent gate block: text and images inserted after consent. The content is filtered with `wp_kses_post()`, so scripts, iframes, forms and event handlers are removed. Videos and maps are given as a URL (YouTube, Vimeo or the Google Maps "Embed a map" address) and the plugin builds the iframe itself.
* Manual blocking works only on markup that is already in the page (your theme or another plugin): the plugin delays such a script and runs it unchanged after consent. It never stores script or HTML code in its settings.

## JavaScript API

```js
window.bwcc.getConsent();            // { categories, decided, region, preset, id, gpc }
window.bwcc.hasConsent( 'statistics' );
window.bwcc.setConsent( [ 'statistics' ] );      // or { statistics: true }
window.bwcc.acceptAll(); window.bwcc.rejectAll();
window.bwcc.open( 'marketing' );     // preference centre, focus on a category
const off = window.bwcc.onChange( function ( detail ) { /* categories, previous, method */ } );

document.addEventListener( 'bwcc:ready', function ( e ) { /* e.detail = getConsent() */ } );
document.addEventListener( 'bwcc:consent', function ( e ) { /* after every decision */ } );
```

Calls made before the banner script loads are queued. The dataLayer receives
`bwcc_consent_default` (before GTM) and `bwcc_consent_update`.

## REST API (`bwcc/v1`)

| Route | Method | Access |
| --- | --- | --- |
| `/consent` | POST | Public, validated, rate-limited; returns the signed cookie. |
| `/geo` | GET | Public, never cached; sets the `bwcc_region` session cookie. |
| `/beacon` | POST | Administrators; visitors only when sampling is on. |
| `/scan` | GET (status, `step=1` advances), POST (start) | Capability. |
| `/services`, `/services/{id}`, `/classify` | GET, POST | Capability. |
| `/consents` | GET | Capability. |
| `/stats` | GET (`days`) | Capability. |
| `/diagnostics`, `/fonts` | POST | Capability. |

## WP-CLI

```
wp bwcc scan [--limit=<n>] [--async] [--base-url=<url>]
wp bwcc services list|unclassified|set <id> --category=<c>|classify <key> --category=<c>
wp bwcc consents list|count|find <id>|stats|purge
wp bwcc stats [--days=<n>] [--by=outcome|category|region|period] [--format=<format>]
wp bwcc export [--file=<path>]
wp bwcc import <file>
wp bwcc diagnose [--page=<url>] [--base-url=<url>]
wp bwcc reconsent
```

## IAB TCF

The plugin ships the `ConsentFrameworkInterface` and the `bwcc/frameworks`
filter but no TCF implementation: serving Google ads in the EEA, the UK and
Switzerland needs a CMP certified by Google and registered with IAB Europe
under its own CMP ID. A framework add-on prints its `__tcfapi` stub through
`head_script()` (inserted right after the bootstrap), passes its configuration
to the browser (`bwccConfig.fw`), listens to `bwcc:consent` and builds the TC
string in `encode()`.
