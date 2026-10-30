<?php
/**
 * SMCstylus_ProductFeed – CLI: list feeds.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Console\Command;

use SMCstylus\ProductFeed\Model\FeedRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ListFeeds extends Command
{
    public function __construct(private readonly FeedRepository $repository)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('smcstylus:feed:list')->setDescription('Lists the product feeds');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $table = new Table($output);
        $table->setHeaders(['ID', 'Name', 'File', 'Store', 'Channel', 'Format', 'Active', 'Status', 'Published (UTC)', 'Products']);
        foreach ($this->repository->listAll() as $f) {
            $table->addRow([$f->getId(), $f->getName(), $f->getFilename(), $f->getStoreId(), $f->getChannel(), $f->getFormat(),
                $f->getIsActive() ? 'yes' : 'no', $f->getStatus(), $f->getPublishedAt() ?? '-', $f->getPublishedCount()]);
        }
        $table->render();
        return Command::SUCCESS;
    }
}
