<?php
declare(strict_types=1);

namespace Mconnect\PendingOrderCancel\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Values are cron expressions. Magento cron reads the saved value through config_path in etc/crontab.xml.
 */
class Frequency implements OptionSourceInterface
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray()
    {
        return [
            ['value' => '* * * * *', 'label' => __('Every minute')],
            ['value' => '*/5 * * * *', 'label' => __('Every 5 minutes')],
            ['value' => '*/10 * * * *', 'label' => __('Every 10 minutes')],
            ['value' => '*/15 * * * *', 'label' => __('Every 15 minutes')],
            ['value' => '*/30 * * * *', 'label' => __('Every 30 minutes')],
        ];
    }
}
