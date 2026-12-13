<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;

class ReviewEmailData
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly OrderEligibility $orderEligibility,
        private readonly ReviewUrl $reviewUrl,
        private readonly Token $token,
        private readonly ReviewProductAvailability $productAvailability
    ) {
    }

    public function prepare(
        int $requestId,
        string $rawToken
    ): array {
        if ($requestId <= 0 ||
            !$this->token->isValidFormat($rawToken)) {
            throw new LocalizedException(
                __('Invalid review invitation.')
            );
        }

        $connection = $this->resourceConnection->getConnection();

        $requestTable = $this->resourceConnection->getTableName(
            'beautybop_review_request'
        );

        $itemTable = $this->resourceConnection->getTableName(
            'beautybop_review_item'
        );

        $request = $connection->fetchRow(
            $connection->select()
                ->from($requestTable)
                ->where('request_id = ?', $requestId)
        );

        if (!$request ||
            $request['status'] !== ReviewRequest::STATUS_PENDING ||
            !empty($request['sent_at']) ||
            !empty($request['completed_at']) ||
            $request['expires_at'] <= gmdate('Y-m-d H:i:s') ||
            !hash_equals(
                (string) $request['token_hash'],
                $this->token->hash($rawToken)
            )) {
            throw new LocalizedException(
                __('The review invitation is invalid or expired.')
            );
        }

        $storeId = (int) $request['store_id'];
        $orderId = (int) $request['order_id'];

        $order = $this->orderRepository->get($orderId);

        if (!$order instanceof Order ||
            $storeId <= 0 ||
            (int) $order->getStoreId() !== $storeId ||
            !$this->orderEligibility->isEligible($order)) {
            throw new LocalizedException(
                __('The order is not eligible for a review email.')
            );
        }

        $email = (string) $order->getCustomerEmail();

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new LocalizedException(
                __('Invalid customer email address.')
            );
        }

        $reviewItems = $connection->fetchAll(
            $connection->select()
                ->from($itemTable)
                ->where('request_id = ?', $requestId)
                ->where('submitted_at IS NULL')
                ->where('review_id IS NULL')
                ->order('item_id ASC')
        );

        $orderItems = [];

        foreach ($order->getAllVisibleItems() as $item) {
            $orderItems[(int) $item->getItemId()] = $item;
        }

        $products = [];

        foreach ($reviewItems as $reviewItem) {
            $orderItemId = (int) $reviewItem['order_item_id'];
            $productId = (int) $reviewItem['product_id'];

            $item = $orderItems[$orderItemId] ?? null;

            if ($item === null ||
                $productId <= 0 ||
                (int) $item->getProductId() !== $productId ||
                $item->getIsVirtual() ||
                $item->getProductType() !== 'simple') {
                continue;
            }

            $requiredQty = (float) $item->getQtyOrdered()
                - (float) $item->getQtyCanceled();

            if ($requiredQty <= 0 ||
                (float) $item->getQtyRefunded() > 0 ||
                (float) $item->getQtyShipped() < $requiredQty) {
                continue;
            }

            if (!$this->productAvailability->exists(
                $productId,
                $storeId
            )) {
                continue;
            }

            $products[] = [
                'product_id' => $productId,
                'name' => (string) $item->getName(),
                'image_url' => $this->getProductImageUrl(
                    $productId,
                    $storeId
                )
            ];
        }

        if (!$products) {
            throw new LocalizedException(
                __('No eligible review products were found.')
            );
        }

        $url = $this->reviewUrl->generate(
            $rawToken,
            $storeId
        );

        $urlParts = parse_url($url);

        if (!is_array($urlParts) ||
            ($urlParts['scheme'] ?? '') !== 'https' ||
            empty($urlParts['host']) ||
            isset($urlParts['user']) ||
            isset($urlParts['pass']) ||
            !hash_equals(
                $rawToken,
                (string) ($urlParts['fragment'] ?? '')
            )) {
            throw new LocalizedException(
                __('Unable to generate a secure review URL.')
            );
        }

        return [
            'request_id' => $requestId,
            'order_id' => $orderId,
            'store_id' => $storeId,
            'customer_email' => $email,
            'customer_first_name' => $this->getFirstName($order),
            'review_url' => $url,
            'review_products' => $products
        ];
    }

    private function getFirstName(Order $order): string
    {
        $firstName = trim(
            (string) $order->getCustomerFirstname()
        );

        if ($firstName === '' && $order->getBillingAddress()) {
            $firstName = trim(
                (string) $order->getBillingAddress()->getFirstname()
            );
        }

        return $firstName !== '' ? $firstName : 'there';
    }

    private function getProductImageUrl(
        int $productId,
        int $storeId
    ): string {
        try {
            $product = $this->productRepository->getById(
                $productId,
                false,
                $storeId
            );
        } catch (NoSuchEntityException $exception) {
            return '';
        }

        $image = (string) $product->getImage();

        if ($image === '' || $image === 'no_selection') {
            return '';
        }

        $store = $this->storeManager->getStore($storeId);

        $mediaUrl = $store->getBaseUrl(
            UrlInterface::URL_TYPE_MEDIA,
            true
        );

        $url = rtrim($mediaUrl, '/')
            . '/catalog/product/'
            . ltrim($image, '/');

        return parse_url($url, PHP_URL_SCHEME) === 'https'
            ? $url
            : '';
    }
}
