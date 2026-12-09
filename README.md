<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="media/readme/logo-light.svg">
  <img src="media/readme/logo.svg" alt="SMCstylus" width="72">
</picture>

# Product Feed

**A product feed builder for the Magento 2 store: feeds for Google, Meta, Amazon, Bing and more, built from the catalog on a schedule, published only when the file is sound, with a log of who reads each feed.**

[![Magento](https://img.shields.io/badge/Magento-2.4.6%20–%202.4.6--p15%20tested-EE672F?logo=magento&logoColor=white)](#requirements)
[![PHP](https://img.shields.io/badge/PHP-8.1%20–%208.4-777BB4?logo=php&logoColor=white)](#requirements)
[![License: MIT](https://img.shields.io/badge/License-MIT-2ea44f)](LICENSE)
![Languages](https://img.shields.io/badge/i18n-en%20·%20ro%20·%20fr%20·%20de%20·%20it-0a7bbb)

[Why](#why) · [What it does](#what-it-does) · [Requirements](#requirements) · [Install](#install) · [Configuration](#configuration)

<br>

<a href="media/readme/feeds.png"><img src="media/readme/feeds.png" alt="The Feeds list with three demo feeds: channel, state, products in the file, who read it last, Manual or Automatic mode and the row actions" width="900"></a>

<sub>The Feeds list: state, products in the file, who read each feed and when (demo store).</sub>

</div>

---

## Why

A product feed is read by a robot you cannot see. When the file is empty, half the catalog is
missing or it simply stops being refreshed, the channel finds out before you do. Product Feed
builds each file in a temporary place, checks it, and publishes it only if it is sound; it
tells you when it is not, and it shows which channel actually reads each feed.

## What it does

- **Channels:** Google Shopping, Meta (Facebook and Instagram), Amazon (products, stock, prices, images), Bing, Roomvo, plain CSV and plain XML. Templates are small JSON files in `etc/channels/`.
- **Feeds list:** every feed, with state, products in the file and left out, last generation, who reads it, Manual / Automatic, Generate, Duplicate, Download, Delete; an optional "In use" filter keeps only the feeds somebody read lately.
- **Guided new feed** in 3 steps with a preview that marks the problems of each product, then a **full editor**: any attribute, computed value, calculated field or fixed text as a field source, modifiers, nested and repeated XML fields, a live example, a rule builder, price and date formats, campaign parameters. The Content tab can also be edited **as text** (one line per CSV column, the item tags for XML, Amasty-style placeholders), with errors shown by line number.
- **Categories Mapping** to Google / Meta categories, with search in Google's lists (downloaded from Google, not shipped), and **Calculated Fields** built from ordered rules.
- **Safe publishing:** an empty or broken file is never published; a big drop in products or many missing required fields blocks the file until someone confirms it.
- **Google item sanity:** in any feed that writes `g:` tags (or uses the Google channel) a sale price that is not lower than the price, a sale period that already ended and a sale period without a sale price are left out of the item, and the availability is written in Google's spelling (`in_stock`, `out_of_stock`, `preorder`, `backorder`). The product data is not changed; other channels are untouched.
- **Download link** with a random token per feed, never cached, with a log of the readers (Google, Meta, Bing, Amazon, Roomvo, other robots, browsers). No IP address is stored.
- **Disabled store views:** the feed of a store view that is switched off is still served (setting "Serve feeds of disabled store views", on by default); turn it off to answer 404. It also works on a host that the web server ties to the disabled store view itself.
- **Schedules** in the store time zone and optional **FTP, FTPS or SFTP** upload (host key pinned on first use).
- **Email alerts** for a failed generation, a refused publication, a feed that is read but out of date, and a failed upload.
- **Migration:** imports the Amasty Feed profiles, the Magebees feeds and the Magebees templates, read only, with a report (`smcstylus:feed:import-amasty`, `smcstylus:feed:import-magebees`, `smcstylus:feed:import-magebees-templates`).

**New feed**

<a href="media/readme/new-feed.png"><img src="media/readme/new-feed.png" alt="Step 1 of the guided new feed: the channel cards for Google, Meta, Bing, Amazon, Roomvo and plain CSV or XML" width="900"></a>

<sub>The guided new feed starts with the channel; store, products and a preview that marks the problems of each product follow.</sub>

## Requirements

- Magento Open Source / Adobe Commerce 2.4.6 or later (tested up to 2.4.6-p15)
- PHP 8.1 – 8.4 (tested on 8.1)
- [SMCstylus_MainCore](https://github.com/smcstylus/magento2-main-core) 1.30.5 or later
- Magento's inventory (MSI) and catalog rule modules, which ship with Magento
- No other module is required. Amasty Feed and Magebees ProductFeed are optional and are never modified.

## Install

Prerequisites: a working Magento 2.4.6 or later store, Composer 2 and shell access to the store.

```bash
composer require smcstylus/module-product-feed
bin/magento module:enable SMCstylus_ProductFeed
bin/magento setup:upgrade
bin/magento setup:di:compile   # production mode
bin/magento setup:static-content:deploy <your admin locales>   # production mode
bin/magento cache:flush
```

**Update:** `composer update smcstylus/module-product-feed`, then `bin/magento setup:upgrade`, `setup:di:compile` and `setup:static-content:deploy` (production mode) and `cache:flush`.

Developer mode: static files keep one version number and browsers cache them for a year, so after an update that changes `editor.js` or the CSS, write a new Unix time into `pub/static/deployed_version.txt` (or hard-reload once).

This also installs SMCstylus Main Core, which the module needs. Then, on first run:

1. **Stores → Configuration → SMCstylus → Product Feed → Alerts → Recipients**: the addresses to warn. Alerts are sent only when at least one valid address is set.
2. Optional, for Google: **Marketing → Product Feed → Categories Mapping → Download Google category lists**.
3. If the store redirects visitors by country, exclude the path `/smcfeed/` from that redirect.
4. **Marketing → Product Feed → New feed**.

## Configuration

| Setting | Default |
| --- | --- |
| Products per Batch | 500 |
| Default Time Budget (seconds) | 600 |
| Feed Is Late After (days) | 2 |
| Feed Counts as Read For (days) | 7 |
| Feed Counts as Unused After (days) | 30 |
| Product Count Drop (%) | 20 |
| Missing Required Fields (%) | 10 |
| Alerts: Enabled / Recipients | Yes / empty (nothing is sent until set) |
| Keep Download Log / Run History (days) | 90 / 90 |

Each feed can use its own time budget and safety limits.

## Command line

```bash
bin/magento smcstylus:feed:list
bin/magento smcstylus:feed:generate <id> | --all-due [--force]
bin/magento smcstylus:feed:taxonomy-update [--locale=de-DE]
bin/magento smcstylus:feed:import-amasty [--dry-run] [--replace] [--calculated] [--category-set=CODE]
bin/magento smcstylus:feed:import-magebees-templates [--dry-run]
```

## What it does not do

It does not upload feeds to Google Merchant Center, Meta Commerce Manager or any other channel (the channel reads the download link). It does not generate inside the admin request, never publishes half a file, does not keep an old Amasty link working and does not send any alert until recipients are set.

## Uninstall

```bash
bin/magento module:disable SMCstylus_ProductFeed
composer remove smcstylus/module-product-feed
bin/magento setup:upgrade
```

Left behind: the tables `smcstylus_product_feed*`, the settings under `smc_product_feed/*` and the files in `var/smcstylus/product-feed/`. The download links stop working.

## Where things are

- **Marketing → Product Feed** — Feeds, New feed, Categories Mapping, Calculated Fields, Settings, Help, About
- **Stores → Configuration → SMCstylus → Product Feed**
- Log: `var/log/smcstylus_productfeed.log`
- Files: `var/smcstylus/product-feed/`

## Links

- Repository: <https://github.com/smcstylus/magento2-product-feed>
- Changelog: [CHANGELOG.md](CHANGELOG.md)
- Issues: <https://github.com/smcstylus/magento2-product-feed/issues>
- Packagist: <https://packagist.org/packages/smcstylus/module-product-feed>

## License

MIT. See [LICENSE](LICENSE).

© Mihai-Călin SIMION · smcstylus@gmail.com · [www.smcstylus.com](https://www.smcstylus.com) · [github.com/smcstylus](https://github.com/smcstylus)
