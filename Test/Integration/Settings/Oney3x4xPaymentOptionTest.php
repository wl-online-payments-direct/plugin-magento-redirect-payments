<?php
declare(strict_types=1);

namespace Worldline\RedirectPayment\Test\Integration\Settings;

use Magento\Quote\Api\Data\CartInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Worldline\RedirectPayment\Service\CreateHostedCheckoutRequest\OneyOrderDataBuilder;
use Worldline\RedirectPayment\Service\HostedCheckout\CreateHostedCheckoutRequestBuilder;
use Worldline\RedirectPayment\Ui\ConfigProvider;
use Worldline\PaymentCore\Api\Data\PaymentProductsDetailsInterface;
use Worldline\PaymentCore\Api\QuoteResourceInterface;
use Worldline\PaymentCore\Api\Test\Infrastructure\ServiceStubSwitcherInterface;
use Worldline\RedirectPayment\WebApi\RedirectManagement;

/**
 * Oney request data: payment option (Oney 3x and Oney 4x only), requiresApproval, shipping method and product type
 */
class Oney3x4xPaymentOptionTest extends TestCase
{
    /**
     * @var QuoteResourceInterface
     */
    private $quoteExtendedRepository;

    /**
     * @var CreateHostedCheckoutRequestBuilder
     */
    private $createRequestBuilder;

    public function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->quoteExtendedRepository = $objectManager->get(QuoteResourceInterface::class);
        $this->createRequestBuilder = $objectManager->get(CreateHostedCheckoutRequestBuilder::class);
        $objectManager->get(ServiceStubSwitcherInterface::class)->setEnabled(true);
    }

    /**
     * @magentoAppIsolation enabled
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Customer/_files/customer_address.php
     * @magentoDataFixture Magento/Sales/_files/quote.php
     * @magentoConfigFixture default/currency/options/allow EUR
     * @magentoConfigFixture default/currency/options/base EUR
     * @magentoConfigFixture default/currency/options/default EUR
     * @magentoConfigFixture default/sales_email/general/async_sending 0
     * @magentoConfigFixture current_store payment/worldline_redirect_payment/active 1
     * @magentoConfigFixture current_store payment/worldline_redirect_payment_5146/active 1
     * @magentoConfigFixture current_store payment/worldline_redirect_payment_5146/oney3x_payment_option W3001
     * @magentoConfigFixture current_store payment/worldline_redirect_payment_5147/active 1
     * @magentoConfigFixture current_store payment/worldline_redirect_payment_5147/oney4x_payment_option W4001
     * @magentoConfigFixture current_store payment/worldline_redirect_payment_5148/active 1
     * @magentoConfigFixture current_store payment/worldline_redirect_payment_5148/oney3x4x_payment_option W3999
     * @magentoConfigFixture current_store payment/worldline_redirect_payment/payment_action authorize
     * @magentoConfigFixture current_store payment/worldline_redirect_payment/authorization_mode final
     * @magentoConfigFixture current_store worldline_connection/webhook/key test-X-Gcs-Keyid
     * @magentoConfigFixture current_store worldline_connection/webhook/secret_key test-X-Gcs-Signature
     * @dataProvider oneyPaymentProductsDataProvider
     */
    public function testOneyPaymentOption(int $payProductId, ?string $expectedPaymentOption): void
    {
        $quote = $this->getQuote($payProductId);

        $request = $this->createRequestBuilder->build($quote);
        $redirectPaymentMethodSI = $request->getRedirectPaymentMethodSpecificInput();

        // Oney is direct sale only: requiresApproval is false even with payment action "authorize"
        $this->assertFalse($redirectPaymentMethodSI->getRequiresApproval());
        $this->assertEquals($expectedPaymentOption, $redirectPaymentMethodSI->getPaymentOption());
        $this->assertEquals($payProductId, $redirectPaymentMethodSI->getPaymentProductId());

        $shippingMethod = $request->getOrder()->getShipping()->getMethod();
        $this->assertEquals(OneyOrderDataBuilder::SHIPPING_TYPE_CARRIER_THIRD_PARTY, $shippingMethod->getType());
        $this->assertEquals(OneyOrderDataBuilder::SHIPPING_SPEED_HOURS, $shippingMethod->getSpeed());
        $this->assertNotEmpty($shippingMethod->getName());

        foreach ($request->getOrder()->getShoppingCart()->getItems() as $lineItem) {
            $this->assertEquals(
                OneyOrderDataBuilder::PRODUCT_TYPE_PHYSICAL,
                $lineItem->getOrderLineDetails()->getProductType()
            );
        }
    }

    public function oneyPaymentProductsDataProvider(): array
    {
        return [
            'Oney 3x' => [PaymentProductsDetailsInterface::ONEY_3X_PRODUCT_ID, 'W3001'],
            'Oney 4x' => [PaymentProductsDetailsInterface::ONEY_4X_PRODUCT_ID, 'W4001'],
            // Oney 3x-4x is sent without a payment option, even when one is still in the configuration
            'Oney 3x-4x' => [PaymentProductsDetailsInterface::ONEY_3X_4X_PRODUCT_ID, null],
        ];
    }

    private function getQuote(int $payProductId): CartInterface
    {
        $quote = $this->quoteExtendedRepository->getQuoteByReservedOrderId('test01');
        $quote->setCustomerId(1);
        $quote->getPayment()->setMethod(ConfigProvider::CODE . '_' . $payProductId);
        $quote->getShippingAddress()->setShippingMethod('flatrate_flatrate');
        $quote->getShippingAddress()->setCollectShippingRates(true);
        $quote->getShippingAddress()->collectShippingRates();
        $quote->setCustomerEmail('example@worldline.com');
        $quote->getPayment()->setAdditionalInformation('payment_id', '3254564310_0');
        $quote->getPayment()->setAdditionalInformation('token_id', 'test');
        $quote->getPayment()->setAdditionalInformation(RedirectManagement::PAYMENT_PRODUCT_ID, $payProductId);
        $quote->collectTotals();
        $quote->save();

        return $quote;
    }
}
