<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;

class ReviewEmailReservation
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly Token $token
    ) {
    }

    public function reserve(
        int $requestId,
        int $storeId,
        string $rawToken
    ): bool {
        return $this->transition(
            $requestId,
            $storeId,
            $rawToken,
            ReviewRequest::STATUS_PENDING,
            ReviewRequest::STATUS_SENDING,
            true
        );
    }

    public function markSent(
        int $requestId,
        int $storeId,
        string $rawToken
    ): bool {
        return $this->transition(
            $requestId,
            $storeId,
            $rawToken,
            ReviewRequest::STATUS_SENDING,
            ReviewRequest::STATUS_SENT
        );
    }

    public function markFailed(
        int $requestId,
        int $storeId,
        string $rawToken
    ): bool {
        return $this->transition(
            $requestId,
            $storeId,
            $rawToken,
            ReviewRequest::STATUS_SENDING,
            ReviewRequest::STATUS_SEND_FAILED
        );
    }

    private function transition(
        int $requestId,
        int $storeId,
        string $rawToken,
        string $expectedStatus,
        string $newStatus,
        bool $requireUnexpired = false
    ): bool {
        if ($requestId <= 0 ||
            $storeId <= 0 ||
            !$this->token->isValidFormat($rawToken)) {
            return false;
        }

        $connection = $this->resourceConnection
            ->getConnection();

        if ($connection->getTransactionLevel() !== 0) {
            throw new LocalizedException(
                __('Review email status changes require an independent transaction.')
            );
        }

        $table = $this->resourceConnection->getTableName(
            'beautybop_review_request'
        );

        $now = gmdate('Y-m-d H:i:s');

        $data = [
            'status' => $newStatus
        ];

        if ($newStatus === ReviewRequest::STATUS_SENT) {
            $data['sent_at'] = $now;
        }

        $where = [
            'request_id = ?' => $requestId,
            'store_id = ?' => $storeId,
            'token_hash = ?' => $this->token->hash($rawToken),
            'status = ?' => $expectedStatus,
            'sent_at IS NULL',
            'completed_at IS NULL'
        ];

        if ($requireUnexpired) {
            $where['expires_at > ?'] = $now;
        }

        $affected = $connection->update(
            $table,
            $data,
            $where
        );

        return $affected === 1;
    }
}
