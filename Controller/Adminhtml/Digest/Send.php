<?php
declare(strict_types=1);

namespace Mconnect\LowStockDigest\Controller\Adminhtml\Digest;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Mconnect\LowStockDigest\Model\Config;
use Mconnect\LowStockDigest\Model\DigestSender;

class Send extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Mconnect_LowStockDigest::digest';

    /** @var DigestSender */
    private $digestSender;

    /** @var Config */
    private $config;

    public function __construct(Context $context, DigestSender $digestSender, Config $config)
    {
        parent::__construct($context);
        $this->digestSender = $digestSender;
        $this->config = $config;
    }

    public function execute(): ResultInterface
    {
        /** @var \Magento\Backend\Model\View\Result\Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $redirect->setPath('*/*/index');

        if (!$this->_formKeyValidator->validate($this->getRequest())) {
            $this->messageManager->addErrorMessage(__('Invalid form key. Reload the page and try again.'));
            return $redirect;
        }
        if (!$this->config->isEnabled()) {
            $this->messageManager->addErrorMessage(
                __('Low Stock Digest is disabled in Stores > Configuration > M-Connect Media > Low Stock Digest.')
            );
            return $redirect;
        }

        $result = $this->digestSender->send();
        if ($result['status'] === DigestSender::STATUS_ERROR) {
            $this->messageManager->addErrorMessage($result['message']);
        } else {
            $this->messageManager->addSuccessMessage($result['message']);
        }
        return $redirect;
    }
}
