<?php
declare(strict_types=1);

namespace Worldline\RedirectPayment\Service\CreateHostedCheckoutRequest;

use Magento\Framework\Event\ManagerInterface;
use Magento\Quote\Api\Data\CartInterface;
use Magento\Store\Model\StoreManagerInterface;
use OnlinePayments\Sdk\Domain\RedirectPaymentMethodSpecificInput;
use OnlinePayments\Sdk\Domain\RedirectPaymentMethodSpecificInputFactory;
use OnlinePayments\Sdk\Domain\RedirectPaymentProduct5402SpecificInputFactory;
use OnlinePayments\Sdk\Domain\RedirectPaymentProduct5408SpecificInputFactory;
use OnlinePayments\Sdk\Domain\RedirectPaymentProduct5412SpecificInputFactory;
use OnlinePayments\Sdk\Domain\RedirectPaymentProduct3112SpecificInputFactory;
use OnlinePayments\Sdk\Domain\RedirectPaymentProduct5300SpecificInputFactory;
use Worldline\PaymentCore\Api\Data\PaymentProductsDetailsInterface;
use Worldline\RedirectPayment\Gateway\Config\Config;
use Worldline\RedirectPayment\Ui\ConfigProvider;
use Worldline\RedirectPayment\WebApi\RedirectManagement;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class RedirectPaymentMethodSpecificInputDataBuilder
{
    public const RP_METHOD_SPECIFIC_INPUT = 'redirect_payment_method_specific_input';

    /**
     * Products that never require approval, regardless of the authorization mode
     */
    private const NO_APPROVAL_PRODUCT_IDS = [
        PaymentProductsDetailsInterface::MEALVOUCHERS_PRODUCT_ID,
        PaymentProductsDetailsInterface::PLEDG_PRODUCT_ID,
        PaymentProductsDetailsInterface::LINXO_CONNECT_PRODUCT_ID,
        PaymentProductsDetailsInterface::ILLICADO_PRODUCT_ID,
        PaymentProductsDetailsInterface::IN3_PRODUCT_ID,
        PaymentProductsDetailsInterface::BLIK_PRODUCT_ID,
    ];

    /**
     * @var Config
     */
    private $config;

    /**
     * @var ManagerInterface
     */
    private $eventManager;

    /**
     * @var RedirectPaymentMethodSpecificInputFactory
     */
    private $redirectPaymentMethodSpecificInputFactory;

    /**
     * @var RedirectPaymentProduct5408SpecificInputFactory
     */
    private $paymentProduct5408SIFactory;

    private $paymentProduct5412SIFactory;

    /**
     * @var RedirectPaymentProduct5402SpecificInputFactory
     */
    private $paymentProduct5402SIFactory;

    /**
     * @var RedirectPaymentProduct3112SpecificInputFactory
     */
    private $paymentProduct3112SIFactory;

    /**
     * @var RedirectPaymentProduct5300SpecificInputFactory
     */
    private $paymentProduct5300SIFactory;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    public function __construct(
        Config                                         $config,
        ManagerInterface                               $eventManager,
        RedirectPaymentMethodSpecificInputFactory      $redirectPaymentMethodSpecificInputFactory,
        RedirectPaymentProduct5408SpecificInputFactory $paymentProduct5408SIFactory,
        RedirectPaymentProduct5412SpecificInputFactory $paymentProduct5412SIFactory,
        RedirectPaymentProduct5402SpecificInputFactory $paymentProduct5402SIFactory,
        RedirectPaymentProduct3112SpecificInputFactory $paymentProduct3112SIFactory,
        RedirectPaymentProduct5300SpecificInputFactory $paymentProduct5300SIFactory,
        StoreManagerInterface $storeManager
    ) {
        $this->config = $config;
        $this->eventManager = $eventManager;
        $this->redirectPaymentMethodSpecificInputFactory = $redirectPaymentMethodSpecificInputFactory;
        $this->paymentProduct5408SIFactory = $paymentProduct5408SIFactory;
        $this->paymentProduct5412SIFactory = $paymentProduct5412SIFactory;
        $this->paymentProduct5402SIFactory = $paymentProduct5402SIFactory;
        $this->paymentProduct3112SIFactory = $paymentProduct3112SIFactory;
        $this->paymentProduct5300SIFactory = $paymentProduct5300SIFactory;
        $this->storeManager = $storeManager;
    }

    public function build(CartInterface $quote): RedirectPaymentMethodSpecificInput
    {
        $storeId = (int)$quote->getStoreId();
        /** @var RedirectPaymentMethodSpecificInput $redirectPaymentMethodSpecificInput */
        $redirectPaymentMethodSpecificInput = $this->redirectPaymentMethodSpecificInputFactory->create();
        $payProductId = $quote->getPayment()->getAdditionalInformation(RedirectManagement::PAYMENT_PRODUCT_ID);
        $authMode = $this->config->getAuthorizationMode($storeId);
        if ($this->isApprovalNotRequired($payProductId, $storeId)) {
            $redirectPaymentMethodSpecificInput->setRequiresApproval(false);
        } else {
            $redirectPaymentMethodSpecificInput->setRequiresApproval($authMode !== Config::AUTHORIZATION_MODE_SALE);
        }
        $this->applyOneyPaymentOption($redirectPaymentMethodSpecificInput, $payProductId, $storeId);
        if ($payProductId) {
            $redirectPaymentMethodSpecificInput->setPaymentProductId((int)$payProductId);
        }

        $paymentProduct5408SI = $this->paymentProduct5408SIFactory->create();
        $paymentProduct5408SI->setInstantPaymentOnly($this->config->getBankTransferMode($storeId));
        $redirectPaymentMethodSpecificInput->setPaymentProduct5408SpecificInput($paymentProduct5408SI);

        $paymentProduct5412SI = $this->paymentProduct5412SIFactory->create();
        $paymentProduct5412SI->setAdjustableAmount($this->config->isCvcoAdjustableAmount($storeId));
        $redirectPaymentMethodSpecificInput->setPaymentProduct5412SpecificInput($paymentProduct5412SI);

        $paymentProduct5402SI = $this->paymentProduct5402SIFactory->create();
        $paymentProduct5402SI->setCompleteRemainingPaymentAmount(true);
        $redirectPaymentMethodSpecificInput->setPaymentProduct5402SpecificInput($paymentProduct5402SI);

        $paymentProduct5300SI = $this->paymentProduct5300SIFactory->create();
        $redirectPaymentMethodSpecificInput->setPaymentProduct5300SpecificInput($paymentProduct5300SI);

        $paymentProduct3112SI = $this->paymentProduct3112SIFactory->create();
        $paymentProduct3112SI->setCompleteRemainingPaymentAmount(true);
        $redirectPaymentMethodSpecificInput->setPaymentProduct3112SpecificInput($paymentProduct3112SI);

        $args = ['quote' => $quote, self::RP_METHOD_SPECIFIC_INPUT => $redirectPaymentMethodSpecificInput];
        $this->eventManager->dispatch(ConfigProvider::CODE . '_redirect_payment_method_specific_input_builder', $args);

        return $redirectPaymentMethodSpecificInput;
    }

    /**
     * @param mixed $payProductId raw value from the quote payment additional information
     * @param int $storeId
     *
     * @return bool
     */
    private function isApprovalNotRequired($payProductId, int $storeId): bool
    {
        if (!$payProductId) {
            return false;
        }

        return in_array($payProductId, self::NO_APPROVAL_PRODUCT_IDS, true)
            || ($payProductId === PaymentProductsDetailsInterface::CHEQUE_VACANCES_CONNECT_PRODUCT_ID
                && $this->config->isCvcoAdjustableAmount($storeId))
            || $this->config->isOneyPaymentProduct((int)$payProductId);
    }

    /**
     * @param RedirectPaymentMethodSpecificInput $redirectPaymentMethodSpecificInput
     * @param mixed $payProductId raw value from the quote payment additional information
     * @param int $storeId
     *
     * @return void
     */
    private function applyOneyPaymentOption(
        RedirectPaymentMethodSpecificInput $redirectPaymentMethodSpecificInput,
        $payProductId,
        int $storeId
    ): void {
        if (!$payProductId || !$this->config->hasOneyPaymentOption((int)$payProductId)) {
            return;
        }

        $oneyPaymentOption = $this->config->getOneyPaymentOption((int)$payProductId, $storeId);
        if ($oneyPaymentOption !== '') {
            $redirectPaymentMethodSpecificInput->setPaymentOption($oneyPaymentOption);
        }
    }
}
