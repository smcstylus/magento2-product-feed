<?php
/**
 * SMCstylus_ProductFeed – Product attribute condition.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Rule\Condition;

use Magento\Framework\Model\AbstractModel;
use Magento\Rule\Model\Condition\Product\AbstractProduct;
use SMCstylus\ProductFeed\Model\Condition\Sql;

class Product extends AbstractProduct implements SqlAwareInterface
{
    private const SKIP_INPUTS = ['media_image', 'gallery', 'image', 'weee'];

    /** Not stored per attribute: validated per batch instead. */
    private const POST_ONLY = ['quantity_and_stock_status'];

    public function __construct(
        \Magento\Rule\Model\Condition\Context $context,
        \Magento\Backend\Helper\Data $backendData,
        \Magento\Eav\Model\Config $config,
        \Magento\Catalog\Model\ProductFactory $productFactory,
        \Magento\Catalog\Api\ProductRepositoryInterface $productRepository,
        \Magento\Catalog\Model\ResourceModel\Product $productResource,
        \Magento\Eav\Model\ResourceModel\Entity\Attribute\Set\Collection $attrSetCollection,
        \Magento\Framework\Locale\FormatInterface $localeFormat,
        private readonly Sql $sql,
        private readonly \Magento\Catalog\Model\Product\Type $productType,
        array $data = []
    ) {
        parent::__construct(
            $context, $backendData, $config, $productFactory, $productRepository, $productResource,
            $attrSetCollection, $localeFormat, $data
        );
    }

    /** Magento's rule widget has no value list for the product type; this module offers it. */
    protected function _prepareValueOptions()
    {
        if ($this->getAttribute() === 'type_id' && !$this->getData('value_select_options')) {
            $this->setData('value_select_options', $this->productType->getOptionArray());
        }
        return parent::_prepareValueOptions();
    }

    public function getInputType()
    {
        return $this->getAttribute() === 'type_id' ? 'select' : parent::getInputType();
    }

    public function getValueElementType()
    {
        return $this->getAttribute() === 'type_id' ? 'select' : parent::getValueElementType();
    }

    public function getType()
    {
        return static::class;
    }

    /** Every attribute with a label, not only those flagged for promo rules. */
    public function loadAttributeOptions()
    {
        $options = [];
        foreach ($this->_productResource->loadAllAttributes()->getAttributesByCode() as $a) {
            if ($a->getFrontendLabel() && !in_array($a->getFrontendInput(), self::SKIP_INPUTS, true)) {
                $options[$a->getAttributeCode()] = $a->getFrontendLabel();
            }
        }
        foreach (['attribute_set_id' => __('Attribute Set'), 'type_id' => __('Type')] as $code => $label) {
            $options[$code] = $label;
        }
        asort($options);
        $this->setAttributeOption($options);
        return $this;
    }

    public function validate(AbstractModel $model)
    {
        if ($this->getAttribute() === 'quantity_and_stock_status') {
            return $this->validateAttribute((int)$this->sql->fetch($this->sql->stock('stock_status', (int)$model->getStoreId()), (int)$model->getId()));
        }
        return parent::validate($model);
    }

    public function toSql(int $storeId): ?string
    {
        $code = (string)$this->getAttribute();
        $op = (string)$this->getOperator();
        $value = $this->getValue();
        if (in_array($code, self::POST_ONLY, true)) {
            return null;
        }
        $db = $this->_productResource->getConnection();
        $list = is_array($value) ? $value : array_filter(array_map('trim', explode(',', (string)$value)), 'strlen');
        if ($code === 'category_ids') {
            $sql = $this->sql->inCategories($list);
            return in_array($op, ['!=', '!()', '!{}'], true) ? "NOT $sql" : $sql;
        }
        if (in_array($code, Sql::STATIC_COLUMNS, true)) {
            $expr = 'e.' . $code;
            $multi = false;
        } else {
            $attr = $this->_productResource->getAttribute($code);
            if (!$attr || $attr->getBackendType() === 'static') {
                return null;
            }
            $expr = $this->sql->eav($attr->getBackendTable(), (int)$attr->getId(), $storeId);
            $multi = $attr->getFrontendInput() === 'multiselect';
        }
        $neg = in_array($op, ['!=', '!()', '!{}'], true);
        if ($multi) {
            $any = array_map(fn($v) => 'FIND_IN_SET(' . $db->quote($v) . ", $expr)", $list ?: ['']);
            $sql = '(' . implode(' OR ', $any) . ')';
            return $neg ? "NOT COALESCE($sql, 0)" : $sql;
        }
        $q = fn($v) => $db->quote((string)$v);
        switch ($op) {
            case '==':
                return "$expr = {$q($value)}";
            case '!=':
                return "NOT ($expr <=> {$q($value)})";
            case '>=': case '<=': case '>': case '<':
                return "$expr $op {$q($value)}";
            case '{}': case '!{}':
                $like = $q('%' . addcslashes((string)$value, '%_\\') . '%');
                return ($neg ? "NOT COALESCE($expr LIKE $like, 0)" : "$expr LIKE $like");
            case '()': case '!()':
                $in = $list ? implode(',', array_map($q, $list)) : 'NULL';
                return $neg ? "NOT COALESCE($expr IN ($in), 0)" : "$expr IN ($in)";
        }
        return null;
    }
}
