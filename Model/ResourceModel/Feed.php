<?php
/**
 * SMCstylus_ProductFeed – Feed resource model.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\ResourceModel;

use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Feed extends AbstractDb
{
    private const JSON_COLUMNS = ['schedule', 'settings', 'safety'];

    protected function _construct(): void
    {
        $this->_init('smcstylus_product_feed', 'feed_id');
    }

    protected function _beforeSave(AbstractModel $object)
    {
        foreach (self::JSON_COLUMNS as $c) {
            $v = $object->getData($c);
            if (is_array($v)) {
                $object->setData($c, json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            }
        }
        return parent::_beforeSave($object);
    }

    protected function _afterSave(AbstractModel $object)
    {
        $this->decodeJson($object);
        return parent::_afterSave($object);
    }

    protected function _afterLoad(AbstractModel $object)
    {
        $this->decodeJson($object);
        return parent::_afterLoad($object);
    }

    /**
     * Narrow update for a run: only the given columns, plus a merge into the CURRENT settings JSON (read with
     * FOR UPDATE), so edits made while the run was going survive.
     *
     * @param array<string, mixed> $columns run-owned columns
     * @param array<string, array<string, mixed>> $settingsPatch section => keys to set (state is replaced whole)
     */
    public function patchRun(int $feedId, array $columns, array $settingsPatch = []): void
    {
        $db = $this->getConnection();
        $db->beginTransaction();
        try {
            if ($settingsPatch) {
                $raw = $db->fetchOne(
                    $db->select()->from($this->getMainTable(), 'settings')->where('feed_id = ?', $feedId)->forUpdate(true)
                );
                $settings = is_string($raw) && is_array($d = json_decode($raw, true)) ? $d : [];
                foreach ($settingsPatch as $section => $values) {
                    $settings[$section] = $section === 'state' ? $values : array_replace((array)($settings[$section] ?? []), $values);
                }
                $columns['settings'] = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            }
            $columns && $db->update($this->getMainTable(), $columns, ['feed_id = ?' => $feedId]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public function decodeJson(AbstractModel $object): void
    {
        foreach (self::JSON_COLUMNS as $c) {
            $v = $object->getData($c);
            $object->setData($c, is_string($v) && $v !== '' ? (is_array($d = json_decode($v, true)) ? $d : []) : (array)$v);
        }
    }
}
