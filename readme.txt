=== TapLang - Fast Website Translation ===
Contributors: webthinks
Tags: multilingual, translation, i18n, mymemory, woocommerce
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.8.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free multilingual plugin for WordPress with automatic translation via MyMemory API.

== Description ==

**TapLang** is a 100% free multilingual plugin for WordPress. Each language is a separate post/page linked to the original — similar to Polylang or WPML, but without any fees or paywalls. WooCommerce products are the exception: they are translated in place, so price, stock and SKU stay shared.

= Key features =

* **Automatic translation** via the free MyMemory API (up to 1000 translations/day when an email address is provided)
* **Translation memory** – caches translated phrases to save API quota
* **Support for Gutenberg, Classic Editor, Elementor (widget texts), ACF, Contact Form 7, WPForms, Yoast SEO, Rank Math, All in One SEO and WooCommerce**
* **Reads `wpml-config.xml` files** – plugins and themes that describe their translatable texts in this format are supported without a dedicated integration
* **WooCommerce translated in place** – one product per item for all languages (shared price, stock, SKU, variations and attributes); name, descriptions, purchase note and URL slug per language in tabs under the product description, with one-click machine translation; categories, tags, brands and attribute values translated the same way; shop, cart, checkout and account pages per language
* **Translation overview** – a start page and a WordPress Dashboard widget showing what is fully translated, what is left to translate or publish, and which originals changed since translation
* **Translation status column** in the lists of posts, pages, terms and products, with a "Create translation" dialog (create and translate, or an empty copy for manual translation)
* **Translated URL bases** – product, category and custom post type bases (`/product/`, `/product-category/`) per language, edited on Settings → Permalinks
* **SEO-friendly** – automatic `hreflang` tags in `<head>`
* **Language switcher** – shortcode `[taplang_switcher]`, blocks for block themes (standalone and inside the Navigation block) and an Elementor widget
* **Navigation menu translation** – clone a menu into a language, with item labels and links remapped to translations
* **Theme string translation** – text baked into the theme/plugins (buttons, labels, footer) is translated via gettext filters, no `.mo` file generation required
* **Bulk translation** – posts, terms, menus, WooCommerce products and attributes, empty SEO meta, theme strings and URL bases; only missing translations are filled in
* **WP-CLI commands** for advanced users
* **Pluggable translation providers** – the translation engine is behind a `TranslationProviderInterface`, so a custom provider can be added
* **Developer API** – hooks, filters, template helper functions

= Supported URL formats =

* Subdirectory: `example.com/en/page/`
* Subdomain: `en.example.com/page/`
* URL parameter: `example.com/page/?lang=en`

= Developer hooks =

**Actions:**
* `taplang_before_clone_post` – before cloning a post
* `taplang_after_clone_post` – after cloning a post

**Filters:**
* `taplang_translatable_fields` – narrow the field categories for a given post; applies to translation, change tracking and the field list of the progress bar
* `taplang_elementor_widget_fields` – translatable settings of Elementor widgets (add Elementor Pro or third-party widgets)
* `taplang_sync_translation_on_save` – whether saving a translation marks it as synced with the original (default true; false for pages built with Elementor)
* `taplang_translation_result` – modify the translation result
* `taplang_hreflang_urls` – modify the URLs in hreflang tags
* `taplang_query_language` / `taplang_terms_query_language` – the language a front-end post or term query is limited to (null = no limit); the `taplang_lang` query argument takes a language code or `all`
* `taplang_translatable_term_meta` / `taplang_translatable_block_attrs` / `taplang_option_string_paths` – translatable term meta, block attributes and sub-keys of options
* `taplang_translation_urls` – the URL of the current page in each language, used by the language switcher and hreflang
* `taplang_inplace_post_types` / `taplang_inplace_taxonomies` – content types and taxonomies translated in place (one object, translations stored in meta) instead of cloned
* `taplang_inplace_post_fields` / `taplang_inplace_term_fields` – translatable fields of in-place content
* `taplang_inplace_translate_extra` – extra texts machine-translated together with an in-place object (e.g. variation descriptions)
* `taplang_inplace_bulk_children` – objects bulk-translated together with an in-place object (e.g. product variations)
* `taplang_inplace_rest_prefixes` – REST routes that return in-place content in the visitor's language (default: WooCommerce Store API)
* `taplang_bulk_sources` – items an integration adds to the Bulk translation page
* `taplang_permalink_bases` / `taplang_permalink_base_group` – translatable URL bases and their grouping
* `taplang_language_switcher_html` – provide custom language switcher HTML
* `taplang_overview_source_statuses` – post statuses of originals counted in the translation overview (default: publish, future, private)

**Template functions:**
* `taplang_get_current_language()` – current language object
* `taplang_get_languages()` – list of all languages
* `taplang_the_languages_list()` – output the language switcher
* `taplang_get_post_language( $post_id )` – language of a given post
* `taplang_get_translations( $post_id )` – all translations of a post

== Installation ==

1. Upload the `taplang` folder to `/wp-content/plugins/`
2. Activate the plugin in the WordPress admin
3. Go through the 3-step setup wizard (choose languages + optional API email)
4. Start translating by clicking "+" next to a post in the list

== Frequently Asked Questions ==

= Is the plugin really free? =

Yes, 100%. All features are available with no registration or paid tiers.

= What is the MyMemory API limit? =

Without an email address: 100 translations/day. With an email address configured in Settings: 1000 translations/day.

= Can I use a different translation engine? =

The translation engine sits behind a `TranslationProviderInterface`, so a custom provider can be added by implementing it. Out of the box, the plugin ships with the MyMemory provider and a manual (no automatic translation) provider.

= Is the plugin compatible with WooCommerce? =

Yes. Products are not copied per language: each product stays a single item with one price, stock level, SKU and set of variations, so orders, reports, stock and product feeds are not affected. The product name, short description, description, purchase note and URL slug for other languages are entered in the Translations tabs under the product description (or filled in by machine translation), and variation descriptions in each variation's panel. Product categories, tags, brands and attribute values have the same tabs on their edit screens, and global attribute names (e.g. "Color") get per-language name fields on the Products → Attributes screen. To fill in many items at once, select them in the product, category, tag or attribute value list and use the bulk action "TapLang: translate missing texts to …" — only empty translations are filled, texts you entered yourself are never overwritten. Shop, cart, checkout, account and terms pages are regular pages — translate them like any other page.

If a text has no translation yet, the original text is shown. Search on the front end also finds products by their translated name and descriptions; sorting uses the original product names. Custom (product-level) attributes are not translated — use global attributes for translatable values.

Orders remember the language they were placed in, and emails to the customer are sent in that language. Payment method, shipping method and email texts from the WooCommerce settings are translated on the String Translations screen. Multi-currency is not supported.

== Screenshots ==

1. Translation overview – what is translated, what is missing and what changed in the original
2. Translation status of every page in the list of pages
3. Create a translation – automatically or as a copy to translate by hand
4. Changes in the original, marked word by word, ready to be translated again
5. WooCommerce product translated in tabs – one product, shared price and stock
6. Translation of texts built into the theme and plugins
7. Setup wizard – choice of languages
8. Language switcher on the site

== External services ==

This plugin can connect to MyMemory, a free machine translation API, to provide automatic translation of post content, taxonomy terms, navigation menu labels, theme strings, and selected option values.

The plugin only contacts MyMemory when automatic translation is actually used: clicking a "Translate" button, running bulk translation, or a scheduled queue job triggered by the site administrator. It is not called on ordinary page views, and no data about site visitors is ever sent. MyMemory is the default provider. If you select the "Manual" provider in Settings, no request to MyMemory is made.

When a translation request is sent, the following is transmitted to MyMemory: the text being translated (`q`), the source and target language pair (`langpair`), and, if configured in Settings, the site administrator's email address (`de`) — MyMemory uses this to raise the daily quota from 100 to 1000 translations. Providing the email address is optional. The plugin also performs a small test translation ("test") when checking whether the service is currently reachable.

This service is provided by Translated S.r.l.: [MyMemory Terms and Conditions](https://mymemory.translated.net/terms-and-conditions), [Translated Privacy Policy](https://translated.com/confidentiality).

The bundled flag icons (`assets/flags/`) are from the flag-icons project (MIT license) and are served locally from the plugin's own files — no request is made to any external image service.

== Changelog ==

= 1.8.5 =
* Fix: Rank Math – with at least one language hidden from visitors, the sitemap lost almost all pages and posts
* Fix: content in languages hidden from visitors is no longer listed in the sitemap of WordPress, Yoast SEO and All in One SEO; in Rank Math also categories and tags
* Fix: numbers, prices and symbols (such as "-100%") are no longer sent for translation, so MyMemory cannot change them
* Fix: in the block editor of WordPress 7.2 the sidebar covered the close button of the "Changes in original" and "Translate this page" dialogs
* Fix: filtering the post list by the default language also shows posts that have no translations yet
* Fix: the translations box labelled the original as a draft
* Docs: corrected information about WooCommerce support and the default translation provider

= 1.8.4 =
* Fix: ACF – repeater and flexible content rows added to the original after the translation was created never reached the translation, although it was shown as up to date; such rows now appear under "Changes in the original", also for existing translations
* Feature: ACF – images, files, galleries, selects, numbers, dates and other fields without text are tracked in "Changes in the original" with thumbnails and copied from the original; a different image set in the translation is kept until the original changes
* Fix: ACF – texts in flexible content layouts were not translated; disabled layouts are kept in the translation
* Fix: ACF blocks – only text fields are sent for translation, no longer field keys and choice values
* Fix: a text the translation API rejected (for example after the daily limit) was marked as translated; it now stays on the list and does not overwrite an existing translation
* Fix: backslashes were lost when saving a translation, which broke HTML stored in block attributes
* Fix: the page cache (LiteSpeed Cache) is cleared after translating custom fields only
* Fix: links to the translated front page always lead to its language address (`/en/`), also in the sitemap

= 1.8.3 =
* Fix: a link to the front page in another language keeps its language when the address has parameters (`/en/?fbclid=…`, `?utm_source=…`), also when another plugin changes the home URL
* Fix: the canonical URL of the front page in another language had the language prefix twice (`/en/en/`)
* Fix: visitor language detection redirected to a wrong address when WordPress is installed in a subdirectory, and to wp-admin when languages use subdomains
* Fix: with visitor language detection enabled, it was not possible to switch back to the default language

Older versions are listed in `changelog.txt`, included with the plugin.

== Upgrade Notice ==

= 1.8.5 =
Fixes a nearly empty Rank Math sitemap on sites with a hidden language.
