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
use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\DefaultLanguage;
use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\TypedRegex;
use PrestaShop\PrestaShop\Core\Domain\Product\Command\AddProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Command\DeleteProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Command\UpdateProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Exception\ProductConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Product\Exception\ProductNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Product\Pack\ValueObject\PackStockType;
use PrestaShop\PrestaShop\Core\Domain\Product\ProductSettings;
use PrestaShop\PrestaShop\Core\Domain\Product\Query\GetProductForEditing;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\Command\RemoveSpecificPricePriorityForProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\Command\SetSpecificPricePriorityForProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\ValueObject\PriorityList;
use PrestaShop\PrestaShop\Core\Domain\Product\Stock\ValueObject\OutOfStockType;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\DeliveryTimeNoteType;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\Gtin;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\Isbn;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductCondition;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductType;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductVisibility;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\RedirectType;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\Reference;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\Upc;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\ShopAssociationNotFound;
use PrestaShop\PrestaShop\Core\Util\DateTime\DateImmutable;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSCreate;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSDelete;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGet;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSPartialUpdate;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSUpdate;
use PrestaShopBundle\ApiPlatform\Metadata\LocalizedValue;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    operations: [
        new CQRSGet(
            uriTemplate: '/products/{productId}',
            CQRSQuery: GetProductForEditing::class,
            scopes: [
                'product_read',
            ],
            CQRSQueryMapping: Product::QUERY_MAPPING,
        ),
        new CQRSCreate(
            uriTemplate: '/products',
            CQRSCommand: AddProductCommand::class,
            CQRSQuery: GetProductForEditing::class,
            scopes: [
                'product_write',
            ],
            CQRSQueryMapping: Product::QUERY_MAPPING,
            CQRSCommandMapping: self::CREATE_MAPPING,
            validationContext: ['groups' => ['Default', 'Create']],
        ),
        new CQRSPartialUpdate(
            uriTemplate: '/products/{productId}',
            CQRSCommand: UpdateProductCommand::class,
            CQRSQuery: GetProductForEditing::class,
            scopes: [
                'product_write',
            ],
            CQRSQueryMapping: Product::QUERY_MAPPING,
            CQRSCommandMapping: Product::UPDATE_MAPPING,
            validationContext: ['groups' => ['Default', 'Update']],
        ),
        new CQRSDelete(
            uriTemplate: '/products/{productId}',
            CQRSCommand: DeleteProductCommand::class,
            scopes: [
                'product_write',
            ],
            CQRSCommandMapping: [
                '[_context][shopConstraint]' => '[shopConstraint]',
            ]
        ),
        new CQRSUpdate(
            uriTemplate: '/products/{productId}/specific-price-priorities',
            requirements: ['productId' => '\d+'],
            validationContext: ['groups' => ['Default', 'SpecificPricePriorities']],
            CQRSCommand: SetSpecificPricePriorityForProductCommand::class,
            CQRSQuery: GetProductForEditing::class,
            scopes: ['product_write'],
            CQRSQueryMapping: Product::QUERY_MAPPING,
            CQRSCommandMapping: [
                '[specificPricePriorities]' => '[priorities]',
            ],
            openapi: new OpenApiOperation(
                summary: 'Set the specific price priorities of a product.',
                description: 'Replaces the order in which the conditions of the specific prices of the product are '
                    . 'compared, instead of the priorities of the shop, and returns the updated product.',
                // The body generated from SetSpecificPricePriorityForProductCommand is empty: its accessor
                // (getPriorityList) is not named after its constructor parameter (priorities)
                requestBody: new RequestBody(
                    'The specific price priorities of the product, the first one compared first.',
                    new \ArrayObject([
                        'application/json' => [
                            'schema' => [
                                'type' => 'object',
                                'required' => ['specificPricePriorities'],
                                'properties' => [
                                    'specificPricePriorities' => [
                                        'type' => 'array',
                                        'items' => [
                                            'type' => 'string',
                                            'enum' => [
                                                PriorityList::PRIORITY_SHOP,
                                                PriorityList::PRIORITY_CURRENCY,
                                                PriorityList::PRIORITY_COUNTRY,
                                                PriorityList::PRIORITY_GROUP,
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                            'example' => [
                                'specificPricePriorities' => [
                                    PriorityList::PRIORITY_SHOP,
                                    PriorityList::PRIORITY_CURRENCY,
                                    PriorityList::PRIORITY_COUNTRY,
                                    PriorityList::PRIORITY_GROUP,
                                ],
                            ],
                        ],
                    ]),
                    true,
                ),
            ),
        ),
        new CQRSDelete(
            uriTemplate: '/products/{productId}/specific-price-priorities',
            requirements: ['productId' => '\d+'],
            CQRSCommand: RemoveSpecificPricePriorityForProductCommand::class,
            scopes: ['product_write'],
            extraProperties: [
                // A CQRSDelete reads the resource back from PrestaShop 9.2.2, older versions answer 204
                'CQRSQuery' => GetProductForEditing::class,
                'CQRSQueryMapping' => Product::QUERY_MAPPING,
            ],
            openapi: new OpenApiOperation(
                summary: 'Reset the specific price priorities of a product.',
                description: 'The product uses the specific price priorities of the shop again. Returns the updated '
                    . 'product from PrestaShop 9.2.2, no content before.',
            ),
        ),
    ],
    exceptionToStatus: [
        ProductNotFoundException::class => Response::HTTP_NOT_FOUND,
        ShopAssociationNotFound::class => Response::HTTP_NOT_FOUND,
        ProductConstraintException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class Product
{
    #[ApiProperty(identifier: true)]
    public int $productId;

    #[Assert\NotBlank(groups: ['Create'])]
    #[Assert\Choice(choices: ProductType::AVAILABLE_TYPES)]
    public string $type;

    public bool $enabled;

    #[LocalizedValue]
    // Only checked on creation: the partial update endpoint supports partial localized
    // values (the core merges them per language)
    #[DefaultLanguage(groups: ['Create'], fieldName: 'names')]
    #[Assert\All(constraints: [
        new TypedRegex([
            'type' => TypedRegex::TYPE_CATALOG_NAME,
        ]),
        new Assert\Length(max: ProductSettings::MAX_NAME_LENGTH),
    ])]
    public array $names;

    #[LocalizedValue]
    public array $descriptions;

    #[LocalizedValue]
    public array $shortDescriptions;

    #[LocalizedValue]
    #[Assert\All(constraints: [
        new TypedRegex([
            'type' => TypedRegex::TYPE_GENERIC_NAME,
        ]),
    ])]
    public array $tags;

    public DecimalNumber $priceTaxExcluded;

    public DecimalNumber $priceTaxIncluded;

    public DecimalNumber $ecotaxTaxExcluded;

    public DecimalNumber $ecotaxTaxIncluded;

    public int $taxRulesGroupId;

    public bool $onSale;

    public DecimalNumber $wholesalePrice;

    public DecimalNumber $unitPriceTaxExcluded;

    public DecimalNumber $unitPriceTaxIncluded;

    public string $unity;

    public DecimalNumber $unitPriceRatio;

    #[Assert\Choice(choices: ProductVisibility::AVAILABLE_VISIBILITY_VALUES)]
    public string $visibility;

    public bool $availableForOrder;

    public bool $onlineOnly;

    public bool $showPrice;

    #[Assert\Choice(choices: ProductCondition::AVAILABLE_CONDITIONS)]
    public string $condition;

    public bool $showCondition;

    public int $manufacturerId;

    #[TypedRegex(['type' => TypedRegex::TYPE_ISBN])]
    #[Assert\Length(max: Isbn::MAX_LENGTH)]
    public string $isbn;

    #[TypedRegex(['type' => TypedRegex::TYPE_UPC])]
    #[Assert\Length(max: Upc::MAX_LENGTH)]
    public string $upc;

    #[TypedRegex(['type' => TypedRegex::TYPE_GTIN])]
    #[Assert\Length(max: Gtin::MAX_LENGTH)]
    public string $gtin;

    #[Assert\Length(max: ProductSettings::MAX_MPN_LENGTH)]
    public string $mpn;

    #[TypedRegex(['type' => TypedRegex::TYPE_REFERENCE])]
    #[Assert\Length(max: Reference::MAX_LENGTH)]
    public string $reference;

    public DecimalNumber $width;

    public DecimalNumber $height;

    public DecimalNumber $depth;

    public DecimalNumber $weight;

    public DecimalNumber $additionalShippingCost;

    /**
     * @var int[]
     */
    #[ApiProperty(openapiContext: ['example' => [1, 3]])]
    public array $carrierReferenceIds;

    #[Assert\Choice(choices: DeliveryTimeNoteType::ALLOWED_TYPES)]
    public int $deliveryTimeNoteType;

    #[LocalizedValue]
    public array $deliveryTimeInStockNotes;

    #[LocalizedValue]
    public array $deliveryTimeOutOfStockNotes;

    #[LocalizedValue]
    #[Assert\All(constraints: [
        new Assert\Length(max: ProductSettings::MAX_META_TITLE_LENGTH),
    ])]
    public array $metaTitles;

    #[LocalizedValue]
    #[Assert\All(constraints: [
        new Assert\Length(max: ProductSettings::MAX_META_DESCRIPTION_LENGTH),
    ])]
    public array $metaDescriptions;

    #[LocalizedValue]
    #[Assert\All(constraints: [
        new TypedRegex([
            'type' => TypedRegex::TYPE_LINK_REWRITE,
        ]),
        new Assert\Length(max: ProductSettings::MAX_LINK_REWRITE_LENGTH),
    ])]
    public array $linkRewrites;

    #[Assert\Choice(choices: RedirectType::AVAILABLE_REDIRECT_TYPES)]
    public string $redirectType;

    public ?int $redirectTarget = null;

    #[Assert\Choice(choices: PackStockType::ALLOWED_PACK_STOCK_TYPES)]
    public int $packStockType;

    #[Assert\Choice(choices: OutOfStockType::ALLOWED_OUT_OF_STOCK_TYPES)]
    public int $outOfStockType;

    public int $quantity;

    #[Assert\Positive]
    public int $minimalQuantity;

    public int $lowStockThreshold;

    public bool $lowStockAlertEnabled;

    #[LocalizedValue]
    #[Assert\All(constraints: [
        new TypedRegex([
            'type' => TypedRegex::TYPE_GENERIC_NAME,
        ]),
        new Assert\Length(max: ProductSettings::MAX_AVAILABLE_NOW_LABEL_LENGTH),
    ])]
    public array $availableNowLabels;

    public string $location;

    #[LocalizedValue]
    #[Assert\All(constraints: [
        new TypedRegex([
            'type' => TypedRegex::TYPE_GENERIC_NAME,
        ]),
        new Assert\Length(max: ProductSettings::MAX_AVAILABLE_LATER_LABEL_LENGTH),
    ])]
    public array $availableLaterLabels;

    public ?DateImmutable $availableDate = null;

    /**
     * Virtual product file attached to the product (null for products without one).
     * Managed via /products/{productId}/virtual-files to add or update it, and
     * /products/virtual-files/{virtualProductFileId} to delete it.
     */
    #[ApiProperty(openapiContext: [
        'type' => 'object',
        'nullable' => true,
        'properties' => [
            'id' => ['type' => 'integer'],
            'fileName' => ['type' => 'string'],
            'displayName' => ['type' => 'string'],
            'accessDays' => ['type' => 'integer'],
            'downloadTimesLimit' => ['type' => 'integer'],
            'expirationDate' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
            'productId' => ['type' => 'integer'],
        ],
    ])]
    public ?array $virtualProductFile = null;

    public string $coverThumbnailUrl;

    /**
     * @var int[]
     */
    #[ApiProperty(openapiContext: ['example' => [1, 3]])]
    public array $shopIds;

    #[ApiProperty(openapiContext: [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'properties' => [
                'categoryId' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'displayName' => ['type' => 'string'],
            ],
        ],
        'example' => [
            [
                'categoryId' => 2,
                'name' => 'Home',
                'displayName' => 'Home',
            ],
        ]])
    ]
    public array $categories;

    public int $defaultCategoryId;

    /**
     * @var string[]|null
     */
    #[ApiProperty(openapiContext: [
        'description' => 'Order in which the conditions of the specific prices of the product are compared when '
            . 'several of them apply; omitted when the product uses the priorities of the shop. Set with '
            . 'PUT /products/{productId}/specific-price-priorities, reset to the shop priorities with DELETE.',
        'items' => [
            'type' => 'string',
            'enum' => [
                PriorityList::PRIORITY_SHOP,
                PriorityList::PRIORITY_CURRENCY,
                PriorityList::PRIORITY_COUNTRY,
                PriorityList::PRIORITY_GROUP,
            ],
        ],
        'example' => ['id_shop', 'id_currency', 'id_country', 'id_group'],
    ])]
    // Written by PUT /products/{productId}/specific-price-priorities only
    #[Assert\NotNull(groups: ['SpecificPricePriorities'])]
    #[Assert\Count(min: 1, groups: ['SpecificPricePriorities'])]
    #[Assert\All([
        new Assert\Choice(choices: [
            PriorityList::PRIORITY_SHOP,
            PriorityList::PRIORITY_CURRENCY,
            PriorityList::PRIORITY_COUNTRY,
            PriorityList::PRIORITY_GROUP,
        ]),
    ])]
    #[Assert\Unique]
    public ?array $specificPricePriorities = null;

    public const QUERY_MAPPING = [
        '[_context][shopConstraint]' => '[shopConstraint]',
        '[_context][langId]' => '[displayLanguageId]',
        '[active]' => '[enabled]',
        '[basicInformation][localizedNames]' => '[names]',
        '[basicInformation][localizedDescriptions]' => '[descriptions]',
        '[basicInformation][localizedShortDescriptions]' => '[shortDescriptions]',
        '[basicInformation][localizedTags]' => '[tags]',
        '[pricesInformation][price]' => '[priceTaxExcluded]',
        '[pricesInformation][priceTaxIncluded]' => '[priceTaxIncluded]',
        '[pricesInformation][ecotax]' => '[ecotaxTaxExcluded]',
        '[pricesInformation][ecotaxTaxIncluded]' => '[ecotaxTaxIncluded]',
        '[pricesInformation][taxRulesGroupId]' => '[taxRulesGroupId]',
        '[pricesInformation][onSale]' => '[onSale]',
        '[pricesInformation][wholesalePrice]' => '[wholesalePrice]',
        '[pricesInformation][unitPrice]' => '[unitPriceTaxExcluded]',
        '[pricesInformation][unitPriceTaxIncluded]' => '[unitPriceTaxIncluded]',
        '[pricesInformation][unity]' => '[unity]',
        '[pricesInformation][unitPriceRatio]' => '[unitPriceRatio]',
        '[options][visibility]' => '[visibility]',
        '[options][availableForOrder]' => '[availableForOrder]',
        '[options][onlineOnly]' => '[onlineOnly]',
        '[options][showPrice]' => '[showPrice]',
        '[options][condition]' => '[condition]',
        '[options][showCondition]' => '[showCondition]',
        '[options][manufacturerId]' => '[manufacturerId]',
        '[details][isbn]' => '[isbn]',
        '[details][upc]' => '[upc]',
        '[details][gtin]' => '[gtin]',
        '[details][mpn]' => '[mpn]',
        '[details][reference]' => '[reference]',
        '[shippingInformation][width]' => '[width]',
        '[shippingInformation][height]' => '[height]',
        '[shippingInformation][depth]' => '[depth]',
        '[shippingInformation][weight]' => '[weight]',
        '[shippingInformation][additionalShippingCost]' => '[additionalShippingCost]',
        '[shippingInformation][carrierReferences]' => '[carrierReferenceIds]',
        '[shippingInformation][deliveryTimeNoteType]' => '[deliveryTimeNoteType]',
        '[shippingInformation][localizedDeliveryTimeInStockNotes]' => '[deliveryTimeInStockNotes]',
        '[shippingInformation][localizedDeliveryTimeOutOfStockNotes]' => '[deliveryTimeOutOfStockNotes]',
        '[productSeoOptions][localizedMetaTitles]' => '[metaTitles]',
        '[productSeoOptions][localizedMetaDescriptions]' => '[metaDescriptions]',
        '[productSeoOptions][localizedLinkRewrites]' => '[linkRewrites]',
        '[productSeoOptions][redirectType]' => '[redirectType]',
        '[productSeoOptions][redirectTarget][id]' => '[redirectTarget]',
        '[stockInformation][packStockType]' => '[packStockType]',
        '[stockInformation][outOfStockType]' => '[outOfStockType]',
        '[stockInformation][quantity]' => '[quantity]',
        '[stockInformation][minimalQuantity]' => '[minimalQuantity]',
        '[stockInformation][lowStockThreshold]' => '[lowStockThreshold]',
        '[stockInformation][lowStockAlertEnabled]' => '[lowStockAlertEnabled]',
        '[stockInformation][localizedAvailableNowLabels]' => '[availableNowLabels]',
        '[stockInformation][localizedAvailableLaterLabels]' => '[availableLaterLabels]',
        '[stockInformation][location]' => '[location]',
        '[stockInformation][availableDate]' => '[availableDate]',
        // Transform each field one by one (instead of the whole array) to avoid having an extra id field in the target
        '[categoriesInformation][categoriesInformation][@index][id]' => '[categories][@index][categoryId]',
        '[categoriesInformation][categoriesInformation][@index][name]' => '[categories][@index][name]',
        '[categoriesInformation][categoriesInformation][@index][displayName]' => '[categories][@index][displayName]',
        '[categoriesInformation][defaultCategoryId]' => '[defaultCategoryId]',
        '[pricesInformation][specificPricePriorities][priorities]' => '[specificPricePriorities]',
        // The virtual file query result only holds its product id since PrestaShop 9.3, the mapping is
        // skipped when the product has no virtual file (a null target is not writable)
        '[productId]' => '[virtualProductFile][productId]',
    ];

    public const CREATE_MAPPING = [
        '[_context][shopId]' => '[shopId]',
        '[type]' => '[productType]',
        '[names]' => '[localizedNames]',
        '[enabled]' => '[active]',
    ];

    public const UPDATE_MAPPING = [
        '[_context][shopConstraint]' => '[shopConstraint]',
        '[type]' => '[productType]',
        '[enabled]' => '[active]',
        '[names]' => '[localizedNames]',
        '[descriptions]' => '[localizedDescriptions]',
        '[shortDescriptions]' => '[localizedShortDescriptions]',
        '[metaTitles]' => '[localizedMetaTitles]',
        '[metaDescriptions]' => '[localizedMetaDescriptions]',
        '[linkRewrites]' => '[localizedLinkRewrites]',
        '[deliveryTimeInStockNotes]' => '[localizedDeliveryTimeInStockNotes]',
        '[deliveryTimeOutOfStockNotes]' => '[localizedDeliveryTimeOutOfStockNotes]',
        '[availableNowLabels]' => '[localizedAvailableNowLabels]',
        '[availableLaterLabels]' => '[localizedAvailableLaterLabels]',
        '[priceTaxExcluded]' => '[price]',
        '[unitPriceTaxExcluded]' => '[unitPrice]',
        '[ecotaxTaxExcluded]' => '[ecotax]',
    ];
}
