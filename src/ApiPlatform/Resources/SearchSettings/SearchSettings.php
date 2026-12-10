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

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\SearchSettings;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\TypedRegex;
use PrestaShop\PrestaShop\Core\Domain\Search\Command\UpdateSearchSettingsCommand;
use PrestaShop\PrestaShop\Core\Domain\Search\Exception\SearchSettingsConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Search\Query\GetSearchSettings;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\ShopException;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\ShopGroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\ShopNotFoundException;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGet;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSPartialUpdate;
use PrestaShopBundle\ApiPlatform\Metadata\LocalizedValue;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    operations: [
        new CQRSGet(
            uriTemplate: '/search-settings',
            // GetSearchSettings only exists since PrestaShop 9.3.0
            extraProperties: [
                'minVersion' => '9.3.0',
            ],
            CQRSQuery: GetSearchSettings::class,
            scopes: ['search_read'],
            CQRSQueryMapping: self::QUERY_MAPPING,
            openapi: new OpenApiOperation(
                summary: 'Get the search settings.',
                description: 'Returns the settings of Shop Parameters > Search for the shop context: the automatic indexing, '
                    . 'the search options and the weight of each product field. A shop or a shop group gets its own value '
                    . 'for the settings it overrides, the value of its parent otherwise; a list of shops is refused (422). '
                    . 'This is a singleton resource: it has no identifier. Available from PrestaShop 9.3.0.',
            ),
        ),
        new CQRSPartialUpdate(
            uriTemplate: '/search-settings',
            // UpdateSearchSettingsCommand only exists since PrestaShop 9.3.0
            extraProperties: [
                'minVersion' => '9.3.0',
            ],
            CQRSCommand: UpdateSearchSettingsCommand::class,
            CQRSQuery: GetSearchSettings::class,
            scopes: ['search_write'],
            CQRSQueryMapping: self::QUERY_MAPPING,
            CQRSCommandMapping: self::COMMAND_MAPPING,
            exceptionToStatus: [
                SearchSettingsConstraintException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
                ShopNotFoundException::class => Response::HTTP_NOT_FOUND,
                ShopGroupNotFoundException::class => Response::HTTP_NOT_FOUND,
                ShopException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
            ],
            openapi: new OpenApiOperation(
                summary: 'Update the search settings.',
                description: 'Partial update for the shop context: only the settings sent change, and only the languages '
                    . 'sent of blacklistedWords. With a shop or a shop group context the settings sent are overridden '
                    . 'for it, the others keep following the value of its parent; a list of shops is refused (422). '
                    . 'The products are not reindexed: use POST /search-indexation. Available from PrestaShop 9.3.0.',
            ),
        ),
    ],
    exceptionToStatus: [
        ShopNotFoundException::class => Response::HTTP_NOT_FOUND,
        ShopGroupNotFoundException::class => Response::HTTP_NOT_FOUND,
        ShopException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class SearchSettings
{
    #[ApiProperty(openapiContext: [
        'description' => 'Indexes the products in the search automatically when they are saved. When disabled, the index is built with POST /search-indexation.',
        'example' => true,
    ])]
    public bool $automaticIndexing;

    #[ApiProperty(openapiContext: [
        'description' => 'Searches the term within the indexed words ("lous" finds "blouse"), not only from their beginning. This may be resource-consuming.',
        'example' => false,
    ])]
    public bool $searchWithinWord;

    #[ApiProperty(openapiContext: [
        'description' => 'The searched term must be the exact end of the indexed word: "book" finds "book", not "bookcase".',
        'example' => false,
    ])]
    public bool $searchExactEndMatch;

    #[ApiProperty(openapiContext: [
        'description' => 'Approximate string matching: spelling errors are allowed ("burd" finds "bird").',
        'example' => true,
    ])]
    public bool $fuzzySearch;

    #[ApiProperty(openapiContext: [
        'description' => 'Maximum number of approximate words the fuzzy search looks for. The more, the longer the search takes.',
        'example' => 4,
    ])]
    #[Assert\PositiveOrZero]
    public int $fuzzyMaxWords;

    #[ApiProperty(openapiContext: [
        'description' => 'Maximum number of characters an approximate word may differ by (different, missing or added).',
        'example' => 5,
    ])]
    #[Assert\PositiveOrZero]
    public int $fuzzyMaxDifference;

    #[ApiProperty(openapiContext: [
        'description' => 'Only the words of this length or shorter are searched with the fuzzy search: the lower, the more tolerant the search.',
        'example' => 15,
    ])]
    #[Assert\PositiveOrZero]
    public int $maxWordLength;

    #[ApiProperty(openapiContext: [
        'description' => 'Only the words of this length or longer are indexed.',
        'example' => 3,
    ])]
    #[Assert\PositiveOrZero]
    public int $minWordLength;

    /**
     * @var string[]
     */
    #[LocalizedValue]
    #[ApiProperty(openapiContext: [
        'description' => 'Words left out of the index, separated by "|", per language. Only the languages sent are updated.',
        'example' => ['en-US' => 'a|about|above|after|again', 'fr-FR' => 'a|au|aux|avec|ce'],
    ])]
    #[Assert\All(constraints: [
        new TypedRegex(['type' => TypedRegex::TYPE_GENERIC_NAME]),
    ])]
    public array $blacklistedWords;

    #[ApiProperty(openapiContext: [
        'description' => 'Weight of the product name in the relevance of the search results, 0 to ignore it.',
        'example' => 6,
    ])]
    #[Assert\PositiveOrZero]
    public int $productNameWeight;

    #[ApiProperty(openapiContext: [
        'description' => 'Weight of the reference in the relevance of the search results, 0 to ignore it.',
        'example' => 10,
    ])]
    #[Assert\PositiveOrZero]
    public int $referenceWeight;

    #[ApiProperty(openapiContext: [
        'description' => 'Weight of the short description in the relevance of the search results, 0 to ignore it.',
        'example' => 1,
    ])]
    #[Assert\PositiveOrZero]
    public int $shortDescriptionWeight;

    #[ApiProperty(openapiContext: [
        'description' => 'Weight of the description in the relevance of the search results, 0 to ignore it.',
        'example' => 1,
    ])]
    #[Assert\PositiveOrZero]
    public int $descriptionWeight;

    #[ApiProperty(openapiContext: [
        'description' => 'Weight of the category name in the relevance of the search results, 0 to ignore it.',
        'example' => 3,
    ])]
    #[Assert\PositiveOrZero]
    public int $categoryWeight;

    #[ApiProperty(openapiContext: [
        'description' => 'Weight of the brand name in the relevance of the search results, 0 to ignore it.',
        'example' => 3,
    ])]
    #[Assert\PositiveOrZero]
    public int $brandWeight;

    #[ApiProperty(openapiContext: [
        'description' => 'Weight of the tags in the relevance of the search results, 0 to ignore it.',
        'example' => 4,
    ])]
    #[Assert\PositiveOrZero]
    public int $tagsWeight;

    #[ApiProperty(openapiContext: [
        'description' => 'Weight of the attributes in the relevance of the search results, 0 to ignore it.',
        'example' => 2,
    ])]
    #[Assert\PositiveOrZero]
    public int $attributesWeight;

    #[ApiProperty(openapiContext: [
        'description' => 'Weight of the features in the relevance of the search results, 0 to ignore it.',
        'example' => 2,
    ])]
    #[Assert\PositiveOrZero]
    public int $featuresWeight;

    public const QUERY_MAPPING = [
        '[_context][shopConstraint]' => '[shopConstraint]',
    ];

    public const COMMAND_MAPPING = [
        '[_context][shopConstraint]' => '[shopConstraint]',
    ];
}
