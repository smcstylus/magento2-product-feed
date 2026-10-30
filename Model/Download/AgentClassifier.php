<?php
/**
 * SMCstylus_ProductFeed – Download agent classifier.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Download;

class AgentClassifier
{
    /** First match wins, so the named readers come before the generic bot and browser tests. */
    private const PATTERNS = [
        'google' => '/google-merchant|google-xrawler|googlebot|adsbot-google|google-inspectiontool|googleother|storebot-google/i',
        'meta' => '/facebookexternalhit|facebot|meta-externalagent/i',
        'bing' => '/bingbot|msnbot|bingpreview/i',
        'amazon' => '/amazon/i',
        'roomvo' => '/roomvo/i',
        'bot' => '/(?<![a-z])bot(?![a-z])|bot\/|crawl|spider/i',
        'browser' => '/^Mozilla\//',
    ];

    public function classify(string $userAgent): string
    {
        foreach (self::PATTERNS as $class => $re) {
            if (preg_match($re, $userAgent)) {
                return $class;
            }
        }
        return 'other';
    }
}
