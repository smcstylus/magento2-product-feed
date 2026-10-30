<?php
/**
 * SMCstylus_ProductFeed – Feed removal.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model;

use Magento\Framework\App\Filesystem\DirectoryList;

/** Deletes a feed and the public files it published. */
class FeedRemover
{
    public function __construct(
        private readonly FeedRepository $repository,
        private readonly Publisher $publisher,
        private readonly DirectoryList $directories
    ) {
    }

    public function remove(int $id): void
    {
        $feed = $this->repository->get($id);
        $names = array_unique(array_filter([$feed->getFilename(), (string)($feed->getSettings('state')['file'] ?? '')]));
        $this->repository->delete($id);
        $dir = $this->directories->getPath(DirectoryList::VAR_DIR) . '/smcstylus/product-feed/public';
        foreach ($names as $name) {
            $this->publisher->remove($dir, $name);
        }
    }
}
