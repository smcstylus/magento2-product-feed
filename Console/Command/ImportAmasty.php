<?php
/**
 * SMCstylus_ProductFeed – Amasty import command.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Console\Command;

use SMCstylus\ProductFeed\Model\Import\Amasty\Importer;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ImportAmasty extends Command
{
    public function __construct(private readonly Importer $importer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('smcstylus:feed:import-amasty')
            ->setDescription('Imports the Amasty Feed profiles (read only on the Amasty side)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only print the report')
            ->addOption('replace', null, InputOption::VALUE_NONE, 'Update profiles that were imported before instead of skipping them')
            ->addOption('calculated', null, InputOption::VALUE_NONE, 'Import only the calculated fields (Amasty custom fields); a normal import brings them too')
            ->addOption('category-set', null, InputOption::VALUE_REQUIRED, 'Code of an Amasty category mapping set to copy as the global map');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $report = $input->getOption('calculated')
                ? $this->importer->importCalculated((bool)$input->getOption('dry-run'), (bool)$input->getOption('replace'))
                : $this->importer->run(
                    (bool)$input->getOption('dry-run'),
                    (bool)$input->getOption('replace'),
                    $input->getOption('category-set') ?: null
                );
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }
        $output->write($report->text());
        return $report->available ? Command::SUCCESS : Command::FAILURE;
    }
}
