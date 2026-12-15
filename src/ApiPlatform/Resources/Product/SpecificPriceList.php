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

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\Product;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\Module\APIResources\ApiPlatform\Resources\Product\Dto\SpecificPriceReduction;
use PrestaShop\PrestaShop\Core\Domain\Product\Exception\ProductConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\Query\GetSpecificPriceList;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSPaginate;
use Symfony\Component\HttpFoundation\Response;

#[ApiResource(
    operations: [
        new CQRSPaginate(
            uriTemplate: '/products/{productId}/specific-prices',
            requirements: ['productId' => '\d+'],
            CQRSQuery: GetSpecificPriceList::class,
            scopes: ['product_read'],
            CQRSQueryMapping: [
                '[_context][langId]' => '[languageId]',
            ],
            ApiResourceMapping: [
                '[reductionType]' => '[reduction][reductionType]',
                '[reductionValue]' => '[reduction][reductionValue]',
                '[fixedPrice][value]' => '[fixedPrice]',
                '[currencyISOCode]' => '[currencyIsoCode]',
            ],
            itemsField: 'specificPrices',
            countField: 'totalSpecificPricesCount',
            openapi: new OpenApiOperation(
                summary: 'List the specific prices of a product.',
                description: 'The specific prices are sorted by id, the names of their conditions are in the language '
                    . 'of the context. Supports limit, offset and the shopIds filter (the specific prices restricted '
                    . 'to these shops, 0 for the ones of every shop); orderBy, sortOrder and the other filters are '
                    . 'ignored. An unknown product answers an empty list.',
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    exceptionToStatus: [
        // The product id of the URI is refused by its value object
        ProductConstraintException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class SpecificPriceList
{
    public int $productId;

    public int $specificPriceId;

    public SpecificPriceReduction $reduction;

    public bool $includesTax;

    #[ApiProperty(openapiContext: [
        'description' => 'Price of the product, taxes excluded, replacing its initial price; -1 keeps the '
            . 'initial price of the product.',
    ])]
    public DecimalNumber $fixedPrice;

    public int $fromQuantity;

    #[ApiProperty(openapiContext: [
        'description' => 'Start of the period of the specific price; null when it has no start '
            . '(-0001-11-30 00:00:00 before PrestaShop 9.2.0).',
    ])]
    public ?\DateTimeImmutable $dateTimeFrom = null;

    #[ApiProperty(openapiContext: [
        'description' => 'End of the period of the specific price; null when it has no end '
            . '(-0001-11-30 00:00:00 before PrestaShop 9.2.0).',
    ])]
    public ?\DateTimeImmutable $dateTimeTo = null;

    #[ApiProperty(openapiContext: [
        'description' => 'Name of the combination the specific price is restricted to, null for every combination.',
    ])]
    public ?string $combinationName = null;

    #[ApiProperty(openapiContext: [
        'description' => 'Name of the shop the specific price is restricted to, null for every shop.',
    ])]
    public ?string $shopName = null;

    #[ApiProperty(openapiContext: [
        'description' => 'Name of the currency the specific price is restricted to, null for every currency.',
    ])]
    public ?string $currencyName = null;

    #[ApiProperty(openapiContext: [
        'description' => 'ISO code of the currency the specific price is restricted to, null for every currency.',
    ])]
    public ?string $currencyIsoCode = null;

    #[ApiProperty(openapiContext: [
        'description' => 'Name of the country the specific price is restricted to, null for every country.',
    ])]
    public ?string $countryName = null;

    #[ApiProperty(openapiContext: [
        'description' => 'Name of the customer group the specific price is restricted to, null for every group.',
    ])]
    public ?string $groupName = null;

    #[ApiProperty(openapiContext: [
        'description' => 'Name of the customer the specific price is restricted to, null for every customer.',
    ])]
    public ?string $customerName = null;
}
