<?php
/**
 * SMCstylus_ProductFeed – curl wrapper.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Delivery;

/** The only place that talks to curl, so the self-check can capture the options instead of connecting. */
class CurlClient
{
    /** @return string|null the error text, null on success */
    public function run(array $options): ?string
    {
        if (!function_exists('curl_init')) {
            return 'PHP curl extension missing';
        }
        $c = curl_init();
        curl_setopt_array($c, $options);
        $ok = curl_exec($c);
        $error = $ok === false ? curl_error($c) : null;
        curl_close($c);
        return $error;
    }
}
