<?php
declare(strict_types=1);

namespace Mconnect\PendingOrderCancel\Model;

use Magento\Framework\Model\AbstractModel;

class Log extends AbstractModel
{
    protected function _construct()
    {
        $this->_init(ResourceModel\Log::class);
    }
}
