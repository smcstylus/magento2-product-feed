<?php
/**
 * SMCstylus_ProductFeed – Help page block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Block\Adminhtml\Help;

use SMCstylus\MainCore\Block\Adminhtml\AbstractHelp;

class Index extends AbstractHelp
{
    /**
     * @inheritdoc
     */
    public function getModuleSystemName(): string
    {
        return 'SMCstylus_ProductFeed';
    }

    /**
     * @inheritdoc
     */
    public function getIconClass(): string
    {
        return 'ri-rss-line';
    }

    /**
     * @inheritdoc
     */
    public function getConfigUrl(): ?string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => 'smc_product_feed']);
    }

    /**
     * @inheritdoc
     */
    public function getAboutUrl(): ?string
    {
        return $this->getUrl('smcproductfeed/about/index');
    }

    /**
     * @inheritdoc
     */
    public function getDocSections(): array
    {
        return [
            [
                'id' => 'feeds',
                'title' => (string)__('1. Feeds'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Marketing > Product Feed > Feeds lists every feed with its channel, format, state, the products in the last published file (and how many were left out), the last generation, who read it, a Manual / Automatic switch and the actions Generate, Edit, Duplicate, Download and Delete. All feeds are listed; the optional filter "In use" keeps only the feeds somebody read lately.')],
                    ['type' => 'p', 'text' => (string)__('Generate never runs inside the page. It queues the feed and the next cron minute builds it, so a large catalog cannot time out the admin. The same works for several feeds at once (mass action).')],
                    ['type' => 'h3', 'text' => (string)__('States and which one wins')],
                    ['type' => 'p', 'text' => (string)__('When more than one state fits, the first of this list is shown.')],
                    ['type' => 'table', 'head' => [(string)__('State'), (string)__('Meaning')], 'rows' => [
                        [(string)__('Error'), (string)__('The last generation failed or was refused. The published file is still the old one.')],
                        [(string)__('Behind'), (string)__('Somebody outside read the feed in the last 7 days, but the file is older than the limit (2 days) and older than that read.')],
                        [(string)__('Not read'), (string)__('Nobody downloaded it in the last 30 days.')],
                        [(string)__('Never generated'), (string)__('No file has been published yet.')],
                        [(string)__('Up to date'), (string)__('None of the above.')],
                    ]],
                    ['type' => 'note', 'text' => (string)__('The rule is the same for Manual and Automatic feeds. All limits are in the settings.')],
                ],
            ],
            [
                'id' => 'new-feed',
                'title' => (string)__('2. New feed'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Three steps. 1) Choose the channel from the cards (Google, Meta, Amazon, Bing, Roomvo, plain CSV or XML, or an imported template). 2) Choose the store view, the feed and file name, which products go in (visible, in stock, leave out disabled products and variants of a disabled main product, leave out categories) and the few details the channel needs. 3) A preview of the first products exactly as the channel will get them, with the problems marked on each row.')],
                    ['type' => 'p', 'text' => (string)__('The preview writes nothing. Save creates the feed as Manual and queues its first generation. You can open it afterwards in the full editor at any time.')],
                ],
            ],
            [
                'id' => 'editor',
                'title' => (string)__('3. The feed editor'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('A tab with a red number holds values that were refused; nothing is saved until they are fixed, and what you typed stays on the page.')],
                    ['type' => 'p', 'text' => (string)__('Content can also be edited as text (the "Text" tab above the fields): XML shows the item tags, CSV one line "Column name = value" per column. A value is fixed text, or text around one placeholder such as {source="attribute|sku" modify="trim|length:150" parent="yes" optional="yes" cdata="yes"}; the source is kind|code (attribute, computed or calculated), modifiers are separated by |, and Amasty placeholders such as {attribute="product|name" format="price"} are understood too. Switching back to the table shows the parsed fields; a mistake is shown with its line number, and your text stays where it is until you fix it. The header and footer of an XML feed are the boxes below the fields.')],
                    ['type' => 'ul', 'items' => [
                        (string)__('General: name, file name, active, store view, format (CSV, TXT, XML), compression, time budget and the optional email when a run succeeds. Prices, URLs, texts and currency come from the store view. Here are also the download link and the button to create a new one.'),
                        (string)__('Content: the fields of the file. For each field choose the source (a product attribute, a computed value, a calculated field or a fixed text), the modifiers applied in order, "from parent" (never, always, or only when empty) and text before and after. XML adds nested groups (such as shipping), repeated fields (the gallery images) and the option to leave the tag out when empty. The example column shows a real product (type its SKU, or use the first product) and marks the fields the channel requires.'),
                        (string)__('Format: price decimals, separators, currency and currency code, with or without tax, date format.'),
                        (string)__('Conditions: quick filters and a rule builder on any attribute, attribute set, type, category, stock (salable quantity, quantity, stock status) and visibility. A feed can also skip products whose only categories are left out in Categories Mapping.'),
                        (string)__('Schedule: Manual (only when you press Generate) or Automatic (days and times).'),
                        (string)__('Analytics: campaign parameters added to every product URL the feed writes. Empty ones are left out.'),
                        (string)__('FTP Settings: where to send the file after each generation (see Sending the file to a server).'),
                        (string)__('Safety: the limits of this feed (see Safety checks).'),
                        (string)__('Activity: the last generations with result, duration, products, left out and the reason, and the last downloads with who read.'),
                    ]],
                ],
            ],
            [
                'id' => 'categories',
                'title' => (string)__('4. Categories Mapping'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Maps the store categories to the categories of a channel, with search in the Google category list, your own names, and "Leave out". Choose a feed to map for that feed only, or "All feeds" for every feed without a mapping of its own. A category without a value uses the "All feeds" value, and a subcategory without a value uses its parent.')],
                    ['type' => 'p', 'text' => (string)__('The Google lists are not shipped. Download them once with the button (or smcstylus:feed:taxonomy-update); they come from Google and stay on this server. If Google does not offer a list for a language, type your own category name.')],
                ],
            ],
            [
                'id' => 'calculated',
                'title' => (string)__('5. Calculated Fields'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('A named field whose value depends on ordered rules: the first rule that matches wins, then a default applies. A value is a fixed text, a product attribute (optionally plus or minus a number or a percent), a computed value or a text with placeholders. The rule conditions are the same as in the feed Conditions tab. Use it in any feed with the source "Calculated".')],
                ],
            ],
            [
                'id' => 'download',
                'title' => (string)__('6. Download link and who reads'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Each feed has a public link of the form https://your-store/smcfeed/get/<token>/<file name>. The token is random per feed, so feeds cannot be listed. The link works only while the feed is active, and the answer is never cached by the page cache or Varnish. A wrong token or a feed that is switched off answers 404.')],
                    ['type' => 'p', 'text' => (string)__('Feeds of a store view that is switched off are still served at their download link, because the token identifies the feed, not the store. This also works on a host that the web server ties to the disabled store view itself. Turn off \"Serve feeds of disabled store views\" in the settings (Stores > Configuration > SMCstylus > Product Feed) to answer 404 for them.')],
                    ['type' => 'p', 'text' => (string)__('Every download is logged with the time, the user agent, the kind of reader (Google, Meta, Bing, Amazon, Roomvo, other robot, browser) and the answer code. No IP address is stored. The column "Read by" in the list and the Activity tab show it. Create a new link in the General tab when the old one has leaked: the old link stops at once and the channel must be given the new one.')],
                    ['type' => 'warn', 'text' => (string)__('If the store redirects visitors by country, add /smcfeed/ to the excluded paths of that redirect, or the channel robot is sent to another address and the feed counts as not read.')],
                ],
            ],
            [
                'id' => 'safety',
                'title' => (string)__('7. Safety checks'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('A new file is written to a temporary place and replaces the public file only if it passes the checks. Otherwise the public file stays untouched, the run is marked Blocked or Failed and an alert is raised.')],
                    ['type' => 'table', 'head' => [(string)__('Check'), (string)__('Can "Publish anyway" override it?')], 'rows' => [
                        [(string)__('The file has 0 products'), (string)__('No, never.')],
                        [(string)__('The XML is not well-formed, or a CSV row has a different number of columns'), (string)__('No, never.')],
                        [(string)__('The number of products fell by more than the limit (20% by default)'), (string)__('Yes, after a confirmation.')],
                        [(string)__('Too many products were left out for missing required fields (10% by default)'), (string)__('Yes, after a confirmation.')],
                        [(string)__('The run took longer than the time budget, or failed'), (string)__('Nothing to override: the old file stays; fix the cause and generate again.')],
                    ]],
                    ['type' => 'p', 'text' => (string)__('A single product with a missing required field is left out and counted, it does not block the feed. For Google, a product without GTIN or without MPN and brand is not left out: it gets identifier_exists = no. Publish anyway is in the Activity tab and needs a permission and a confirmation.')],
                ],
            ],
            [
                'id' => 'alerts',
                'title' => (string)__('8. Alerts'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('One email when a problem starts and one when it is over; problems that start together come in one email. There is no default recipient: set Recipients in the settings, or nothing is sent.')],
                    ['type' => 'table', 'head' => [(string)__('Alert'), (string)__('When')], 'rows' => [
                        [(string)__('Generation failed'), (string)__('A run failed; the published file is still the old one.')],
                        [(string)__('Publishing refused'), (string)__('The new file failed the safety checks.')],
                        [(string)__('Feed is out of date'), (string)__('The feed is Behind: read by others, not generated for days. Works for Manual feeds too: it is time to generate.')],
                        [(string)__('Upload failed'), (string)__('The file was published, but sending it to the FTP/SFTP server failed.')],
                    ]],
                ],
            ],
            [
                'id' => 'schedule',
                'title' => (string)__('9. Schedules'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('An Automatic feed runs on chosen days and times in the time zone of the feed store view, shown in the Schedule tab. Days are numbered 0 = Sunday to 6 = Saturday. Each scheduled moment runs once, with no bursts after a pause. A Manual feed never runs by itself. Everything is stored in UTC.')],
                ],
            ],
            [
                'id' => 'delivery',
                'title' => (string)__('10. Sending the file to a server'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('After each successful publish the file can be sent by FTP, FTPS or SFTP. The password is stored encrypted. Use Test connection before relying on it.')],
                    ['type' => 'ul', 'items' => [
                        (string)__('FTPS checks the server certificate. A certificate from a private authority needs the absolute path of its CA file.'),
                        (string)__('SFTP trusts the first host key the server shows and pins it. A later upload to a server with another key is refused until someone clears the key on purpose (for example after the server was replaced).'),
                        (string)__('A failed upload does not undo the publish; it raises the Upload failed alert.'),
                    ]],
                ],
            ],
            [
                'id' => 'migration',
                'title' => (string)__('11. Moving from Amasty Feed and Magebees'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('smcstylus:feed:import-amasty reads the Amasty Feed profiles, their category mapping and custom fields and creates the same feeds here, with the same Manual or Automatic mode. Run it with --dry-run first: the report lists what was imported as it was, what was adapted, what has no equivalent and what should be corrected (for example an availability value Google does not accept). The Amasty tables, files and settings are only read, never changed.')],
                    ['type' => 'p', 'text' => (string)__('Before switching, a developer can compare the imported feeds with the Amasty files: an equivalence check script (in the private repository and in the deployment notes) compares both per product id and lists every difference. When the result is accepted, change the address in the channel yourself; switching off Amasty is a separate step.')],
                    ['type' => 'p', 'text' => (string)__('smcstylus:feed:import-magebees reads the Magebees feeds (--ids=1,3,6 for some of them) and creates the same feeds here: fields, store view, product filters, price and date format, schedule (Magebees times are UTC; they are converted to the time zone of the store view) and FTP (the password is stored encrypted). A feed is Automatic only when its schedule is enabled in Magebees. Run it with --dry-run first, read the report in the same four groups, and use --replace to refresh a feed imported before. Importing again does not duplicate anything. smcstylus:feed:import-magebees-templates imports the Magebees templates as "Imported: name" channel templates.')],
                ],
            ],
            [
                'id' => 'permissions',
                'title' => (string)__('12. Permissions'),
                'blocks' => [
                    ['type' => 'table', 'head' => [(string)__('Permission'), (string)__('Allows')], 'rows' => [
                        [(string)__('View Feeds'), (string)__('See the list, open a feed, Categories Mapping, Calculated Fields, Help.')],
                        [(string)__('Generate Feeds'), (string)__('Generate one or several feeds.')],
                        [(string)__('Create and Edit Feeds'), (string)__('New feed, edit, duplicate, switch Manual / Automatic, edit mappings and calculated fields, test the connection. The FTP password and the other delivery values can be edited, except the target below.')],
                        [(string)__('Publish Anyway, Delete and Regenerate Token'), (string)__('Publish anyway, delete feeds, create a new download link, clear the SFTP host key, and change where the file is sent (type, server, port, user, CA file).')],
                        [(string)__('Configuration'), (string)__('The settings page.')],
                    ]],
                ],
            ],
            [
                'id' => 'settings',
                'title' => (string)__('13. Settings and command line'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Stores > Configuration > SMCstylus > Product Feed: products per batch (500), default time budget (600 s), the limits for Behind (2 days), read (7 days) and not read (30 days), the safety limits, alerts (enabled, recipients, sender, template) and how long the download log and run history are kept (90 days).')],
                    ['type' => 'code', 'text' => "bin/magento smcstylus:feed:list\nbin/magento smcstylus:feed:generate <id> | --all-due [--force]\nbin/magento smcstylus:feed:taxonomy-update [--locale=de-DE]\nbin/magento smcstylus:feed:import-amasty [--dry-run] [--replace] [--calculated] [--category-set=CODE]\nbin/magento smcstylus:feed:import-magebees [--ids=1,3,6] [--dry-run] [--replace]\nbin/magento smcstylus:feed:import-magebees-templates [--dry-run]"],
                ],
            ],
            [
                'id' => 'limits',
                'title' => (string)__('14. What it does not do'),
                'blocks' => [
                    ['type' => 'ul', 'items' => [
                        (string)__('It does not upload feeds to Google Merchant Center, Meta Commerce Manager or any other channel; the channel reads the download link.'),
                        (string)__('It does not run a generation inside the admin request, and it never publishes half a file.'),
                        (string)__('It does not keep the old Amasty link working, and it never changes Amasty or Magebees.'),
                        (string)__('It does not send alerts to anyone until Recipients is set, and it stores no visitor IP address.'),
                        (string)__('It does not store files in the public media folder: feeds are served only through the token link.'),
                    ]],
                ],
            ],
        ];
    }
}
