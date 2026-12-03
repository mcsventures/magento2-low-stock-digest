<?php
declare(strict_types=1);

namespace Mconnect\LowStockDigest\Controller\Adminhtml\Digest;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Mconnect_LowStockDigest::digest';

    public function execute(): ResultInterface
    {
        /** @var \Magento\Backend\Model\View\Result\Page $resultPage */
        $resultPage = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $resultPage->setActiveMenu('Mconnect_LowStockDigest::digest');
        $resultPage->getConfig()->getTitle()->prepend(__('Low Stock Digest'));
        return $resultPage;
    }
}
