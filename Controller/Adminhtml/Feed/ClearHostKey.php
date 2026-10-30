<?php
/**
 * SMCstylus_ProductFeed – Feed editor clear host key.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller\Adminhtml\Feed;

class ClearHostKey extends AbstractEditorAction
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::manage';

    protected function tab(): string
    {
        return 'ftp';
    }

    protected function apply(int $id): string
    {
        $this->actions->clearHostKey($id);
        return (string)__('Host key cleared. The next SFTP upload pins the key the server presents.');
    }
}
