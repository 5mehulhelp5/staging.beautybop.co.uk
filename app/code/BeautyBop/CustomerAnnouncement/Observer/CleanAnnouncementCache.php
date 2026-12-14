<?php

declare(strict_types=1);

namespace BeautyBop\CustomerAnnouncement\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\App\Cache\TypeListInterface;

class CleanAnnouncementCache implements ObserverInterface
{
    private TypeListInterface $cacheTypeList;

    public function __construct(
        TypeListInterface $cacheTypeList
    ) {
        $this->cacheTypeList = $cacheTypeList;
    }

    public function execute(Observer $observer): void
    {
        $this->cacheTypeList->cleanType('config');
        $this->cacheTypeList->cleanType('block_html');
        $this->cacheTypeList->cleanType('full_page');
    }
}
