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

namespace Maghos\Eet\Model\ResourceModel;

use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Maghos\Eet\Api\Data\RecordInterface;

class Record extends AbstractDb
{
    public const TABLE_NAME = 'maghos_eet_record';

    /**
     * Initialize main table and id field.
     *
     * @return void
     */
    protected function _construct(): void
    {
        $this->_init(self::TABLE_NAME, RecordInterface::RECORD_ID);
    }

    /**
     * @inheritDoc
     */
    protected function _prepareDataForSave(AbstractModel $object): array
    {
        // queue columns are written only by the queue methods, a model loaded earlier must not overwrite them
        return array_diff_key(parent::_prepareDataForSave($object), ['attempts' => true, 'scheduled_at' => true]);
    }

    /**
     * Queue the record for sending by the next cron run.
     *
     * @param int $recordId
     * @return void
     * @throws LocalizedException
     */
    public function queue(int $recordId): void
    {
        $this->getConnection()->update(
            $this->getMainTable(),
            ['attempts' => 0, 'scheduled_at' => new Expression('UTC_TIMESTAMP()')],
            ['id = ?' => $recordId]
        );
    }

    /**
     * Queue unsent records of the invoices or credit memos for sending by the next cron run, get their number.
     *
     * @param string $field
     * @param array $ids
     * @return int
     * @throws LocalizedException
     */
    public function queueUnsent(string $field, array $ids): int
    {
        if (!$ids) {
            return 0;
        }

        // rejected records are included too, they may pass once the certificate or config is fixed
        return $this->getConnection()->update(
            $this->getMainTable(),
            ['attempts' => 0, 'scheduled_at' => new Expression('UTC_TIMESTAMP()')],
            [$field . ' IN (?)' => $ids, 'status != ?' => RecordInterface::STATUS_SENT]
        );
    }

    /**
     * Schedule the next attempt in 10 minutes, or drop the record after three failed attempts.
     *
     * @param int $recordId
     * @param int $attempts
     * @return void
     * @throws LocalizedException
     */
    public function retry(int $recordId, int $attempts): void
    {
        $this->getConnection()->update(
            $this->getMainTable(),
            [
                'attempts' => $attempts,
                'scheduled_at' => $attempts < 3 ? new Expression('UTC_TIMESTAMP() + INTERVAL 10 MINUTE') : null,
            ],
            ['id = ?' => $recordId]
        );
    }

    /**
     * Remove the record from the queue.
     *
     * @param int $recordId
     * @return void
     * @throws LocalizedException
     */
    public function dequeue(int $recordId): void
    {
        $this->getConnection()->update($this->getMainTable(), ['scheduled_at' => null], ['id = ?' => $recordId]);
    }

    /**
     * Get failed attempts of the records due for sending, keyed by record id.
     *
     * @return array
     * @throws LocalizedException
     */
    public function getDue(): array
    {
        $connection = $this->getConnection();

        return $connection->fetchPairs(
            $connection->select()
                ->from($this->getMainTable(), ['id', 'attempts'])
                ->where('scheduled_at <= UTC_TIMESTAMP()')
                ->order('scheduled_at')
        );
    }
}
