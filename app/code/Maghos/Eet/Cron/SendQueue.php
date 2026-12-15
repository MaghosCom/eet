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

namespace Maghos\Eet\Cron;

use Maghos\Eet\Api\Data\RecordInterface;
use Maghos\Eet\Api\RecordRepositoryInterface;
use Maghos\Eet\Api\RecordSenderInterface;
use Maghos\Eet\Model\ResourceModel\Record as RecordResource;
use Psr\Log\LoggerInterface;

class SendQueue
{
    /** @var LoggerInterface */
    private LoggerInterface $logger;

    /** @var RecordRepositoryInterface */
    private RecordRepositoryInterface $recordRepository;

    /** @var RecordSenderInterface */
    private RecordSenderInterface $recordSender;

    /** @var RecordResource */
    private RecordResource $recordResource;

    /**
     * @param LoggerInterface $logger
     * @param RecordRepositoryInterface $recordRepository
     * @param RecordSenderInterface $recordSender
     * @param RecordResource $recordResource
     */
    public function __construct(
        LoggerInterface $logger,
        RecordRepositoryInterface $recordRepository,
        RecordSenderInterface $recordSender,
        RecordResource $recordResource
    ) {
        $this->logger = $logger;
        $this->recordRepository = $recordRepository;
        $this->recordSender = $recordSender;
        $this->recordResource = $recordResource;
    }

    /**
     * Send queued EET records due now; they are sent even if EET was disabled since.
     *
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function execute(): void
    {
        $successes = 0;
        $failures = 0;
        foreach ($this->recordResource->getDue() as $recordId => $attempts) {
            $status = RecordInterface::STATUS_ERROR;
            try {
                $record = $this->recordRepository->get((int)$recordId);
                if ($record->getStatus() !== RecordInterface::STATUS_SENT) {
                    $this->recordSender->resendRecord($record);
                }
                $status = $record->getStatus();
            } catch (\Throwable $e) {
                $this->logger->error('EET: sending of queued record ' . $recordId . ' failed: ' . $e->getMessage());
            }

            if ($status === RecordInterface::STATUS_ERROR) {
                $this->recordResource->retry((int)$recordId, (int)$attempts + 1);
                $failures++;
                continue;
            }
            $this->recordResource->dequeue((int)$recordId);
            $status === RecordInterface::STATUS_SENT ? $successes++ : $failures++;
        }

        if ($successes + $failures) {
            $this->logger->info("EET cron: $successes receipts sent, $failures failed or rejected.");
        }
    }
}
