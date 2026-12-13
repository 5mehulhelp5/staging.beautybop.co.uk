<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;

class ServiceReviewStatus
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly ReviewSession $reviewSession,
        private readonly StoreManagerInterface $storeManager,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderEligibility $orderEligibility
    ) {
    }

    public const STATUS_AVAILABLE = 'available';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_UNAVAILABLE = 'unavailable';

    public function canSubmit(): bool
    {
        return $this->getStatus() === self::STATUS_AVAILABLE;
    }

    public function getStatus(): string
    {
        $storeId = (int) $this->storeManager
            ->getStore()
            ->getId();

        if ($storeId <= 0) {
            return self::STATUS_UNAVAILABLE;
        }

        $request = $this->reviewSession
            ->getAuthorisedRequest($storeId);

        if ($request === null) {
            return self::STATUS_UNAVAILABLE;
        }

        $requestId = (int) ($request['request_id'] ?? 0);

        if ($requestId <= 0) {
            return self::STATUS_UNAVAILABLE;
        }

        $orderId = (int) ($request['order_id'] ?? 0);

        if ($orderId <= 0) {
            return self::STATUS_UNAVAILABLE;
        }

        try {
            $order = $this->orderRepository->get($orderId);
        } catch (NoSuchEntityException $exception) {
            return self::STATUS_UNAVAILABLE;
        }

        if (
            !$order instanceof Order
            || (int) $order->getEntityId() !== $orderId
            || (int) $order->getStoreId() !== $storeId
            || !$this->orderEligibility->isEligible($order)
        ) {
            return self::STATUS_UNAVAILABLE;
        }

        $connection = $this->resourceConnection
            ->getConnection();

        $table = $this->resourceConnection
            ->getTableName('beautybop_service_review');

        $existingReview = $connection->fetchOne(
            $connection->select()
                ->from($table, ['service_review_id'])
                ->where('request_id = ?', $requestId)
                ->limit(1)
        );

        return $existingReview === false
            ? self::STATUS_AVAILABLE
            : self::STATUS_SUBMITTED;
    }
}
