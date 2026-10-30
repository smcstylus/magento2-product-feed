<?php
/**
 * SMCstylus_ProductFeed – Magebees template import command.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Console\Command;

use SMCstylus\ProductFeed\Model\Import\Magebees\TemplateImporter;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ImportMagebeesTemplates extends Command
{
    public function __construct(private readonly TemplateImporter $importer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('smcstylus:feed:import-magebees-templates')
            ->setDescription('Imports the Magebees feed templates as channel templates (read only on the Magebees side)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only print the report');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $report = $this->importer->run((bool)$input->getOption('dry-run'));
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }
        $output->write($this->importer->text($report));
        return $report['available'] ? Command::SUCCESS : Command::FAILURE;
    }
}
