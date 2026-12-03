<?php
declare(strict_types=1);

namespace Mconnect\PendingOrderCancel\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Payment\Helper\Data as PaymentHelper;

/**
 * Flat list of payment methods with the code in the label, so the code can be copied into the lifetime rules.
 */
class PaymentMethods implements OptionSourceInterface
{
    /** @var PaymentHelper */
    private $paymentHelper;

    public function __construct(PaymentHelper $paymentHelper)
    {
        $this->paymentHelper = $paymentHelper;
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function toOptionArray()
    {
        $options = [];
        foreach ($this->paymentHelper->getPaymentMethodList(true) as $code => $title) {
            $code = (string)$code;
            $options[] = ['value' => $code, 'label' => trim((string)$title) . ' (' . $code . ')'];
        }
        return $options;
    }
}
