<?php
declare(strict_types=1);

namespace Mconnect\PendingOrderCancel\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Sql\Expression;
use Mconnect\PendingOrderCancel\Model\ResourceModel\Log as LogResource;

/**
 * Finds unpaid orders that are older than their lifetime. Read-only.
 *
 * sales_order.created_at and updated_at are stored in UTC, so every cutoff is built with gmdate().
 * An order is never returned when it has an invoice, any payment transaction, a paid
 * amount, an excluded payment method, a failed attempt in our log, or was updated in the last 2 minutes.
 */
class CandidateFinder
{
    public const RECENT_UPDATE_GUARD_SECONDS = 120;

    /** @var ResourceConnection */
    private $resource;

    /** @var Config */
    private $config;

    public function __construct(ResourceConnection $resource, Config $config)
    {
        $this->resource = $resource;
        $this->config = $config;
    }

    /**
     * @return array<int, array<string, mixed>> keys: order_id, increment_id, store_id, state, created_at,
     *                                          method, lifetime, age_minutes
     */
    public function find(int $limit, ?int $now = null): array
    {
        $now = $now === null ? time() : $now;
        $select = $this->buildSelect($now);
        if ($select === null) {
            return [];
        }
        $select->order('o.entity_id ASC')->limit(max(1, $limit));
        return $this->decorate($this->resource->getConnection()->fetchAll($select), $now);
    }

    /**
     * Fresh check right before cancel: the order still matches every rule.
     */
    public function isStillEligible(int $orderId, ?int $now = null): bool
    {
        $now = $now === null ? time() : $now;
        $select = $this->buildSelect($now);
        if ($select === null) {
            return false;
        }
        $select->where('o.entity_id = ?', $orderId)->limit(1);
        return (bool)$this->resource->getConnection()->fetchOne($select);
    }

    public function getLifetimeFor(string $method): int
    {
        $rules = $this->config->getMethodLifetimes();
        return isset($rules[$method]) ? (int)$rules[$method] : $this->config->getDefaultLifetime();
    }

    private function buildSelect(int $now): ?Select
    {
        $states = $this->config->getStates();
        if (!$states) {
            return null;
        }
        $excluded = $this->config->getExcludedMethods();
        $rules = $this->config->getMethodLifetimes();
        foreach ($excluded as $code) {
            unset($rules[$code]);
        }

        $connection = $this->resource->getConnection();
        $order = $this->resource->getTableName('sales_order');
        $payment = $this->resource->getTableName('sales_order_payment');
        $invoice = $this->resource->getTableName('sales_invoice');
        $transaction = $this->resource->getTableName('sales_payment_transaction');
        $log = $this->resource->getTableName(LogResource::TABLE);
        $methodExpr = 'COALESCE(p.method, \'\')';

        $select = $connection->select()
            ->from(['o' => $order], [
                'order_id' => 'o.entity_id',
                'increment_id' => 'o.increment_id',
                'store_id' => 'o.store_id',
                'state' => 'o.state',
                'created_at' => 'o.created_at',
            ])
            ->join(['p' => $payment], 'p.parent_id = o.entity_id', ['method' => 'p.method'])
            ->where('o.state IN (?)', $states)
            ->where('COALESCE(o.total_paid, 0) = 0')
            ->where('COALESCE(o.base_total_paid, 0) = 0')
            ->where('COALESCE(p.base_amount_paid, 0) = 0')
            ->where('o.updated_at <= ?', gmdate('Y-m-d H:i:s', $now - self::RECENT_UPDATE_GUARD_SECONDS))
            ->where('NOT EXISTS (' . $connection->select()
                ->from(['i' => $invoice], ['one' => new Expression('1')])
                ->where('i.order_id = o.entity_id')
                ->assemble() . ')')
            ->where('NOT EXISTS (' . $connection->select()
                ->from(['t' => $transaction], ['one' => new Expression('1')])
                ->where('t.order_id = o.entity_id')
                ->assemble() . ')')
            ->where('NOT EXISTS (' . $connection->select()
                ->from(['l' => $log], ['one' => new Expression('1')])
                ->where('l.order_id = o.entity_id')
                ->where('l.result = ?', LogResource::RESULT_FAILED)
                ->assemble() . ')');

        if ($excluded) {
            $select->where($methodExpr . ' NOT IN (?)', $excluded);
        }

        $lifetimeConditions = [];
        foreach ($rules as $code => $minutes) {
            $lifetimeConditions[] = '(' . $connection->quoteInto('p.method = ?', (string)$code)
                . ' AND ' . $connection->quoteInto('o.created_at <= ?', $this->cutoff($now, (int)$minutes)) . ')';
        }
        $default = $connection->quoteInto('o.created_at <= ?', $this->cutoff($now, $this->config->getDefaultLifetime()));
        if ($rules) {
            $default = '(' . $connection->quoteInto($methodExpr . ' NOT IN (?)', array_map('strval', array_keys($rules)))
                . ' AND ' . $default . ')';
        }
        $lifetimeConditions[] = $default;
        $select->where(implode(' OR ', $lifetimeConditions));

        return $select;
    }

    private function cutoff(int $now, int $minutes): string
    {
        return gmdate('Y-m-d H:i:s', (int)max(1, $now - $minutes * 60));
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function decorate(array $rows, int $now): array
    {
        $result = [];
        foreach ($rows as $row) {
            $method = (string)$row['method'];
            $created = strtotime((string)$row['created_at'] . ' UTC');
            $row['order_id'] = (int)$row['order_id'];
            $row['method'] = $method;
            $row['lifetime'] = $this->getLifetimeFor($method);
            $row['age_minutes'] = $created ? (int)floor(($now - $created) / 60) : 0;
            $result[] = $row;
        }
        return $result;
    }
}
