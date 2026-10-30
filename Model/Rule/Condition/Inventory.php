<?php
/**
 * SMCstylus_ProductFeed – Inventory condition.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Rule\Condition;

use Magento\Framework\Model\AbstractModel;
use Magento\Rule\Model\Condition\AbstractCondition;
use Magento\Rule\Model\Condition\Context;
use SMCstylus\ProductFeed\Model\Condition\Sql;

/** Stock conditions on the MSI stock of the feed's website: salable_qty, qty, stock_status. */
class Inventory extends AbstractCondition implements SqlAwareInterface
{
    public function __construct(Context $context, private readonly Sql $sql, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function getType()
    {
        return static::class;
    }

    public function loadAttributeOptions()
    {
        $this->setAttributeOption([
            'salable_qty' => __('Salable Quantity'),
            'qty' => __('Quantity'),
            'stock_status' => __('Stock Status'),
        ]);
        return $this;
    }

    public function getInputType()
    {
        return $this->getAttribute() === 'stock_status' ? 'select' : 'numeric';
    }

    public function getValueElementType()
    {
        return $this->getAttribute() === 'stock_status' ? 'select' : 'text';
    }

    public function getValueSelectOptions()
    {
        return [['value' => '1', 'label' => __('In Stock')], ['value' => '0', 'label' => __('Out of Stock')]];
    }

    public function toSql(int $storeId): ?string
    {
        $expr = $this->sql->stock((string)$this->getAttribute(), $storeId);
        $op = (string)$this->getOperator();
        if (!in_array($op, ['==', '!=', '>=', '<=', '>', '<'], true)) {
            return null;
        }
        if (!is_numeric($this->getValue()) || !is_finite((float)$this->getValue())) {
            $this->sql->warn('stock condition ignored, value is not a finite number: ' . json_encode($this->getValue()));
            return '1 = 1';
        }
        // an unstocked SKU counts as 0, like Amasty's out-of-stock list
        $v = (float)$this->getValue();
        return $op === '!=' ? "NOT (COALESCE($expr, 0) = $v)" : "COALESCE($expr, 0) " . ($op === '==' ? '=' : $op) . " $v";
    }

    public function validate(AbstractModel $model)
    {
        $sql = $this->toSql((int)$model->getStoreId());
        return $sql !== null && (bool)$this->sql->fetch("($sql)", (int)$model->getId());
    }
}
