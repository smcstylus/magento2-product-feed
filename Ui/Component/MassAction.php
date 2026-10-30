<?php
/**
 * SMCstylus_ProductFeed – Feeds list mass actions.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Ui\Component;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Ui\Component\MassAction as CoreMassAction;

/** Core mass actions have no ACL of their own: an action the role may not run is not offered. */
class MassAction extends CoreMassAction
{
    private const ACL = ['generate' => 'SMCstylus_ProductFeed::generate', 'delete' => 'SMCstylus_ProductFeed::manage'];

    public function __construct(
        ContextInterface $context,
        private readonly AuthorizationInterface $authorization,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $components, $data);
    }

    public function prepare()
    {
        foreach (self::ACL as $name => $resource) {
            if (isset($this->components[$name]) && !$this->authorization->isAllowed($resource)) {
                unset($this->components[$name]);
            }
        }
        if ($this->components === []) {
            // nothing this role may run: no empty "Actions" menu either
            $this->setData('config', array_merge($this->getData('config') ?? [], ['visible' => false]));
        }
        parent::prepare();
    }
}
