<?php
declare(strict_types=1);

namespace Mconnect\LowStockDigest\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Mconnect\LowStockDigest\Model\Config;

class SourceMode implements OptionSourceInterface
{
    /**
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => Config::MODE_AUTO, 'label' => __('Auto detect')],
            ['value' => Config::MODE_LEGACY, 'label' => __('Legacy stock items (cataloginventory_stock_item)')],
            ['value' => Config::MODE_MSI, 'label' => __('MSI source items (inventory_source_item)')],
        ];
    }
}
