<?php
declare(strict_types=1);

namespace Worldline\RedirectPayment\Gateway\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Payment\Gateway\Config\Config as PaymentGatewayConfig;
use Magento\Store\Model\ScopeInterface;
use Worldline\PaymentCore\Api\Data\PaymentProductsDetailsInterface;

class Config extends PaymentGatewayConfig
{
    public const KEY_ACTIVE = 'active';
    public const AUTHORIZATION_MODE = 'authorization_mode';
    public const PAYMENT_ACTION = 'payment_action';
    public const AUTHORIZATION_MODE_FINAL = 'FINAL_AUTHORIZATION';
    public const AUTHORIZATION_MODE_PRE = 'PRE_AUTHORIZATION';
    public const AUTHORIZATION_MODE_SALE = 'SALE';
    public const AUTHORIZE_CAPTURE = 'authorize_capture';
    public const TEMPLATE_ID = 'template_id';
    public const KEY_CART_LINES = 'cart_lines';
    public const SESSION_TIMEOUT = 'session_timeout';
    public const SHOW_RESULT_PAGE = 'show_result_page';

    public const REDIRECT_PAYMENT_PATH = "payment/worldline_redirect_payment_";
    public const VAULT_ACTIVE = 'payment/worldline_redirect_payment_vault/active';

    public const DIRECT_DEBIT_RECURRENCE_TYPE = 'payment/worldline_redirect_payment_771/direct_debit_recurrence_type';
    public const DIRECT_DEBIT_SIGNATURE_TYPE = 'payment/worldline_redirect_payment_771/direct_debit_signature_type';

    public const ONEY_PRODUCT_IDS = [
        PaymentProductsDetailsInterface::ONEY_3X_PRODUCT_ID,
        PaymentProductsDetailsInterface::ONEY_4X_PRODUCT_ID,
        PaymentProductsDetailsInterface::ONEY_3X_4X_PRODUCT_ID,
    ];

    /**
     * Only the Oney products with a fixed number of instalments carry a payment option; Oney 3x-4x does not.
     */
    public const ONEY_PAYMENT_OPTION_FIELDS = [
        PaymentProductsDetailsInterface::ONEY_3X_PRODUCT_ID => 'oney3x_payment_option',
        PaymentProductsDetailsInterface::ONEY_4X_PRODUCT_ID => 'oney4x_payment_option',
    ];

    public const INTERSOLVE_GIFT_CARDS = 'payment/worldline_redirect_payment_5700/gift_cards';

    public const BANK_TRANSFER_MODE = 'payment/worldline_redirect_payment_5408/bank_transfer_mode';
    public const BANK_TRANSFER_DESCRIPTOR = 'payment/worldline_redirect_payment_5408/bank_transfer_descriptor';

    public const CVCO_ADJUSTABLE_AMOUNT = 'payment/worldline_redirect_payment_5412/adjustable_amount';

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        $methodCode = null,
        $pathPattern = PaymentGatewayConfig::DEFAULT_PATH_PATTERN
    ) {
        parent::__construct($scopeConfig, $methodCode, $pathPattern);
        $this->scopeConfig = $scopeConfig;
    }

    public function isActive(?int $storeId = null): bool
    {
        return (bool) $this->getValue(self::KEY_ACTIVE, $storeId);
    }

    public function isVaultActive(?int $storeId = null): bool
    {
        return (bool)$this->scopeConfig->isSetFlag(self::VAULT_ACTIVE, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function getAuthorizationMode(?int $storeId = null): string
    {
        if ($this->getValue(self::PAYMENT_ACTION, $storeId) === self::AUTHORIZE_CAPTURE) {
            return self::AUTHORIZATION_MODE_SALE;
        }

        $authorizationMode = (string) $this->getValue(self::AUTHORIZATION_MODE, $storeId);
        if ($authorizationMode === 'pre') {
            return self::AUTHORIZATION_MODE_PRE;
        }

        return self::AUTHORIZATION_MODE_FINAL;
    }

    public function getTemplateId(?int $storeId = null): string
    {
        return (string) $this->getValue(self::TEMPLATE_ID, $storeId);
    }

    public function isPaymentProductActive(int $payProductId, ?int $storeId = null): bool
    {
        return (bool)$this->scopeConfig->isSetFlag(
            self::REDIRECT_PAYMENT_PATH . $payProductId . '/' . self::KEY_ACTIVE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function isCartLines(?int $storeId = null): bool
    {
        return (bool) $this->getValue(self::KEY_CART_LINES, $storeId);
    }

    public function isProcessMealvouchers(?int $storeId = null): bool
    {
        return $this->isPaymentProductActive(PaymentProductsDetailsInterface::MEALVOUCHERS_PRODUCT_ID, $storeId);
    }

    public function getDirectDebitRecurrenceType(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(
            self::DIRECT_DEBIT_RECURRENCE_TYPE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getDirectDebitSignatureType(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(
            self::DIRECT_DEBIT_SIGNATURE_TYPE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function isOneyPaymentProduct(int $payProductId): bool
    {
        return in_array($payProductId, self::ONEY_PRODUCT_IDS, true);
    }

    public function hasOneyPaymentOption(int $payProductId): bool
    {
        return isset(self::ONEY_PAYMENT_OPTION_FIELDS[$payProductId]);
    }

    public function getOneyPaymentOption(int $payProductId, ?int $storeId = null): string
    {
        if (!$this->hasOneyPaymentOption($payProductId)) {
            return '';
        }

        return (string) $this->scopeConfig->getValue(
            self::REDIRECT_PAYMENT_PATH . $payProductId . '/' . self::ONEY_PAYMENT_OPTION_FIELDS[$payProductId],
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getIntersolveGiftCards(?int $storeId = null): ?array
    {
        $giftCards = $this->scopeConfig->getValue(self::INTERSOLVE_GIFT_CARDS, ScopeInterface::SCOPE_STORE, $storeId);
        if (!$giftCards) {
            return null;
        }

        return explode(",", (string)$giftCards);
    }

    public function getSessionTimeout(?int $storeId = null): int
    {
        return (int) $this->getValue(self::SESSION_TIMEOUT, $storeId);
    }

    public function getBankTransferMode(?int $storeId = null): bool
    {
        return (bool) $this->scopeConfig->getValue(
            self::BANK_TRANSFER_MODE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function isShowResultPageEnabled(?int $storeId = null): bool
    {
        return (bool) $this->getValue(self::SHOW_RESULT_PAGE, $storeId);
    }

    public function getBankTransferDescriptor(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(
            self::BANK_TRANSFER_DESCRIPTOR,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function isCvcoAdjustableAmount(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::CVCO_ADJUSTABLE_AMOUNT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }
}
