<?php
declare(strict_types=1);

namespace Mconnect\PendingOrderCancel\Model;

use Magento\Framework\Lock\LockManagerInterface;
use Magento\Sales\Api\OrderManagementInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Mconnect\PendingOrderCancel\Model\ResourceModel\Log as LogResource;
use Psr\Log\LoggerInterface;

/**
 * Cancels the orders returned by CandidateFinder through OrderManagementInterface::cancel(),
 * so Magento releases the stock (CatalogInventory or MSI reservations) the same way as a cancel in the admin.
 */
class Canceller
{
    public const LOCK_NAME = 'mconnect_pending_order_cancel';
    public const TIME_BUDGET_SECONDS = 120;

    public const STATUS_DONE = 'done';
    public const STATUS_DISABLED = 'disabled';
    public const STATUS_LOCKED = 'locked';

    /** @var Config */
    private $config;

    /** @var CandidateFinder */
    private $finder;

    /** @var OrderManagementInterface */
    private $orderManagement;

    /** @var OrderRepositoryInterface */
    private $orderRepository;

    /** @var LogResource */
    private $logResource;

    /** @var LockManagerInterface */
    private $lockManager;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        Config $config,
        CandidateFinder $finder,
        OrderManagementInterface $orderManagement,
        OrderRepositoryInterface $orderRepository,
        LogResource $logResource,
        LockManagerInterface $lockManager,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->finder = $finder;
        $this->orderManagement = $orderManagement;
        $this->orderRepository = $orderRepository;
        $this->logResource = $logResource;
        $this->lockManager = $lockManager;
        $this->logger = $logger;
    }

    /**
     * @param string $source "cron" or "cli"
     * @param int|null $limit null means the configured batch size
     * @param callable|null $onResult called with (array $candidate, string $result, string $message) after each order
     * @return array<string, mixed> keys: status, found, canceled, failed, skipped, out_of_time
     */
    public function run(string $source, ?int $limit = null, ?callable $onResult = null): array
    {
        $summary = ['status' => self::STATUS_DONE, 'found' => 0, 'canceled' => 0, 'failed' => 0, 'skipped' => 0,
            'out_of_time' => false];
        if (!$this->config->isEnabled()) {
            $summary['status'] = self::STATUS_DISABLED;
            return $summary;
        }
        if (!$this->lockManager->lock(self::LOCK_NAME, 0)) {
            $summary['status'] = self::STATUS_LOCKED;
            return $summary;
        }
        try {
            $started = time();
            $limit = $limit === null ? $this->config->getBatchSize() : max(1, min(Config::MAX_BATCH, $limit));
            $candidates = $this->finder->find($limit);
            $summary['found'] = count($candidates);
            foreach ($candidates as $candidate) {
                if (time() - $started >= self::TIME_BUDGET_SECONDS) {
                    $summary['out_of_time'] = true;
                    break;
                }
                list($result, $message) = $this->cancelOne($candidate, $source);
                $summary[$result]++;
                if ($onResult !== null) {
                    $onResult($candidate, $result, $message);
                }
            }
        } finally {
            $this->lockManager->unlock(self::LOCK_NAME);
        }
        if ($summary['canceled'] || $summary['failed']) {
            $this->logger->info('Pending order cancel run finished', [
                'source' => $source,
                'canceled' => $summary['canceled'],
                'failed' => $summary['failed'],
                'skipped' => $summary['skipped'],
            ]);
        }
        return $summary;
    }

    /**
     * @param array<string, mixed> $candidate
     * @return string[] [result key, message]
     */
    private function cancelOne(array $candidate, string $source): array
    {
        $orderId = (int)$candidate['order_id'];
        try {
            if (!$this->finder->isStillEligible($orderId)) {
                return ['skipped', (string)__('Order changed since the search (paid, invoiced or updated). Left as it is.')];
            }
            if (!$this->orderManagement->cancel($orderId)) {
                $message = (string)__('Magento refused to cancel this order (Order::canCancel() returned false).');
                $this->write($candidate, LogResource::RESULT_FAILED, $source, $message);
                return ['failed', $message];
            }
            $message = (string)__(
                'Canceled by Pending Order Cancel: no payment after %1 minutes (payment method: %2).',
                (int)$candidate['lifetime'],
                $candidate['method'] !== '' ? $candidate['method'] : 'none'
            );
            try {
                $order = $this->orderRepository->get($orderId);
                $order->addCommentToStatusHistory($message);
                $this->orderRepository->save($order);
            } catch (\Throwable $e) {
                $message .= ' ' . (string)__('The order comment could not be saved: %1', $e->getMessage());
                $this->logger->warning('Order comment failed', ['order_id' => $orderId, 'error' => $e->getMessage()]);
            }
            $this->write($candidate, LogResource::RESULT_CANCELED, $source, $message);
            return ['canceled', $message];
        } catch (\Throwable $e) {
            $message = (string)__('Cancel failed: %1', $e->getMessage());
            $this->logger->error('Pending order cancel failed', ['order_id' => $orderId, 'error' => $e->getMessage()]);
            try {
                $this->write($candidate, LogResource::RESULT_FAILED, $source, $message);
            } catch (\Throwable $logError) {
                $this->logger->error('Could not write the cancel log', ['error' => $logError->getMessage()]);
            }
            return ['failed', $message];
        }
    }

    /**
     * @param array<string, mixed> $candidate
     */
    private function write(array $candidate, string $result, string $source, string $message): void
    {
        $this->logResource->addRecord([
            'order_id' => $candidate['order_id'],
            'increment_id' => $candidate['increment_id'],
            'store_id' => $candidate['store_id'],
            'payment_method' => $candidate['method'],
            'order_state' => $candidate['state'],
            'order_created_at' => $candidate['created_at'],
            'age_minutes' => $candidate['age_minutes'],
            'lifetime_minutes' => $candidate['lifetime'],
            'result' => $result,
            'source' => $source,
            'message' => $message,
        ]);
    }
}
