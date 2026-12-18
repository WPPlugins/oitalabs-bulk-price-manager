=== oitalabs Bulk Price Manager for WooCommerce ===
Contributors: oitalabs
Tags: bulk price editor, bulk edit prices, sale price, discount, variations
Requires at least: 6.3
Requires PHP: 7.4
Tested up to: 7.2
Stable tag: 1.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Bulk edit WooCommerce regular and sale prices, including variations, in one table. Preview every change, then apply it in safe batches.

== Description ==

oitalabs Bulk Price Manager for WooCommerce gives you one fast table for every product price in your store. Edit regular and sale prices of simple products and variations without opening each product, or apply a percentage change to a category or the whole catalog in a few clicks.

Every bulk change is previewed first, then applied in small batches, so large catalogs do not time out and an interrupted job can be resumed without applying the same discount twice.

= Edit prices in one table =

* Simple products and every published variation are listed as separate price rows.
* Change regular and sale prices inline; changes save automatically after a short pause.
* Search by product name or ID and filter by category.
* Turkish and international number formats are accepted (1.250,50 or 1,250.50).

= Bulk price changes with preview =

* Set a sale price as a percentage discount of the regular price.
* Apply an extra discount on top of the current sale price.
* Increase or decrease regular prices by a percentage; sale prices follow.
* Remove all sale prices at once.
* Apply to selected rows, a single category or the whole catalog.
* See sample results before any price is changed.

= Built for large catalogs =

* Processes 25, 50 or 100 price rows per request.
* Progress bar, checkpoints, resume and retry for failed rows.
* Choose the rounding: store decimals or whole currency units.

= Safe and lightweight =

* Uses WooCommerce product APIs, so caches and price lookups stay in sync.
* Only users who can manage WooCommerce can open the screen.
* No external requests, no tracking; fonts and icons are bundled.
* HPOS compatible. Light and dark admin theme.

The admin screen is in Turkish. Its menu item is "Toplu Fiyat Yönetimi" (Turkish for "Bulk Price Management") under Products.

== Installation ==

1. Go to Plugins > Add New Plugin and search for "oitalabs Bulk Price Manager".
2. Install and activate the plugin. WooCommerce must be active.
3. Open Products > Toplu Fiyat Yönetimi.
4. Optionally choose the discount base, rounding and batch size in the settings tab.

== Frequently Asked Questions ==

= Does it work with variable products? =

Yes. Each published variation is shown as its own price row, and bulk actions update every variation of a matching variable product.

= Can I see the result before prices change? =

Yes. Every bulk action shows a preview with sample old and new prices. Nothing changes until you start the job.

= What happens if the bulk job stops halfway? =

Target prices are saved before each batch, so you can resume the job without applying the same percentage twice. Rows that failed can be retried.

= Can I undo a bulk change? =

There is no automatic undo. Take a database backup or export your products before large changes. To remove discounts, use the "clear sale prices" action.

= Which products are included? =

Published simple products and published variations of published variable products. Drafts, private products and other product types are not changed.

= Does it slow down my store? =

No. The plugin loads only on its own admin screen and adds nothing to the storefront.

= Does the plugin send data anywhere? =

No. It makes no external requests and does not collect any data.

== Screenshots ==

1. Price table with simple products and variations.
2. Bulk action preview before prices change.
3. Settings for discount base, rounding and batch size.
4. Dark theme.

== Changelog ==

= 1.2.1 =
* Initial release on WordPress.org.
* Price table for simple products and variations with inline editing and autosave.
* Bulk sale-price discounts, extra discounts, regular-price increase/decrease and sale-price removal.
* Preview before changes, batched processing with resume and retry.
* Light and dark admin theme; no external requests.
* Tested with WordPress 7.2 and WooCommerce 11.4.
