<?php
/**
 *
 * Maghos_Eet Magento 2 extension
 *
 * NOTICE OF LICENSE
 *
 * Unauthorized copying of this file, via any medium is strictly prohibited
 * Proprietary and confidential
 *
 * @category Maghos
 * @package Maghos_Eet
 * @copyright Copyright (c) 2026 Maghos
 * @license http://www.maghos.com/business-license
 * @author Magento dev team <support@maghos.com>
 */
declare(strict_types=1);

namespace Maghos\Eet\Controller\Adminhtml\Creditmemo;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Sales\Model\ResourceModel\Order\Creditmemo\CollectionFactory;
use Magento\Ui\Component\MassAction\Filter;
use Maghos\Eet\Api\Data\RecordInterface;
use Maghos\Eet\Model\ResourceModel\Record as RecordResource;

class MassResend extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Maghos_Eet::resend';

    /** @var Filter */
    private Filter $filter;

    /** @var CollectionFactory */
    private CollectionFactory $collectionFactory;

    /** @var RecordResource */
    private RecordResource $recordResource;

    /**
     * @param Context $context
     * @param Filter $filter
     * @param CollectionFactory $collectionFactory
     * @param RecordResource $recordResource
     */
    public function __construct(
        Context $context,
        Filter $filter,
        CollectionFactory $collectionFactory,
        RecordResource $recordResource
    ) {
        parent::__construct($context);
        $this->filter = $filter;
        $this->collectionFactory = $collectionFactory;
        $this->recordResource = $recordResource;
    }

    /**
     * Queue unsent EET records of the selected credit memos for sending by cron.
     *
     * @return Redirect
     */
    public function execute(): Redirect
    {
        try {
            $ids = $this->filter->getCollection($this->collectionFactory->create())->getAllIds();
            $queued = $this->recordResource->queueUnsent(RecordInterface::CREDITMEMO_ID, $ids);
            if ($queued) {
                $this->messageManager->addSuccessMessage(__('%1 EET record(s) were queued for sending.', $queued));
            } else {
                $this->messageManager->addNoticeMessage(__('The selected items have no unsent EET records.'));
            }
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }

        /** @var Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);

        return $redirect->setPath('sales/creditmemo/');
    }
}
