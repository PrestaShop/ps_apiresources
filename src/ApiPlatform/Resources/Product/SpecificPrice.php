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
use ApiPlatform\OpenApi\Model\RequestBody;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\Module\APIResources\ApiPlatform\Resources\Product\Dto\SpecificPriceCustomer;
use PrestaShop\Module\APIResources\ApiPlatform\Resources\Product\Dto\SpecificPriceReduction;
use PrestaShop\PrestaShop\Core\Domain\Country\Exception\CountryNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Currency\Exception\CurrencyNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Exception\DomainConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Product\Combination\Exception\CombinationNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Product\Exception\ProductNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\Command\AddSpecificPriceCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\Command\DeleteSpecificPriceCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\Command\EditSpecificPriceCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\Exception\SpecificPriceException;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\Exception\SpecificPriceNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\Query\GetSpecificPriceForEditing;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\ShopNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\ValueObject\Reduction;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSCreate;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSDelete;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGet;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSPartialUpdate;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    operations: [
        new CQRSCreate(
            uriTemplate: '/products/specific-prices',
            validationContext: ['groups' => ['Default', 'Create']],
            CQRSCommand: AddSpecificPriceCommand::class,
            CQRSQuery: GetSpecificPriceForEditing::class,
            scopes: ['product_write'],
            CQRSQueryMapping: self::QUERY_MAPPING,
            CQRSCommandMapping: self::CREATE_COMMAND_MAPPING,
            extraProperties: [
                // AddSpecificPriceCommand accepts the JSON numbers of reductionValue and fixedPrice (a DecimalNumber),
                // an open period and null conditions from PrestaShop 9.2.3 (PrestaShop/PrestaShop#43940, #43944)
                'minVersion' => '9.2.3',
                // The defaults of the back office form, applied before the validation
                'defaultValues' => self::CREATE_DEFAULT_VALUES,
            ],
            openapi: new OpenApiOperation(
                summary: 'Create a specific price of a product.',
                description: 'A specific price changes the price of a product, or of one of its combinations, '
                    . 'for the carts matching its conditions (shop, currency, country, customer group, customer, '
                    . 'minimum quantity, period). It sets a reduction, a fixed price, or both.',
                // The body generated from AddSpecificPriceCommand documents reduction with the shape of the Reduction
                // value object its getter returns ({type, value}), not the reduction the constructor receives
                requestBody: new RequestBody(
                    'The specific price to create.',
                    new \ArrayObject([
                        'application/json' => [
                            'schema' => self::CREATE_INPUT_SCHEMA,
                        ],
                    ]),
                    true,
                ),
            ),
        ),
        new CQRSGet(
            uriTemplate: '/products/specific-prices/{specificPriceId}',
            requirements: ['specificPriceId' => '\d+'],
            CQRSQuery: GetSpecificPriceForEditing::class,
            scopes: ['product_read'],
            CQRSQueryMapping: self::QUERY_MAPPING,
        ),
        new CQRSPartialUpdate(
            uriTemplate: '/products/specific-prices/{specificPriceId}',
            requirements: ['specificPriceId' => '\d+'],
            validationContext: ['groups' => ['Default', 'Update']],
            CQRSCommand: EditSpecificPriceCommand::class,
            CQRSQuery: GetSpecificPriceForEditing::class,
            scopes: ['product_write'],
            CQRSQueryMapping: self::QUERY_MAPPING,
            openapi: new OpenApiOperation(
                summary: 'Update a specific price.',
                description: 'Partial update: only the sent fields change. The product of a specific price '
                    . 'cannot be changed.',
            ),
        ),
        new CQRSDelete(
            uriTemplate: '/products/specific-prices/{specificPriceId}',
            requirements: ['specificPriceId' => '\d+'],
            CQRSCommand: DeleteSpecificPriceCommand::class,
            scopes: ['product_write'],
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    exceptionToStatus: [
        SpecificPriceNotFoundException::class => Response::HTTP_NOT_FOUND,
        // The handlers check that every entity the specific price refers to exists
        ProductNotFoundException::class => Response::HTTP_NOT_FOUND,
        CombinationNotFoundException::class => Response::HTTP_NOT_FOUND,
        ShopNotFoundException::class => Response::HTTP_NOT_FOUND,
        CurrencyNotFoundException::class => Response::HTTP_NOT_FOUND,
        CountryNotFoundException::class => Response::HTTP_NOT_FOUND,
        GroupNotFoundException::class => Response::HTTP_NOT_FOUND,
        CustomerNotFoundException::class => Response::HTTP_NOT_FOUND,
        // Inverted period, duplicate specific price, neither reduction nor fixed price, invalid fixed price
        SpecificPriceException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
        // Thrown by the Reduction value object: percentage above 100 or negative value
        DomainConstraintException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class SpecificPrice
{
    #[ApiProperty(identifier: true)]
    public int $specificPriceId;

    // Written by POST /products/specific-prices only, the product of a specific price cannot be changed
    #[Assert\NotNull(groups: ['Create'])]
    #[Assert\Positive]
    public int $productId;

    #[ApiProperty(openapiContext: [
        'description' => 'Reduction applied to the price, its two fields sent together. The value is an amount '
            . 'when the type is amount, a percentage from 0 to 100 when the type is percentage. A reduction of 0 '
            . 'with a fixed price of 0 is refused.',
        'example' => ['reductionType' => 'percentage', 'reductionValue' => 10.5],
    ])]
    #[Assert\NotNull(groups: ['Create'])]
    #[Assert\Valid]
    public ?SpecificPriceReduction $reduction;

    #[ApiProperty(openapiContext: [
        'description' => 'Whether a reduction of type amount includes the taxes. Defaults to true on creation.',
    ])]
    public bool $includesTax;

    #[ApiProperty(openapiContext: [
        'description' => 'Price of the product, taxes excluded, replacing its initial price; -1 keeps the '
            . 'initial price of the product. Defaults to -1 on creation.',
        'example' => -1,
    ])]
    public DecimalNumber $fixedPrice;

    #[ApiProperty(openapiContext: [
        'description' => 'Minimum quantity of the product in the cart for the specific price to apply. Defaults '
            . 'to 1 on creation.',
        'example' => 1,
    ])]
    #[Assert\Positive]
    public int $fromQuantity;

    // Null when the period has no start (0000-00-00 in the database): read as null from PrestaShop 9.2.0 whose date
    // normalizer handles it, written as null from PrestaShop 9.2.3 whose commands accept it (PrestaShop/PrestaShop#43944)
    #[ApiProperty(openapiContext: [
        'description' => 'Start of the period of the specific price; null when it has no start '
            . '(-0001-11-30 00:00:00 before PrestaShop 9.2.0). Null by default on creation; null on update from '
            . 'PrestaShop 9.2.3.',
        'example' => '2026-01-01 00:00:00',
    ])]
    public ?\DateTimeImmutable $dateTimeFrom = null;

    #[ApiProperty(openapiContext: [
        'description' => 'End of the period of the specific price, after its start; null when it has no end '
            . '(-0001-11-30 00:00:00 before PrestaShop 9.2.0). Null by default on creation; null on update from '
            . 'PrestaShop 9.2.3.',
        'example' => '2026-12-31 23:59:59',
    ])]
    public ?\DateTimeImmutable $dateTimeTo = null;

    #[ApiProperty(openapiContext: [
        'description' => 'Combination the specific price is restricted to: null when it applies to every '
            . 'combination of the product. On write, 0 or null (from PrestaShop 9.2.3) for every combination.',
    ])]
    #[Assert\PositiveOrZero]
    public ?int $combinationId;

    #[ApiProperty(openapiContext: [
        'description' => 'Shop the specific price is restricted to: null when it applies to every shop. On write, '
            . '0 or null (from PrestaShop 9.2.3) for every shop.',
    ])]
    #[Assert\PositiveOrZero]
    public ?int $shopId;

    #[ApiProperty(openapiContext: [
        'description' => 'Currency the specific price is restricted to: null when it applies to every currency. '
            . 'On write, 0 or null (from PrestaShop 9.2.3) for every currency.',
    ])]
    #[Assert\PositiveOrZero]
    public ?int $currencyId;

    #[ApiProperty(openapiContext: [
        'description' => 'Country the specific price is restricted to: null when it applies to every country. On '
            . 'write, 0 or null (from PrestaShop 9.2.3) for every country.',
    ])]
    #[Assert\PositiveOrZero]
    public ?int $countryId;

    #[ApiProperty(openapiContext: [
        'description' => 'Customer group the specific price is restricted to: null when it applies to every '
            . 'group. On write, 0 or null (from PrestaShop 9.2.3) for every group.',
    ])]
    #[Assert\PositiveOrZero]
    public ?int $groupId;

    #[ApiProperty(openapiContext: [
        'description' => 'Customer the specific price is restricted to: null when it applies to every customer. '
            . 'On write, 0 or null (from PrestaShop 9.2.3) for every customer.',
    ])]
    #[Assert\PositiveOrZero]
    // Read from the customer info of the query, absent when the specific price has no customer
    public ?int $customerId = null;

    // Read only: no command receives it, the customer is written with customerId
    #[ApiProperty(openapiContext: [
        'description' => 'Name and e-mail of the customer the specific price is restricted to, null when it '
            . 'applies to every customer. Read only: the customer is set with customerId.',
    ])]
    public ?SpecificPriceCustomer $customer = null;

    /**
     * The values the back office form applies to the untouched fields, copied from the command signature.
     */
    public const CREATE_DEFAULT_VALUES = [
        'includesTax' => true,
        'fixedPrice' => '-1',
        'fromQuantity' => 1,
        // No period
        'dateTimeFrom' => null,
        'dateTimeTo' => null,
    ];

    private const CONDITION_SCHEMA = ['type' => 'integer', 'nullable' => true, 'default' => 0];

    /**
     * The body of the creation, documented explicitly (see the requestBody of the CQRSCreate operation).
     */
    public const CREATE_INPUT_SCHEMA = [
        'type' => 'object',
        'required' => ['productId', 'reduction'],
        'properties' => [
            'productId' => ['type' => 'integer'],
            'reduction' => [
                'description' => 'Reduction applied to the price, its two fields sent together. The value is an '
                    . 'amount when the type is amount, a percentage from 0 to 100 when the type is percentage.',
                'type' => 'object',
                'required' => ['reductionType', 'reductionValue'],
                'properties' => [
                    'reductionType' => ['type' => 'string', 'enum' => [Reduction::TYPE_AMOUNT, Reduction::TYPE_PERCENTAGE]],
                    'reductionValue' => ['type' => 'number'],
                ],
                'example' => ['reductionType' => Reduction::TYPE_PERCENTAGE, 'reductionValue' => 10.5],
            ],
            'includesTax' => ['type' => 'boolean', 'default' => true],
            'fixedPrice' => [
                'description' => 'Price of the product, taxes excluded; -1 keeps its initial price.',
                'type' => 'number',
                'default' => -1,
            ],
            'fromQuantity' => ['type' => 'integer', 'default' => 1],
            'dateTimeFrom' => [
                'description' => 'Null for no start.',
                'type' => 'string',
                'format' => 'date-time',
                'nullable' => true,
                'default' => null,
                'example' => '2026-01-01 00:00:00',
            ],
            'dateTimeTo' => [
                'description' => 'Null for no end.',
                'type' => 'string',
                'format' => 'date-time',
                'nullable' => true,
                'default' => null,
                'example' => '2026-12-31 23:59:59',
            ],
            'combinationId' => self::CONDITION_SCHEMA + ['description' => '0 or null for every combination.'],
            'shopId' => self::CONDITION_SCHEMA + ['description' => '0 or null for every shop.'],
            'currencyId' => self::CONDITION_SCHEMA + ['description' => '0 or null for every currency.'],
            'countryId' => self::CONDITION_SCHEMA + ['description' => '0 or null for every country.'],
            'groupId' => self::CONDITION_SCHEMA + ['description' => '0 or null for every customer group.'],
            'customerId' => self::CONDITION_SCHEMA + ['description' => '0 or null for every customer.'],
        ],
    ];

    public const QUERY_MAPPING = [
        '[reductionType]' => '[reduction][reductionType]',
        '[reductionAmount]' => '[reduction][reductionValue]',
        '[fixedPrice][value]' => '[fixedPrice]',
        '[customerInfo][id]' => '[customerId]',
        '[customerInfo][firstname]' => '[customer][firstName]',
        '[customerInfo][lastname]' => '[customer][lastName]',
        '[customerInfo][email]' => '[customer][email]',
    ];

    public const CREATE_COMMAND_MAPPING = [
        '[reduction][reductionType]' => '[reductionType]',
        '[reduction][reductionValue]' => '[reductionValue]',
        '[includesTax]' => '[includeTax]',
    ];
}
