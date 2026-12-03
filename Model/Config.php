<?php
declare(strict_types=1);

namespace Mconnect\PendingOrderCancel\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * All settings are global (default scope). The cron job is not tied to a store view.
 */
class Config
{
    public const STATE_PENDING_PAYMENT = 'pending_payment';
    public const STATE_NEW = 'new';
    public const MAX_BATCH = 500;

    private const PREFIX = 'mconnect_pending_order_cancel/';

    /** @var ScopeConfigInterface */
    private $scopeConfig;

    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'general/enabled');
    }

    /**
     * @return string[] Only pending_payment and new are ever returned.
     */
    public function getStates(): array
    {
        $allowed = [self::STATE_PENDING_PAYMENT, self::STATE_NEW];
        $result = [];
        foreach ($this->csv('general/states') as $state) {
            if (in_array($state, $allowed, true)) {
                $result[] = $state;
            }
        }
        return array_values(array_unique($result));
    }

    public function getDefaultLifetime(): int
    {
        return $this->positiveInt('general/lifetime', 60);
    }

    /**
     * Parses lines like "hosted_pro=30". Bad lines are ignored.
     *
     * @return array<string, int> method code => minutes
     */
    public function getMethodLifetimes(): array
    {
        $raw = (string)$this->scopeConfig->getValue(self::PREFIX . 'general/method_lifetimes');
        $result = [];
        $lines = preg_split('/[\r\n,]+/', $raw);
        foreach ($lines ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '=') === false) {
                continue;
            }
            $parts = explode('=', $line, 2);
            $code = trim($parts[0]);
            $minutes = trim($parts[1]);
            if (!preg_match('/^[A-Za-z0-9_\-]{1,128}$/', $code) || !ctype_digit($minutes) || (int)$minutes < 1) {
                continue;
            }
            $result[$code] = (int)$minutes;
        }
        return $result;
    }

    /**
     * @return string[]
     */
    public function getExcludedMethods(): array
    {
        return $this->csv('general/excluded_methods');
    }

    public function getBatchSize(): int
    {
        return min(self::MAX_BATCH, $this->positiveInt('general/batch_size', 50));
    }

    public function getRetentionDays(): int
    {
        return $this->positiveInt('log/retention_days', 90);
    }

    /**
     * @return string[]
     */
    private function csv(string $path): array
    {
        $result = [];
        foreach (explode(',', (string)$this->scopeConfig->getValue(self::PREFIX . $path)) as $value) {
            $value = trim($value);
            if ($value !== '') {
                $result[] = $value;
            }
        }
        return array_values(array_unique($result));
    }

    private function positiveInt(string $path, int $default): int
    {
        $value = (int)$this->scopeConfig->getValue(self::PREFIX . $path);
        return $value > 0 ? $value : $default;
    }
}
