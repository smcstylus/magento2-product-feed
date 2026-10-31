<?php
/**
 * SMCstylus_ProductFeed – Download router.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller;

use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\RouterInterface;
use SMCstylus\ProductFeed\Model\Download\RouteFlag;

/** Maps smcfeed/get/<token>/<filename> to the download controller. */
class Router implements RouterInterface
{
    /** The one download path; the store resolver plugin uses the same pattern. */
    public const PATH = '#^/?smcfeed/get/([0-9a-f]{32})/([^/]+)/?$#';

    public function __construct(private readonly ActionFactory $actionFactory, private readonly RouteFlag $flag)
    {
    }

    public function match(RequestInterface $request): ?ActionInterface
    {
        if (!preg_match(self::PATH, (string)$request->getPathInfo(), $m)) {
            return null;
        }
        $this->flag->mark();
        $request->setModuleName('smcfeed')->setControllerName('get')->setActionName('index')
            ->setParams(['token' => $m[1], 'file' => rawurldecode($m[2])]);
        return $this->actionFactory->create(Get\Index::class);
    }
}
