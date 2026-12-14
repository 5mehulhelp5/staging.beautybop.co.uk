<?php

declare(strict_types=1);

namespace BeautyBop\CustomerAnnouncement\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

class Announcement implements ArgumentInterface
{
    private const CONFIG_PATH = 'beautybop_announcement/general/';

    private ScopeConfigInterface $scopeConfig;

    public function __construct(
        ScopeConfigInterface $scopeConfig
    ) {
        $this->scopeConfig = $scopeConfig;
    }

    private function getConfig(string $field): string
    {
        return trim((string) $this->scopeConfig->getValue(
            self::CONFIG_PATH . $field,
            ScopeInterface::SCOPE_STORE
        ));
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::CONFIG_PATH . 'enabled',
            ScopeInterface::SCOPE_STORE
        ) && (
            $this->getTitle() !== '' ||
            $this->getMessage() !== ''
        );
    }

    public function getTitle(): string
    {
        return $this->getConfig('title');
    }

    public function getMessage(): string
    {
        return $this->getConfig('message');
    }

    public function getBackgroundColor(): string
    {
        return $this->validateColor(
            $this->getConfig('background_color'),
            '#14533D'
        );
    }

    public function getTextColor(): string
    {
        return $this->validateColor(
            $this->getConfig('text_color'),
            '#FFFFFF'
        );
    }

    private function validateColor(
        string $color,
        string $fallback
    ): string {
        return preg_match('/^#[0-9a-fA-F]{6}$/D', $color)
            ? $color
            : $fallback;
    }

    public function getCtaText(): string
    {
        return $this->getConfig('cta_text');
    }

    public function getCtaUrl(): string
    {
        $url = $this->getConfig('cta_url');

        if ($url === '') {
            return '';
        }

        if (preg_match('/[\x00-\x20\x7f]/', $url)
            || strpos($url, '\\') !== false) {
            return '';
        }

        if (strpos($url, '/') === 0
            && strpos($url, '//') !== 0) {
            return $url;
        }

        if (filter_var($url, FILTER_VALIDATE_URL)
            && strtolower((string) parse_url(
                $url,
                PHP_URL_SCHEME
            )) === 'https'
            && parse_url($url, PHP_URL_USER) === null
            && parse_url($url, PHP_URL_PASS) === null) {
            return $url;
        }

        return '';
    }

    public function isDismissible(): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::CONFIG_PATH . 'dismissible',
            ScopeInterface::SCOPE_STORE
        );
    }

    public function getAnnouncementId(): string
    {
        return hash('sha256', serialize([
            $this->getTitle(),
            $this->getMessage(),
            $this->getCtaText(),
            $this->getCtaUrl()
        ]));
    }
}
