<?php
declare(strict_types=1);

namespace Mconnect\PendingOrderCancel\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Console\Cli;
use Mconnect\PendingOrderCancel\Model\CandidateFinder;
use Mconnect\PendingOrderCancel\Model\Canceller;
use Mconnect\PendingOrderCancel\Model\Config;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento mconnect:pending:cancel [--dry-run] [--limit=N]
 *
 * --dry-run lists the orders the next run would try to cancel and writes nothing. It works while the module is disabled.
 * Without --dry-run the module must be enabled. Exit code 1 when disabled, locked, or when any order failed.
 */
class CancelCommand extends Command
{
    private const OPTION_DRY_RUN = 'dry-run';
    private const OPTION_LIMIT = 'limit';

    /** @var Config */
    private $config;

    /** @var CandidateFinder */
    private $finder;

    /** @var Canceller */
    private $canceller;

    /** @var State */
    private $appState;

    public function __construct(
        Config $config,
        CandidateFinder $finder,
        Canceller $canceller,
        State $appState,
        ?string $name = null
    ) {
        $this->config = $config;
        $this->finder = $finder;
        $this->canceller = $canceller;
        $this->appState = $appState;
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('mconnect:pending:cancel')
            ->setDescription('Cancel unpaid pending orders older than their lifetime (use --dry-run to preview).')
            ->addOption(self::OPTION_DRY_RUN, null, InputOption::VALUE_NONE, 'List the orders that would be canceled, change nothing')
            ->addOption(
                self::OPTION_LIMIT,
                null,
                InputOption::VALUE_REQUIRED,
                'Maximum orders for this call, 1 to ' . Config::MAX_BATCH . ' (default: the configured batch size)'
            );
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = null;
        $rawLimit = $input->getOption(self::OPTION_LIMIT);
        if ($rawLimit !== null && $rawLimit !== false) {
            if (!ctype_digit((string)$rawLimit) || (int)$rawLimit < 1 || (int)$rawLimit > Config::MAX_BATCH) {
                $output->writeln('<error>--limit must be a whole number from 1 to ' . Config::MAX_BATCH . '.</error>');
                return Cli::RETURN_FAILURE;
            }
            $limit = (int)$rawLimit;
        }

        if ($input->getOption(self::OPTION_DRY_RUN)) {
            return $this->dryRun($output, $limit === null ? $this->config->getBatchSize() : $limit);
        }

        if (!$this->config->isEnabled()) {
            $output->writeln('<error>Pending Order Cancel is disabled. Enable it in Stores > Configuration > '
                . 'M-Connect Media > Pending Order Cancel, or use --dry-run to preview.</error>');
            return Cli::RETURN_FAILURE;
        }

        try {
            $this->appState->setAreaCode(Area::AREA_CRONTAB);
        } catch (\Magento\Framework\Exception\LocalizedException $e) {
            // Area code already set.
        }

        $table = new Table($output);
        $table->setHeaders(['Order #', 'Payment method', 'Age (min)', 'Lifetime (min)', 'Result', 'Message']);
        $summary = $this->canceller->run('cli', $limit, function (array $row, string $result, string $message) use ($table) {
            $table->addRow([
                $row['increment_id'],
                $row['method'],
                $row['age_minutes'],
                $row['lifetime'],
                $result,
                wordwrap($message, 60, "\n", true),
            ]);
        });

        if ($summary['status'] === Canceller::STATUS_LOCKED) {
            $output->writeln('<error>Another run is in progress (cron or CLI). Try again in a minute.</error>');
            return Cli::RETURN_FAILURE;
        }
        if ($summary['found'] === 0) {
            $output->writeln('<info>No unpaid orders are older than their lifetime.</info>');
            return Cli::RETURN_SUCCESS;
        }
        $table->render();
        $output->writeln(sprintf(
            'Canceled: %d  Failed: %d  Skipped: %d%s',
            $summary['canceled'],
            $summary['failed'],
            $summary['skipped'],
            $summary['out_of_time'] ? '  (stopped after ' . Canceller::TIME_BUDGET_SECONDS . ' seconds, run again for the rest)' : ''
        ));
        return $summary['failed'] > 0 ? Cli::RETURN_FAILURE : Cli::RETURN_SUCCESS;
    }

    private function dryRun(OutputInterface $output, int $limit): int
    {
        if (!$this->config->isEnabled()) {
            $output->writeln('<comment>The module is disabled. This preview shows what would happen once it is enabled.</comment>');
        }
        if (!$this->config->getStates()) {
            $output->writeln('<comment>No order state is selected in the settings, so nothing would be canceled.</comment>');
            return Cli::RETURN_SUCCESS;
        }
        $rows = $this->finder->find($limit);
        if (!$rows) {
            $output->writeln('<info>Dry run: no unpaid orders are older than their lifetime.</info>');
            return Cli::RETURN_SUCCESS;
        }
        $table = new Table($output);
        $table->setHeaders(['Order #', 'Order ID', 'Store', 'State', 'Payment method', 'Created (UTC)', 'Age (min)', 'Lifetime (min)']);
        foreach ($rows as $row) {
            $table->addRow([
                $row['increment_id'],
                $row['order_id'],
                $row['store_id'],
                $row['state'],
                $row['method'],
                $row['created_at'],
                $row['age_minutes'],
                $row['lifetime'],
            ]);
        }
        $table->render();
        $output->writeln(sprintf(
            'Dry run: %d order(s) would be sent to Magento for cancel (limit %d). Nothing was changed.',
            count($rows),
            $limit
        ));
        return Cli::RETURN_SUCCESS;
    }
}
