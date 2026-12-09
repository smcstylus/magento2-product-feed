# Changelog

All notable changes to this project are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [1.6.1] - 2026-12-09

### Changed

- Author identity and contact details (name Mihai-Călin SIMION, smcstylus@gmail.com, www.smcstylus.com); single author.

## [1.6.0] - 2026-11-16

### Added

- Feed editor: "Generate feed" and "Download feed" buttons next to Save. Generate queues the feed from its saved settings (runs within a minute) and comes back to the editor; Download opens the published file. Each button shows only to the roles that may use it, as in the feed list.

## [1.5.0] - 2026-11-14

### Added

- Admin: a tab bar at the top of every page of the module, with the same entries as its menu and in the same order (also on its Settings page in Stores > Configuration). The current page is marked, and an admin only sees the tabs of the pages their role may open.
- Requires SMCstylus_MainCore 1.30.5 or later (the tab bar, with the page buttons on the same row).

### Changed

- Admin menu: Calculated Fields needs only the View permission, the same as the page itself (saving still needs Edit), so a read-only role sees it in the menu and in the tabs.

## [1.4.0] - 2026-11-11

### Added

- Google item sanity, applied to every item of a feed that writes `g:` tags or uses the Google channel: a `g:sale_price` that is not lower than `g:price` is left out together with `g:sale_price_effective_date`; a sale period that already ended drops the sale price and the period; a period without a sale price is left out; `g:availability` values such as "In Stock", "out of stock", "pre-order" or "back order" are written as `in_stock`, `out_of_stock`, `preorder`, `backorder`. In CSV the dropped values are emptied so the columns stay; in XML the elements are left out. The product data is not changed and other channels keep their formats. Always on, no setting.

## [1.3.3] - 2026-10-31

### Security

- The rule builder (feed conditions and calculated fields) only builds this module's three condition classes, checked where the conditions are instantiated and not only on the top level of a posted tree: a forged admin request naming another class in a nested condition, or a node carrying its own `conditions` list, is refused before any class is created; deeper than 5 levels is refused too.
- A stored rule with an unknown class or too deep is logged and matches nothing; generating the feed (or a calculated field) fails with a clear message instead of exporting more products than the rule allows.
- A nested group without conditions counts as no rule and can no longer widen an "any" group.

### Fixed

- "Conditions Combination" in the rule builder adds a nested group again.

## [1.3.2] - 2026-10-31

- The Content tab switches between the field list and the text view with two tabs, "Table" and "Text" (translated ro, fr, de, it), instead of an "Edit as text" button: ARIA tablist, arrow keys, same look as the editor tabs. On a conversion error the current tab stays and the errors are shown.
- In developer mode the browser could keep an old `editor.js` (static files keep one version and are cached for a year), so the old button did nothing; the README now says how to refresh the static version.

## [1.3.1] - 2026-10-31

- A feed imported from Magebees or Amasty is never active for delivery: FTP/SFTP is imported switched off (the protocol is remembered) with a "to correct" note.
- `smcstylus:feed:import-magebees --replace` keeps the analytics settings of the feed.
- A dry run of an import reports file name collisions like a real run.
- The Magebees schedule conversion uses the time zone offset in force on each day.
- Text editor: faster line numbers, errors capped at 50 plus "…and N more", translated error messages (ro, fr, de, it).

## [1.3.0] - 2026-10-31

- Import of the Magebees feeds, not only their templates: `bin/magento smcstylus:feed:import-magebees [--ids=1,3,6] [--dry-run] [--replace]`. It reads the Magebees feed table (never writes it) and creates the same feeds: fields, store view, product filters, price and date format, schedule (Magebees times are UTC and are converted to the time zone of the store view), FTP (a plain password is stored encrypted) and the file name. A feed is Automatic only when its schedule is enabled in Magebees. Importing again skips what exists; `--replace` refreshes a feed. The report lists what was imported as it was, adapted, has no equivalent or should be corrected.
- "Edit as text" in the Content tab: the whole field list as text (XML as the item tags, CSV as one `Column name = value` line per column) with Amasty-style placeholders. Switching back shows the parsed fields; a mistake is reported with its line number and the text is never lost.
- The feeds list shows all feeds by default; the "In use" filter is optional.
- A feed with no fields now fails the run with a clear message instead of publishing empty rows.

## [1.2.0] - 2026-10-31

- A feed of a disabled store view is now also served on a host that the web server binds to that store view (run mode `store`), where Magento used to fail with "Default store is inactive" before any module ran. Only a strict `/smcfeed/get/<token>/<file>` path of an active feed is affected; every other URL on that host, and an unknown token, keeps Magento's behaviour. With the setting off the download answers 404.

## [1.1.0] - 2026-10-31

- New setting "Serve feeds of disabled store views" (default Yes): the feed of a store view that is switched off stays downloadable at its `/smcfeed/` address, on the host of any active store view, without Magento's "Current store is not active" error. With the setting off, or for an unknown token or an inactive feed, the download answers a clean 404. A host that the web server ties to the disabled store view itself (run mode `store`) is refused by Magento before the module is reached. Only this module's download is affected.

## [1.0.0] - 2026-10-31

First public release, under the MIT licence. Needs SMCstylus Main Core 1.14.0 or later.

- Product feeds for Google, Meta (Facebook and Instagram), Amazon, Bing, Roomvo, plain CSV and plain XML, built from the catalog on a schedule or on request; channel templates are plain files in `etc/channels/`.
- Feeds list with state, products in the file and left out, last generation and who reads each feed; Generate, Duplicate, Download and Delete.
- Guided new feed in 3 steps with a preview that marks the problems of each product, and a full editor: any attribute, computed value, calculated field or fixed text as a field source, modifiers, nested and repeated XML fields, a rule builder for the products that go in.
- Categories Mapping to Google / Meta categories (the lists are downloaded from Google, never shipped) and Calculated Fields built from ordered rules.
- Safe publishing: an empty or broken file is never published; a big drop in products or many missing required fields blocks the file until someone confirms it.
- Download link with a random token per feed, never cached, with a log of who reads each feed (no IP address stored).
- Schedules in the store time zone and optional FTP, FTPS or SFTP upload with the host key pinned on first use.
- Email alerts for a failed generation, a refused publication, a feed that is out of date and a failed upload; no alert is sent until recipients are set.
- Import of Amasty Feed profiles and Magebees ProductFeed templates, read only, with a report.
- Command line tools, settings under Stores > Configuration > SMCstylus > Product Feed, a Help page, an About page, and translations in English, Romanian, French, German and Italian.
