<?php
/**
 * SMCstylus_ProductFeed – Taxonomy update command.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Console\Command;

use SMCstylus\ProductFeed\Model\Taxonomy\Downloader;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class TaxonomyUpdate extends Command
{
    public function __construct(private readonly Downloader $downloader)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('smcstylus:feed:taxonomy-update')
            ->setDescription("Downloads Google's product category lists (taxonomy) from google.com")
            ->addOption('locale', 'l', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only this locale, e.g. de-DE (repeatable)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $failed = 0;
        foreach ($this->downloader->update($input->getOption('locale') ?: null) as $locale => $r) {
            $output->writeln(sprintf('%s: %s', $locale, $r['message']));
            $failed += $r['ok'] ? 0 : 1;
        }
        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
