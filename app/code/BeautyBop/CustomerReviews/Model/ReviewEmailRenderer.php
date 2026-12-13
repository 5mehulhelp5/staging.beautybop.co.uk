<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use BeautyBop\CustomerReviews\Block\Email\ReviewProducts;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\LayoutFactory;

class ReviewEmailRenderer
{
    public function __construct(
        private readonly LayoutFactory $layoutFactory
    ) {
    }

    public function renderProducts(array $data): string
    {
        $products = $data['review_products'] ?? [];
        $reviewUrl = $data['review_url'] ?? '';

        if (!is_array($products) ||
            !$products ||
            !is_string($reviewUrl) ||
            $reviewUrl === '' ||
            parse_url($reviewUrl, PHP_URL_SCHEME) !== 'https') {
            throw new LocalizedException(
                __('Invalid review email product data.')
            );
        }

        $layout = $this->layoutFactory->create();

        $block = $layout->createBlock(
            ReviewProducts::class
        );

        $block->setData('review_products', $products);
        $block->setData('review_url', $reviewUrl);
        $block->setData('cache_lifetime', null);

        $html = $block->toHtml();

        if (trim($html) === '') {
            throw new LocalizedException(
                __('Unable to render review email products.')
            );
        }

        return $html;
    }

    public function getTemplateVariables(array $data): array
    {
        return [
            'customer_first_name' =>
                (string) ($data['customer_first_name'] ?? 'there'),

            'review_url' =>
                (string) ($data['review_url'] ?? ''),

            'products_html' =>
                $this->renderProducts($data)
        ];
    }
}
