<?php
declare(strict_types=1);

namespace Mconnect\PendingOrderCancel\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Mconnect\PendingOrderCancel\Model\Config;

class States implements OptionSourceInterface
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray()
    {
        return [
            ['value' => Config::STATE_PENDING_PAYMENT, 'label' => __('Pending Payment (pending_payment)')],
            ['value' => Config::STATE_NEW, 'label' => __('New, status Pending (new)')],
        ];
    }
}
