# Changelog

All notable changes to this project are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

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
