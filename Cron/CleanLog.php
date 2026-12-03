<?php
declare(strict_types=1);

namespace Mconnect\PendingOrderCancel\Cron;

use Mconnect\PendingOrderCancel\Model\Config;
use Mconnect\PendingOrderCancel\Model\ResourceModel\Log as LogResource;
use Psr\Log\LoggerInterface;

/**
 * Runs even when the module is disabled, so an old log does not stay forever.
 */
class CleanLog
{
    /** @var Config */
    private $config;

    /** @var LogResource */
    private $resource;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(Config $config, LogResource $resource, LoggerInterface $logger)
    {
        $this->config = $config;
        $this->resource = $resource;
        $this->logger = $logger;
    }

    public function execute(): void
    {
        try {
            $beforeUtc = gmdate('Y-m-d H:i:s', time() - $this->config->getRetentionDays() * 86400);
            $deleted = $this->resource->deleteOlderThan($beforeUtc);
            if ($deleted > 0) {
                $this->logger->info('Old cancel log rows removed', ['rows' => $deleted, 'before_utc' => $beforeUtc]);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Cancel log cleanup failed: ' . $e->getMessage());
        }
    }
}
