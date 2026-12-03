<?php
declare(strict_types=1);

namespace Mconnect\LowStockDigest\Controller\Adminhtml\Digest;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Mconnect\LowStockDigest\Model\Config;
use Mconnect\LowStockDigest\Model\CsvBuilder;
use Mconnect\LowStockDigest\Model\LowStockProvider;

class Export extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Mconnect_LowStockDigest::digest';

    /** @var LowStockProvider */
    private $provider;

    /** @var CsvBuilder */
    private $csvBuilder;

    /** @var Config */
    private $config;

    /** @var TimezoneInterface */
    private $timezone;

    public function __construct(
        Context $context,
        LowStockProvider $provider,
        CsvBuilder $csvBuilder,
        Config $config,
        TimezoneInterface $timezone
    ) {
        parent::__construct($context);
        $this->provider = $provider;
        $this->csvBuilder = $csvBuilder;
        $this->config = $config;
        $this->timezone = $timezone;
    }

    public function execute(): ResultInterface
    {
        $csv = $this->csvBuilder->build($this->provider->getItems($this->config->getMaxRows()));
        $fileName = 'low-stock-' . $this->timezone->date()->format('Y-m-d') . '.csv';

        /** @var \Magento\Framework\Controller\Result\Raw $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_RAW);
        $result->setHeader('Content-Type', 'text/csv; charset=utf-8', true);
        $result->setHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"', true);
        $result->setHeader('Cache-Control', 'no-store', true);
        $result->setContents($csv);
        return $result;
    }
}
