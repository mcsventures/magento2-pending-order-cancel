<?php
declare(strict_types=1);

namespace Mconnect\PendingOrderCancel\Model\ResourceModel\Log;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Mconnect\PendingOrderCancel\Model\Log;
use Mconnect\PendingOrderCancel\Model\ResourceModel\Log as LogResource;

class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'entity_id';

    protected function _construct()
    {
        $this->_init(Log::class, LogResource::class);
    }
}
