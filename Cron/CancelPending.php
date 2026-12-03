<?php
declare(strict_types=1);

namespace Mconnect\PendingOrderCancel\Cron;

use Mconnect\PendingOrderCancel\Model\Canceller;
use Mconnect\PendingOrderCancel\Model\Config;
use Psr\Log\LoggerInterface;

class CancelPending
{
    /** @var Config */
    private $config;

    /** @var Canceller */
    private $canceller;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(Config $config, Canceller $canceller, LoggerInterface $logger)
    {
        $this->config = $config;
        $this->canceller = $canceller;
        $this->logger = $logger;
    }

    public function execute(): void
    {
        if (!$this->config->isEnabled()) {
            return;
        }
        try {
            $summary = $this->canceller->run('cron');
            if ($summary['status'] === Canceller::STATUS_LOCKED) {
                $this->logger->info('Skipped: another pending order cancel run is still working.');
            }
        } catch (\Throwable $e) {
            $this->logger->error('Pending order cancel cron failed: ' . $e->getMessage());
        }
    }
}
