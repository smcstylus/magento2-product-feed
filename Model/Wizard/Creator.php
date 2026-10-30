<?php
/**
 * SMCstylus_ProductFeed – Wizard save.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Wizard;

use Magento\Framework\Exception\LocalizedException;
use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\FeedRepository;
use SMCstylus\ProductFeed\Model\RequestQueue;

/** Saves the draft and asks the scheduler for a first generation; the request itself never generates. */
class Creator
{
    public function __construct(
        private readonly Draft $draft,
        private readonly FeedRepository $feeds,
        private readonly RequestQueue $queue
    ) {
    }

    public function create(array $input, string $user): Feed
    {
        $draft = $this->draft->feed($input);
        try {
            $feed = $this->feeds->save($draft);
        } catch (InvalidInput $e) {
            throw $e;
        } catch (LocalizedException $e) {
            // a save that lost the race for the file name
            throw new InvalidInput(__($e->getMessage()), 'filename');
        }
        $this->queue->request((int)$feed->getId(), $user);
        return $feed;
    }
}
