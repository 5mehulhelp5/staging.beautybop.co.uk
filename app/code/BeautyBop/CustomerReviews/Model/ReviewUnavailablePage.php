<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;

class ReviewUnavailablePage
{
    public function __construct(
        private readonly PageFactory $pageFactory
    ) {
    }

    public function create(): Page
    {
        $result = $this->pageFactory->create(true);

        $result->addHandle('default');

        $result->addHandle(
            'customerreviews_review_unavailable'
        );

        $result->setHttpResponseCode(403);

        $headers = [
            'Cache-Control' =>
                'no-store, no-cache, must-revalidate, private, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY'
        ];

        foreach ($headers as $name => $value) {
            $result->setHeader($name, $value, true);
        }

        return $result;
    }
}
