<?php
declare(strict_types=1);

namespace Mconnect\LowStockDigest\ViewModel;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\FlagManager;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Mconnect\LowStockDigest\Cron\SendDigest;
use Mconnect\LowStockDigest\Model\Config;
use Mconnect\LowStockDigest\Model\CsvBuilder;
use Mconnect\LowStockDigest\Model\LowStockProvider;

class Digest implements ArgumentInterface
{
    public const PAGE_SIZE = 50;

    /** @var LowStockProvider */
    private $provider;

    /** @var Config */
    private $config;

    /** @var CsvBuilder */
    private $csvBuilder;

    /** @var RequestInterface */
    private $request;

    /** @var UrlInterface */
    private $urlBuilder;

    /** @var FlagManager */
    private $flagManager;

    /** @var int|null */
    private $total;

    public function __construct(
        LowStockProvider $provider,
        Config $config,
        CsvBuilder $csvBuilder,
        RequestInterface $request,
        UrlInterface $urlBuilder,
        FlagManager $flagManager
    ) {
        $this->provider = $provider;
        $this->config = $config;
        $this->csvBuilder = $csvBuilder;
        $this->request = $request;
        $this->urlBuilder = $urlBuilder;
        $this->flagManager = $flagManager;
    }

    public function isModuleEnabled(): bool
    {
        return $this->config->isEnabled();
    }

    public function isMsi(): bool
    {
        return $this->provider->getMode() === Config::MODE_MSI;
    }

    public function isMsiFallback(): bool
    {
        return $this->provider->isMsiFallback();
    }

    public function getDefaultNotifyQty(): string
    {
        return $this->csvBuilder->formatQty($this->provider->getNotifyQtyDefault());
    }

    public function formatQty(float $qty): string
    {
        return $this->csvBuilder->formatQty($qty);
    }

    public function getLastSent(): string
    {
        $value = (string)$this->flagManager->getFlagData(SendDigest::FLAG_CODE);
        $parts = explode(':', $value, 2);
        return isset($parts[1]) ? $parts[1] : '';
    }

    public function getTotal(): int
    {
        if ($this->total === null) {
            $this->total = $this->provider->count();
        }
        return $this->total;
    }

    public function getLastPage(): int
    {
        return max(1, (int)ceil($this->getTotal() / self::PAGE_SIZE));
    }

    public function getCurrentPage(): int
    {
        $page = (int)$this->request->getParam('p', 1);
        if ($page < 1) {
            return 1;
        }
        $last = $this->getLastPage();
        return $page > $last ? $last : $page;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRows(): array
    {
        if ($this->getTotal() === 0) {
            return [];
        }
        return $this->provider->getItems(self::PAGE_SIZE, ($this->getCurrentPage() - 1) * self::PAGE_SIZE);
    }

    public function getPageUrl(int $page): string
    {
        return $this->urlBuilder->getUrl('mconnect_lowstock/digest/index', ['_query' => ['p' => $page]]);
    }

    public function getExportUrl(): string
    {
        return $this->urlBuilder->getUrl('mconnect_lowstock/digest/export');
    }

    public function getSendUrl(): string
    {
        return $this->urlBuilder->getUrl('mconnect_lowstock/digest/send');
    }

    public function getProductUrl(int $productId): string
    {
        return $this->urlBuilder->getUrl('catalog/product/edit', ['id' => $productId]);
    }

    public function getConfigUrl(): string
    {
        return $this->urlBuilder->getUrl('adminhtml/system_config/edit', ['section' => 'mconnect_low_stock_digest']);
    }
}
