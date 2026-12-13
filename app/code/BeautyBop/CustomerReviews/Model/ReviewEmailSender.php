<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Mail\Template\TransportBuilderFactory;
use Magento\Framework\Mail\TransportInterface;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class ReviewEmailSender
{
    private const TEMPLATE_IDENTIFIER =
        'beautybop_customer_review_invitation';

    private const SENDER_IDENTITY = 'general';

    public function __construct(
        private readonly ReviewEmailData $reviewEmailData,
        private readonly ReviewEmailRenderer $reviewEmailRenderer,
        private readonly TransportBuilderFactory $transportBuilderFactory,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly Emulation $emulation,
        private readonly ReviewEmailReservation $reviewEmailReservation,
        private readonly LoggerInterface $logger
    ) {
    }

    public function prepareTransport(
        int $requestId,
        string $rawToken
    ): TransportInterface {
        $data = $this->reviewEmailData->prepare(
            $requestId,
            $rawToken
        );

        $storeId = (int) $data['store_id'];

        if ($storeId <= 0) {
            throw new LocalizedException(
                __('Invalid review invitation store.')
            );
        }

        $this->assertEmailEnabled($storeId);

        $originalStoreId = (int) $this->storeManager
            ->getStore()
            ->getId();

        $this->emulation->startEnvironmentEmulation(
            $storeId,
            'frontend',
            true
        );

        try {
            if ((int) $this->storeManager->getStore()->getId()
                !== $storeId) {
                throw new LocalizedException(
                    __('Unable to initialise the review email store.')
                );
            }

            $variables = $this->reviewEmailRenderer
                ->getTemplateVariables($data);

        } finally {
            $this->emulation->stopEnvironmentEmulation();
        }

        try {
            $this->storeManager->setCurrentStore($storeId);

            $builder = $this->transportBuilderFactory->create();

            return $builder
                ->setTemplateIdentifier(
                    self::TEMPLATE_IDENTIFIER
                )
                ->setTemplateOptions([
                    'area' => 'frontend',
                    'store' => $storeId
                ])
                ->setTemplateVars($variables)
                ->setFromByScope(
                    self::SENDER_IDENTITY,
                    $storeId
                )
                ->addTo($data['customer_email'])
                ->getTransport();

        } finally {
            $this->storeManager->setCurrentStore(
                $originalStoreId
            );
        }
    }

    public function send(
        int $requestId,
        string $rawToken,
        string $expectedRecipient
    ): void {
        $data = $this->reviewEmailData->prepare(
            $requestId,
            $rawToken
        );

        $storeId = (int) $data['store_id'];

        if (!filter_var(
            $expectedRecipient,
            FILTER_VALIDATE_EMAIL
        ) || $data['customer_email'] !== $expectedRecipient) {
            throw new LocalizedException(
                __('Review email recipient does not match.')
            );
        }

        $transport = $this->prepareTransport(
            $requestId,
            $rawToken
        );

        $mail = \Laminas\Mail\Message::fromString(
            $transport->getMessage()->getRawMessage()
        );

        $recipients = [];

        foreach ($mail->getTo() as $address) {
            $recipients[] = $address->getEmail();
        }

        if ($recipients !== [$expectedRecipient] ||
            $mail->getCc()->count() !== 0 ||
            $mail->getBcc()->count() !== 0) {
            throw new LocalizedException(
                __('Unexpected review email recipients.')
            );
        }

        $originalStoreId = (int) $this->storeManager
            ->getStore()
            ->getId();

        try {
            $this->storeManager->setCurrentStore($storeId);

            $this->assertEmailEnabled($storeId);

            if (!$this->reviewEmailReservation->reserve(
                $requestId,
                $storeId,
                $rawToken
            )) {
                throw new LocalizedException(
                    __('Review invitation is not available for sending.')
                );
            }

            try {
                $transport->sendMessage();

            } catch (\Throwable $exception) {

                try {
                    $markedFailed = $this->reviewEmailReservation
                        ->markFailed(
                            $requestId,
                            $storeId,
                            $rawToken
                        );

                    if (!$markedFailed) {
                        $this->logFailure(
                            'critical',
                            'mark_failed_rejected',
                            $requestId,
                            $storeId
                        );
                    }
                } catch (\Throwable $statusException) {
                    $this->logFailure(
                        'critical',
                        'mark_failed_exception',
                        $requestId,
                        $storeId,
                        $statusException
                    );
                }

                $this->logFailure(
                    'error',
                    'transport_failure',
                    $requestId,
                    $storeId,
                    $exception
                );

                throw new LocalizedException(
                    __('Review email sending failed or its outcome is uncertain. Do not retry automatically.')
                );
            }

            try {
                $markedSent = $this->reviewEmailReservation->markSent(
                    $requestId,
                    $storeId,
                    $rawToken
                );
            } catch (\Throwable $exception) {
                $this->logFailure(
                    'critical',
                    'activation_exception',
                    $requestId,
                    $storeId,
                    $exception
                );

                throw new LocalizedException(
                    __('Email handed to transport but invitation activation failed. Manual investigation required.')
                );
            }

            if (!$markedSent) {
                $this->logFailure(
                    'critical',
                    'activation_rejected',
                    $requestId,
                    $storeId
                );

                throw new LocalizedException(
                    __('Email handed to transport but invitation activation failed. Do not resend.')
                );
            }

        } finally {
            $this->storeManager->setCurrentStore(
                $originalStoreId
            );
        }
    }

    private function logFailure(
        string $level,
        string $operation,
        int $requestId,
        int $storeId,
        ?\Throwable $exception = null
    ): void {
        $context = [
            'request_id' => $requestId,
            'store_id' => $storeId,
            'operation' => $operation,
            'manual_investigation_required' => true
        ];

        if ($exception !== null) {
            $context['exception_type'] = get_class($exception);
        }

        try {
            $this->logger->log(
                $level,
                'BeautyBop customer review email failure.',
                $context
            );
        } catch (\Throwable $loggingException) {
            // Logging must not interrupt email failure handling.
        }
    }

    private function assertEmailEnabled(int $storeId): void
    {
        if ($this->scopeConfig->isSetFlag(
            'system/smtp/disable',
            ScopeInterface::SCOPE_STORE,
            $storeId
        )) {
            throw new LocalizedException(
                __('Email sending is disabled for this store.')
            );
        }
    }
}
