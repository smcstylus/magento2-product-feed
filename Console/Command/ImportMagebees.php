<?php
/**
 * SMCstylus_ProductFeed – CLI: import the Magebees feeds.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Console\Command;

use SMCstylus\ProductFeed\Model\Import\Magebees\FeedImporter;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ImportMagebees extends Command
{
    public function __construct(private readonly FeedImporter $importer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('smcstylus:feed:import-magebees')
            ->setDescription('Imports the Magebees feeds (read only on the Magebees side)')
            ->addOption('ids', null, InputOption::VALUE_REQUIRED, 'Magebees feed ids, comma separated (default: all)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only print the report')
            ->addOption('replace', null, InputOption::VALUE_NONE, 'Update feeds that were imported before instead of skipping them');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ids = null;
        if ($input->getOption('ids') !== null) {
            $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)$input->getOption('ids'))))));
            if (!$ids) {
                $output->writeln('<error>--ids needs numbers such as 1,3,6</error>');
                return Command::FAILURE;
            }
        }
        try {
            $report = $this->importer->run((bool)$input->getOption('dry-run'), (bool)$input->getOption('replace'), $ids);
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }
        $output->write($report->text());
        return $report->available ? Command::SUCCESS : Command::FAILURE;
    }
}
