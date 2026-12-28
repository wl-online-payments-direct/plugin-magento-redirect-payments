<?php
declare(strict_types=1);

namespace Worldline\RedirectPayment\Service\CreateHostedCheckoutRequest;

use Magento\Quote\Api\Data\CartInterface;
use OnlinePayments\Sdk\Domain\Order;
use OnlinePayments\Sdk\Domain\ShippingFactory;
use OnlinePayments\Sdk\Domain\ShippingMethod;
use OnlinePayments\Sdk\Domain\ShippingMethodFactory;

/**
 * Order data that Oney (3x, 4x, 3x-4x) requires on top of the common request.
 *
 * - order.shipping.method: how the order is delivered. Sent also when the cart has only virtual products.
 * - orderLineDetails.productType on every cart line: "4" for a virtual product, "1" for every other line.
 */
class OneyOrderDataBuilder
{
    public const SHIPPING_TYPE_CARRIER_THIRD_PARTY = 'carrier-third-party';
    public const SHIPPING_TYPE_COLLECT_AT_MERCHANT_STORE = 'collect-at-merchant-store';
    public const SHIPPING_SPEED_HOURS = 48;

    public const PRODUCT_TYPE_PHYSICAL = '1';
    public const PRODUCT_TYPE_DIGITAL = '4';

    /**
     * Shipping method code of Magento In-Store Pickup (carrier "instore", method "pickup")
     */
    public const IN_STORE_PICKUP_METHOD = 'instore_pickup';

    /**
     * @var ShippingFactory
     */
    private $shippingFactory;

    /**
     * @var ShippingMethodFactory
     */
    private $shippingMethodFactory;

    public function __construct(
        ShippingFactory $shippingFactory,
        ShippingMethodFactory $shippingMethodFactory
    ) {
        $this->shippingFactory = $shippingFactory;
        $this->shippingMethodFactory = $shippingMethodFactory;
    }

    public function build(Order $order, CartInterface $quote): void
    {
        $this->addShippingMethod($order, $quote);
        $this->addProductTypes($order, $quote);
    }

    private function addShippingMethod(Order $order, CartInterface $quote): void
    {
        $shipping = $order->getShipping() ?: $this->shippingFactory->create();

        /** @var ShippingMethod $shippingMethod */
        $shippingMethod = $this->shippingMethodFactory->create();
        $shippingMethod->setType($this->getShippingType($quote));
        $shippingMethod->setName($this->getShippingName($quote));
        $shippingMethod->setSpeed(self::SHIPPING_SPEED_HOURS);

        $shipping->setMethod($shippingMethod);
        $order->setShipping($shipping);
    }

    private function getShippingType(CartInterface $quote): string
    {
        if ($this->getShippingMethodCode($quote) === self::IN_STORE_PICKUP_METHOD) {
            return self::SHIPPING_TYPE_COLLECT_AT_MERCHANT_STORE;
        }

        return self::SHIPPING_TYPE_CARRIER_THIRD_PARTY;
    }

    /**
     * Name of the shipping method as the customer saw it at checkout, or the store name when the cart is not shipped
     *
     * @param CartInterface $quote
     * @return string
     */
    private function getShippingName(CartInterface $quote): string
    {
        $shippingAddress = $quote->isVirtual() ? null : $quote->getShippingAddress();
        $description = $shippingAddress ? trim((string)$shippingAddress->getShippingDescription()) : '';
        if ($description !== '') {
            return $description;
        }

        return (string)$quote->getStore()->getFrontendName();
    }

    private function getShippingMethodCode(CartInterface $quote): string
    {
        if ($quote->isVirtual() || !$quote->getShippingAddress()) {
            return '';
        }

        return (string)$quote->getShippingAddress()->getShippingMethod();
    }

    /**
     * Product type of each cart line, from the quote item it was built from
     *
     * The cart lines are built from the quote items in the same order (child items skipped);
     * a line without a quote item (the rounding adjustment) is sent as physical.
     *
     * @param Order $order
     * @param CartInterface $quote
     * @return void
     */
    private function addProductTypes(Order $order, CartInterface $quote): void
    {
        $shoppingCart = $order->getShoppingCart();
        if (!$shoppingCart || !$shoppingCart->getItems()) {
            return;
        }

        $productTypes = [];
        foreach ($quote->getAllItems() as $item) {
            if ($item->getParentItem()) {
                continue;
            }

            $isVirtual = $item->getProduct() && $item->getProduct()->getIsVirtual();
            $productTypes[] = $isVirtual ? self::PRODUCT_TYPE_DIGITAL : self::PRODUCT_TYPE_PHYSICAL;
        }

        foreach (array_values($shoppingCart->getItems()) as $index => $lineItem) {
            $orderLineDetails = $lineItem->getOrderLineDetails();
            if (!$orderLineDetails) {
                continue;
            }

            $orderLineDetails->setProductType($productTypes[$index] ?? self::PRODUCT_TYPE_PHYSICAL);
        }
    }
}
