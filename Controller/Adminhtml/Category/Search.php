<?php
/**
 * SMCstylus_ProductFeed – Taxonomy search.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller\Adminhtml\Category;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use SMCstylus\ProductFeed\Model\Taxonomy\Index as Taxonomy;

class Search extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::view';

    public function __construct(Context $context, private readonly Taxonomy $taxonomy, private readonly JsonFactory $json)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $r = $this->getRequest();
        return $this->json->create()->setData(['items' => $this->taxonomy->search((string)$r->getParam('locale'), (string)$r->getParam('q'))]);
    }
}
