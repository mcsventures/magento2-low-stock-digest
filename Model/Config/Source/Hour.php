<?php
declare(strict_types=1);

namespace Mconnect\LowStockDigest\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Hour implements OptionSourceInterface
{
    /**
     * @return array<int, array{value: int, label: string}>
     */
    public function toOptionArray(): array
    {
        $options = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $options[] = ['value' => $hour, 'label' => sprintf('%02d:00', $hour)];
        }
        return $options;
    }
}
