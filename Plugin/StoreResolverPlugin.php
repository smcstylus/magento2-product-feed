<?php
/**
 * SMCstylus_ProductFeed – Resolves a feed download on a host bound to a disabled store view.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Plugin;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreResolver;
use SMCstylus\ProductFeed\Controller\Router;

/**
 * With the web server bound to a disabled store view (run mode "store") Magento's StoreResolver throws before any
 * router runs. For a strict feed download path of an active feed the current store becomes the default store view
 * of the feed's website, as in website run mode; the download itself then answers: the feed, or 404 when its store
 * is disabled and the setting is off. Every other request, and an unknown token, keeps Magento's exception.
 * Plain SQL: this runs while the store manager is still being built, so it may not depend on it.
 */
class StoreResolverPlugin
{
    public function __construct(
        private readonly Http $request,
        private readonly ResourceConnection $resource
    ) {
    }

    public function aroundGetCurrentStoreId(StoreResolver $subject, callable $proceed)
    {
        try {
            return $proceed();
        } catch (NoSuchEntityException $e) {
            $id = $this->feedWebsiteDefaultStore();
            if ($id === null) {
                throw $e;
            }
            return $id;
        }
    }

    private function feedWebsiteDefaultStore(): ?int
    {
        // the path the Router sees: no query string, no base path
        $path = (string)parse_url((string)$this->request->getRequestUri(), PHP_URL_PATH);
        $base = (string)$this->request->getBaseUrl();
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        if (!preg_match(Router::PATH, $path, $m)) {
            return null;
        }
        $db = $this->resource->getConnection();
        $id = $db->fetchOne(
            'SELECT d.store_id FROM ' . $this->resource->getTableName('smcstylus_product_feed') . ' f'
            . ' JOIN ' . $this->resource->getTableName('store') . ' s ON s.store_id = f.store_id'
            . ' JOIN ' . $this->resource->getTableName('store_website') . ' w ON w.website_id = s.website_id'
            . ' JOIN ' . $this->resource->getTableName('store_group') . ' g ON g.group_id = w.default_group_id'
            . ' JOIN ' . $this->resource->getTableName('store') . ' d ON d.store_id = g.default_store_id AND d.is_active = 1'
            . ' WHERE f.token = ? AND f.is_active = 1 AND f.store_id > 0',
            [$m[1]]
        );
        return $id === false || $id === null ? null : (int)$id;
    }
}
