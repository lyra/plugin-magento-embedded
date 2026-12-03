<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Sogecommerce plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

namespace Lyranetwork\SogecommerceEmbedded\Helper;

use Lyranetwork\SogecommerceEmbedded\Model\Api\Form\Api as SogecommerceApi;

use Magento\Framework\Exception\NoSuchEntityException;

/**
 * Helper responsible for building checkout-related payloads sent to Sogecommerce API.
 */
class Checkout
{
    /**
     * Category repository used to resolve product category names.
     *
     * @var \Magento\Catalog\Model\CategoryRepository
     */
    protected $categoryRepository;

    /**
     * Module data helper (configuration and logging).
     *
     * @var \Lyranetwork\SogecommerceEmbedded\Helper\Data
     */
    protected $dataHelper;

    /**
     * Shipping configuration.
     *
     * @var \Magento\Shipping\Model\Config
     */
    protected $shippingConfig;

    /**
     * @param \Magento\Catalog\Model\CategoryRepository $categoryRepository Category repository
     * @param \Lyranetwork\SogecommerceEmbedded\Helper\Data $dataHelper Data helper
     * @param \Magento\Shipping\Model\Config $shippingConfig Shipping config
     */
    public function __construct(
        \Magento\Catalog\Model\CategoryRepository $categoryRepository,
        \Lyranetwork\SogecommerceEmbedded\Helper\Data $dataHelper,
        \Magento\Shipping\Model\Config $shippingConfig
    ) {
        $this->categoryRepository = $categoryRepository;
        $this->dataHelper = $dataHelper;
        $this->shippingConfig = $shippingConfig;
    }

    /**
     * Populate REST payload with cart (order) details expected by Sogecommerce API.
     *
     * @param \Magento\Sales\Api\Data\OrderInterface|\Magento\Sales\Model\Order $order
     * @param array $data Reference to Sogecommerce REST API payload to enrich
     * @return void
     */
    public function setCartData($order, &$data)
    {
        $notAllowed = '#[^A-Z0-9ÁÀÂÄÉÈÊËÍÌÎÏÓÒÔÖÚÙÛÜÇ ]#ui';

        // Used currency.
        $currency = SogecommerceApi::findCurrencyByAlphaCode($data['currency']);

        $subtotal = 0;

        // Load all products in the shopping cart.
        foreach ($order->getAllItems() as $item) {
            // Check to avoid sending the whole hierarchy of a configurable product.
            if (! $item->getParentItem()) {
                list($label, $priceInCents, $qty) = $this->getItemDetails($item, $currency);

                $productData = [
                    'productLabel' => preg_replace($notAllowed, ' ', $label),
                    'productRef' => $item->getProductId(),
                    'productQty' => $qty,
                    'productAmount' => $priceInCents,
                ];

                $data['customer']['shoppingCart']['cartItemInfo'][] = $productData;

                $subtotal += $priceInCents * $qty;
            }
        }

        $shippingAmount = $order->getShippingAmount();
        $shippingAmount = ! empty($shippingAmount) ? $currency->convertAmountToInteger($shippingAmount) : 0;
        if ($shippingAmount > 0) {
            $data['customer']['shoppingCart']['shippingAmount'] = $shippingAmount;
        }

        // Recalculate tax_amount to avoid rounding problems.
        $taxAmount = $data['amount'] - $subtotal - $shippingAmount;
        if ($taxAmount <= 0) { // When order is discounted.
            $taxAmount = $order->getTaxAmount();
            $taxAmount = ! empty($taxAmount) ? $currency->convertAmountToInteger($taxAmount) : 0;
        }

        if ($taxAmount > 0) {
            $data['customer']['shoppingCart']['taxAmount'] = $taxAmount;
        }

        // VAT amount for colombian payment means.
        $data['taxAmount'] = $taxAmount;
    }

    /**
     * Computes product label, amount and quantity for a given order item.
     *
     * @param \Magento\Sales\Model\Order\Item|mixed $item Order item
     * @param object $currency Currency helper having convertAmountToInteger()
     * @return array{0:string,1:int,2:int} Tuple [label, price_in_cents, qty]
     */
    private function getItemDetails($item, $currency): array
    {
        $product = $item->getProduct();
        $label = $item->getName();

        // Concat product label with one or two of its category names to make it clearer.
        $categoryIds = $product->getCategoryIds();
        if (is_array($categoryIds) && ! empty($categoryIds)) {
            try {
                if (isset($categoryIds[1]) && $categoryIds[1]) {
                    $category = $this->categoryRepository->get($categoryIds[1]);
                    $label = $category->getName() . ' I ' . $label;
                }

                if (isset($categoryIds[0])) {
                    $category = $this->categoryRepository->get($categoryIds[0]);
                    $label = $category->getName() . ' I ' . $label;
                }
            } catch (NoSuchEntityException $e) {
                $this->dataHelper->log(
                    "Exception while retrieving product category with code {$e->getCode()}: {$e->getMessage()}",
                    \Psr\Log\LogLevel::WARNING
                );
            }
        }

        $priceInCents = $currency->convertAmountToInteger($item->getPrice());
        $qty = (int) $item->getQtyOrdered();

        return [$label, $priceInCents, $qty];
    }
}