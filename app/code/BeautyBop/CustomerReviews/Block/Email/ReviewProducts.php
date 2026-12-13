<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Block\Email;

use Magento\Framework\View\Element\Template;

class ReviewProducts extends Template
{
    protected $_template =
        'BeautyBop_CustomerReviews::email/review-products.phtml';

    public function getReviewProducts(): array
    {
        $products = $this->getData('review_products');

        return is_array($products) ? $products : [];
    }

    public function getReviewUrl(): string
    {
        return (string) $this->getData('review_url');
    }
}
