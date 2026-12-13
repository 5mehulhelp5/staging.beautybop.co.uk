<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

class ReviewUrl
{
    private StoreManagerInterface $storeManager;
    private Token $token;

    public function __construct(
        StoreManagerInterface $storeManager,
        Token $token
    ) {
        $this->storeManager = $storeManager;
        $this->token = $token;
    }

    public function generate(
        string $rawToken,
        int $storeId
    ): string {
        if (!$this->token->isValidFormat($rawToken)) {
            throw new LocalizedException(
                __('Invalid review token.')
            );
        }

        if ($storeId <= 0) {
            throw new LocalizedException(
                __('Invalid review store.')
            );
        }

        $store = $this->storeManager->getStore($storeId);

        $url = $store->getUrl(
            'customerreviews/review/start',
            [
                '_secure' => true,
                '_nosid' => true,
                '_fragment' => $rawToken
            ]
        );

        $baseUrl = $store->getBaseUrl(
            UrlInterface::URL_TYPE_LINK,
            true
        );

        $expectedPath = rtrim(
            (string) parse_url($baseUrl, PHP_URL_PATH),
            '/'
        ) . '/customerreviews/review/start/';

        $parts = parse_url($url);
        $baseParts = parse_url($baseUrl);

        if (
            !is_array($parts)
            || !is_array($baseParts)
            || ($parts['scheme'] ?? '') !== 'https'
            || ($baseParts['scheme'] ?? '') !== 'https'
            || empty($parts['host'])
            || empty($baseParts['host'])
            || strcasecmp(
                $parts['host'],
                $baseParts['host']
            ) !== 0
            || ($parts['port'] ?? 443)
                !== ($baseParts['port'] ?? 443)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($baseParts['user'])
            || isset($baseParts['pass'])
            || isset($baseParts['query'])
            || isset($baseParts['fragment'])
            || ($parts['path'] ?? '') !== $expectedPath
            || !hash_equals(
                $rawToken,
                (string) ($parts['fragment'] ?? '')
            )
        ) {
            throw new LocalizedException(
                __('Unable to generate a secure review URL.')
            );
        }

        return $url;
    }
}
