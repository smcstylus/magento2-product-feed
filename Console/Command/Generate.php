<?php
/**
 * SMCstylus_ProductFeed – CLI: generate a feed.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Console\Command;

use SMCstylus\ProductFeed\Cron\Scheduler;
use SMCstylus\ProductFeed\Model\GeneratorFactory;
use SMCstylus\ProductFeed\Model\Incident\Repository as Incidents;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Generate extends Command
{
    public function __construct(
        private readonly GeneratorFactory $generatorFactory,
        private readonly Scheduler $scheduler,
        private readonly Incidents $incidents
    )
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('smcstylus:feed:generate')
            ->setDescription('Generates a product feed and publishes it when the safety checks pass')
            ->addArgument('id', InputArgument::OPTIONAL, 'Feed ID')
            ->addOption('all-due', null, InputOption::VALUE_NONE, 'Generate every feed that is due')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Publish even when the safety checks refuse');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('all-due')) {
            $this->scheduler->execute();
            $output->writeln('Scheduler pass done: generate-now requests, due slots, late feeds and alerts.');
            return Command::SUCCESS;
        }
        if (!ctype_digit((string)$input->getArgument('id'))) {
            $output->writeln('<error>Give a feed ID or --all-due.</error>');
            return Command::INVALID;
        }
        try {
            $r = $this->generatorFactory->create()->generate((int)$input->getArgument('id'), (bool)$input->getOption('force'));
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }
        $this->incidents->recordRun((int)$input->getArgument('id'), $r);
        $output->writeln(sprintf('%s: %d products, %d left out%s. %s', $r->status, $r->products, $r->skipped,
            $r->reasons ? ' (' . implode(', ', array_map(static fn($k, $v) => "$k: $v", array_keys($r->reasons), $r->reasons)) . ')' : '',
            $r->message));
        return in_array($r->status, ['published', 'skipped'], true) ? Command::SUCCESS : Command::FAILURE;
    }
}
