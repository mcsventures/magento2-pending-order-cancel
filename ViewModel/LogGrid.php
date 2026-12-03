<?php
declare(strict_types=1);

namespace Mconnect\PendingOrderCancel\ViewModel;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Mconnect\PendingOrderCancel\Model\Config;
use Mconnect\PendingOrderCancel\Model\ResourceModel\Log as LogResource;
use Mconnect\PendingOrderCancel\Model\ResourceModel\Log\Collection;
use Mconnect\PendingOrderCancel\Model\ResourceModel\Log\CollectionFactory;

class LogGrid implements ArgumentInterface
{
    public const PAGE_SIZE = 50;

    /** @var CollectionFactory */
    private $collectionFactory;

    /** @var RequestInterface */
    private $request;

    /** @var UrlInterface */
    private $urlBuilder;

    /** @var TimezoneInterface */
    private $timezone;

    /** @var Config */
    private $config;

    /** @var Collection|null */
    private $collection;

    public function __construct(
        CollectionFactory $collectionFactory,
        RequestInterface $request,
        UrlInterface $urlBuilder,
        TimezoneInterface $timezone,
        Config $config
    ) {
        $this->collectionFactory = $collectionFactory;
        $this->request = $request;
        $this->urlBuilder = $urlBuilder;
        $this->timezone = $timezone;
        $this->config = $config;
    }

    public function isModuleEnabled(): bool
    {
        return $this->config->isEnabled();
    }

    /**
     * Returns '' (all), 'canceled' or 'failed'.
     */
    public function getResultFilter(): string
    {
        $value = (string)$this->request->getParam('result', '');
        return in_array($value, [LogResource::RESULT_CANCELED, LogResource::RESULT_FAILED], true) ? $value : '';
    }

    /**
     * @return array<string, \Magento\Framework\Phrase>
     */
    public function getFilterOptions(): array
    {
        return [
            '' => __('All'),
            LogResource::RESULT_CANCELED => __('Canceled'),
            LogResource::RESULT_FAILED => __('Failed'),
        ];
    }

    public function getCurrentPage(): int
    {
        $page = (int)$this->request->getParam('p', 1);
        $last = $this->getLastPage();
        if ($page < 1) {
            return 1;
        }
        return $page > $last ? $last : $page;
    }

    public function getTotal(): int
    {
        return (int)$this->getBaseCollection()->getSize();
    }

    public function getLastPage(): int
    {
        return max(1, (int)ceil($this->getTotal() / self::PAGE_SIZE));
    }

    public function getRows(): Collection
    {
        $collection = $this->getBaseCollection();
        $collection->setPageSize(self::PAGE_SIZE);
        $collection->setCurPage($this->getCurrentPage());
        return $collection;
    }

    public function getPageUrl(int $page, ?string $result = null): string
    {
        $params = ['p' => $page];
        $result = $result === null ? $this->getResultFilter() : $result;
        if ($result !== '') {
            $params['result'] = $result;
        }
        return $this->urlBuilder->getUrl('mconnect_pendingcancel/log/index', ['_query' => $params]);
    }

    public function getOrderUrl(int $orderId): string
    {
        return $this->urlBuilder->getUrl('sales/order/view', ['order_id' => $orderId]);
    }

    public function getConfigUrl(): string
    {
        return $this->urlBuilder->getUrl('adminhtml/system_config/edit', ['section' => 'mconnect_pending_order_cancel']);
    }

    public function formatDate(?string $utc): string
    {
        if (!$utc) {
            return '';
        }
        try {
            return (string)$this->timezone->formatDateTime(
                new \DateTime($utc, new \DateTimeZone('UTC')),
                \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::MEDIUM
            );
        } catch (\Throwable $e) {
            return $utc . ' UTC';
        }
    }

    private function getBaseCollection(): Collection
    {
        if ($this->collection === null) {
            $collection = $this->collectionFactory->create();
            $filter = $this->getResultFilter();
            if ($filter !== '') {
                $collection->addFieldToFilter('result', $filter);
            }
            $collection->setOrder('entity_id', Collection::SORT_ORDER_DESC);
            $this->collection = $collection;
        }
        return $this->collection;
    }
}
