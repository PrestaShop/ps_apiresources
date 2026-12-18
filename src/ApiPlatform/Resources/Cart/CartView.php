<?php
/**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

declare(strict_types=1);

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\Cart;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use PrestaShop\Module\APIResources\ApiPlatform\Resources\Cart\Dto\CartViewCartRule;
use PrestaShop\Module\APIResources\ApiPlatform\Resources\Cart\Dto\CartViewCustomer;
use PrestaShop\Module\APIResources\ApiPlatform\Resources\Cart\Dto\CartViewOrder;
use PrestaShop\Module\APIResources\ApiPlatform\Resources\Cart\Dto\CartViewProduct;
use PrestaShop\Module\APIResources\ApiPlatform\Resources\Cart\Dto\CartViewSummary;
use PrestaShop\PrestaShop\Core\Domain\Cart\Exception\CartException;
use PrestaShop\PrestaShop\Core\Domain\Cart\Exception\CartNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Cart\Query\GetCartForViewing;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGet;
use Symfony\Component\HttpFoundation\Response;

/**
 * The query result is mostly made of flat legacy arrays whose snake_case keys would land as-is in the JSON contract.
 * QUERY_MAPPING copies each value into a new camelCase root path, named after the Cart resource when both expose the
 * same value. The original containers (customerInformation, orderInformation, cartSummary) are deliberately not
 * declared below, so denormalization drops them.
 */
#[ApiResource(
    operations: [
        new CQRSGet(
            uriTemplate: '/carts/{cartId}/view',
            extraProperties: Cart::VERSION_GATE,
            requirements: ['cartId' => '\d+'],
            CQRSQuery: GetCartForViewing::class,
            scopes: ['cart_read'],
            CQRSQueryMapping: self::QUERY_MAPPING,
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    // Order matters, the first match wins: CartNotFoundException extends CartException.
    exceptionToStatus: [
        CartNotFoundException::class => Response::HTTP_NOT_FOUND,
        CartException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class CartView
{
    #[ApiProperty(identifier: true)]
    public int $cartId;

    #[ApiProperty(openapiContext: ['type' => 'integer', 'example' => 1])]
    public int $currencyId;

    public CartViewCustomer $customer;

    #[ApiProperty(openapiContext: ['description' => 'Null values when the cart has not been ordered yet.'])]
    public CartViewOrder $order;

    /**
     * @var CartViewProduct[]
     */
    public array $products = [];

    /**
     * @var CartViewCartRule[]
     */
    public array $cartRules = [];

    public CartViewSummary $summary;

    #[ApiProperty(openapiContext: ['type' => 'string', 'nullable' => true, 'description' => 'Null once the cart has been ordered.'])]
    public ?string $cartLink = null;

    #[ApiProperty(openapiContext: ['type' => 'string'])]
    public string $dateAdd = '';

    #[ApiProperty(openapiContext: ['type' => 'string'])]
    public string $dateUpd = '';

    public const QUERY_MAPPING = [
        '[cartCurrencyId]' => '[currencyId]',

        '[customerInformation][id]' => '[customer][customerId]',
        '[customerInformation][first_name]' => '[customer][firstName]',
        '[customerInformation][last_name]' => '[customer][lastName]',
        '[customerInformation][gender]' => '[customer][gender]',
        '[customerInformation][email]' => '[customer][email]',
        '[customerInformation][registration_date]' => '[customer][registrationDate]',
        '[customerInformation][valid_orders_count]' => '[customer][validOrdersCount]',
        '[customerInformation][total_spent_since_registration]' => '[customer][totalSpentSinceRegistration]',

        '[orderInformation][id]' => '[order][orderId]',
        '[orderInformation][placed_date]' => '[order][placedDate]',

        '[cartSummary][products][@productIndex][id]' => '[products][@productIndex][productId]',
        '[cartSummary][products][@productIndex][name]' => '[products][@productIndex][name]',
        '[cartSummary][products][@productIndex][attributes]' => '[products][@productIndex][attribute]',
        '[cartSummary][products][@productIndex][reference]' => '[products][@productIndex][reference]',
        '[cartSummary][products][@productIndex][supplier_reference]' => '[products][@productIndex][supplierReference]',
        '[cartSummary][products][@productIndex][stock_quantity]' => '[products][@productIndex][availableStock]',
        '[cartSummary][products][@productIndex][cart_quantity]' => '[products][@productIndex][quantity]',
        '[cartSummary][products][@productIndex][unit_price]' => '[products][@productIndex][unitPrice]',
        '[cartSummary][products][@productIndex][unit_price_formatted]' => '[products][@productIndex][unitPriceFormatted]',
        '[cartSummary][products][@productIndex][total_price]' => '[products][@productIndex][totalPrice]',
        '[cartSummary][products][@productIndex][total_price_formatted]' => '[products][@productIndex][totalPriceFormatted]',
        '[cartSummary][products][@productIndex][image]' => '[products][@productIndex][image]',
        // Mapped key by key so that a line without customization, an empty array in the query result, stays null.
        // The fields are copied as a whole: the mapper cannot expand a second "@index" placeholder nested inside a
        // first one, so they keep the format built by the core query handler.
        '[cartSummary][products][@productIndex][customization][quantity]' => '[products][@productIndex][customization][quantity]',
        '[cartSummary][products][@productIndex][customization][fields]' => '[products][@productIndex][customization][fields]',

        '[cartSummary][cart_rules][@cartRuleIndex][id]' => '[cartRules][@cartRuleIndex][cartRuleId]',
        '[cartSummary][cart_rules][@cartRuleIndex][name]' => '[cartRules][@cartRuleIndex][name]',
        '[cartSummary][cart_rules][@cartRuleIndex][is_free_shipping]' => '[cartRules][@cartRuleIndex][freeShipping]',
        '[cartSummary][cart_rules][@cartRuleIndex][formatted_value]' => '[cartRules][@cartRuleIndex][formattedValue]',

        '[cartSummary][total_products]' => '[summary][totalProducts]',
        '[cartSummary][total_products_formatted]' => '[summary][totalProductsFormatted]',
        '[cartSummary][total_discounts]' => '[summary][totalDiscounts]',
        '[cartSummary][total_discounts_formatted]' => '[summary][totalDiscountsFormatted]',
        '[cartSummary][total_wrapping]' => '[summary][totalWrapping]',
        '[cartSummary][total_wrapping_formatted]' => '[summary][totalWrappingFormatted]',
        '[cartSummary][total_shipping]' => '[summary][totalShipping]',
        '[cartSummary][total_shipping_formatted]' => '[summary][totalShippingFormatted]',
        '[cartSummary][total]' => '[summary][total]',
        '[cartSummary][total_formatted]' => '[summary][totalFormatted]',
        '[cartSummary][is_tax_included]' => '[summary][taxIncluded]',

        '[cartSummary][cart_link]' => '[cartLink]',
        '[cartSummary][date_add]' => '[dateAdd]',
        '[cartSummary][date_upd]' => '[dateUpd]',
    ];
}
