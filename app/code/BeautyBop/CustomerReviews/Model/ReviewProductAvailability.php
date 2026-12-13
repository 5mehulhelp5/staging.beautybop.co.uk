<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Exception\NoSuchEntityException;

class ReviewProductAvailability
{
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository
    ) {
    }

    public function exists(
        int $productId,
        int $storeId
    ): bool {
        if ($productId <= 0 || $storeId <= 0) {
            return false;
        }

        try {
            $product = $this->productRepository->getById(
                $productId,
                false,
                $storeId,
                true
            );

            return (int) $product->getId() === $productId;

        } catch (NoSuchEntityException $exception) {
            return false;
        }
    }
}
