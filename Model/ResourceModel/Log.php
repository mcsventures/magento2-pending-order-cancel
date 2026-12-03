<?php
declare(strict_types=1);

namespace Mconnect\PendingOrderCancel\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * Dates in mconnect_pending_order_cancel_log are UTC ("Y-m-d H:i:s"), written explicitly by the module.
 */
class Log extends AbstractDb
{
    public const TABLE = 'mconnect_pending_order_cancel_log';
    public const RESULT_CANCELED = 'canceled';
    public const RESULT_FAILED = 'failed';

    protected function _construct()
    {
        $this->_init(self::TABLE, 'entity_id');
    }

    /**
     * @param array<string, mixed> $row
     */
    public function addRecord(array $row): void
    {
        $this->getConnection()->insert($this->getMainTable(), [
            'order_id' => (int)$row['order_id'],
            'increment_id' => substr((string)$row['increment_id'], 0, 50),
            'store_id' => $row['store_id'] === null ? null : (int)$row['store_id'],
            'payment_method' => substr((string)$row['payment_method'], 0, 128),
            'order_state' => substr((string)$row['order_state'], 0, 32),
            'order_created_at' => $row['order_created_at'] ?: null,
            'age_minutes' => max(0, (int)$row['age_minutes']),
            'lifetime_minutes' => max(0, (int)$row['lifetime_minutes']),
            'result' => (string)$row['result'],
            'source' => substr((string)$row['source'], 0, 16),
            'message' => mb_substr((string)$row['message'], 0, 255),
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Delete rows older than the cutoff in batches. Returns the number of deleted rows.
     */
    public function deleteOlderThan(string $beforeUtc, int $batchSize = 1000, int $maxBatches = 1000): int
    {
        $connection = $this->getConnection();
        $table = $this->getMainTable();
        $deleted = 0;
        for ($i = 0; $i < $maxBatches; $i++) {
            $ids = $connection->fetchCol(
                $connection->select()
                    ->from($table, ['entity_id'])
                    ->where('created_at < ?', $beforeUtc)
                    ->order('entity_id ASC')
                    ->limit($batchSize)
            );
            if (!$ids) {
                break;
            }
            $deleted += (int)$connection->delete($table, ['entity_id IN (?)' => $ids]);
            if (count($ids) < $batchSize) {
                break;
            }
        }
        return $deleted;
    }
}
