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

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\SearchIndexation;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use PrestaShop\PrestaShop\Core\Domain\Search\Command\SearchIndexationCommand;
use PrestaShop\PrestaShop\Core\Domain\Search\Exception\SearchIndexationException;
use PrestaShop\PrestaShop\Core\Domain\Search\Exception\SearchIndexationInvalidContextException;
use PrestaShop\PrestaShop\Core\Domain\Search\Exception\SearchIndexationProductNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Search\Exception\SearchIndexationShopGroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Search\Exception\SearchIndexationShopNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Search\Query\GetIndexedProductsCount;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSCreate;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGet;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    operations: [
        new CQRSGet(
            uriTemplate: '/search-indexation',
            // GetIndexedProductsCount only exists since PrestaShop 9.3.0
            extraProperties: [
                'minVersion' => '9.3.0',
            ],
            CQRSQuery: GetIndexedProductsCount::class,
            scopes: ['search_read'],
            experimentalOperation: true,
            CQRSQueryMapping: self::QUERY_MAPPING,
            exceptionToStatus: [
                SearchIndexationShopNotFoundException::class => Response::HTTP_NOT_FOUND,
                SearchIndexationShopGroupNotFoundException::class => Response::HTTP_NOT_FOUND,
                SearchIndexationInvalidContextException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
            ],
            openapi: new OpenApiOperation(
                summary: 'Get the status of the product search index.',
                description: 'Returns how many searchable products (enabled and visible in search) are indexed, out of how many. '
                    . 'With a single shop context the settings of that shop are used; with a shop group or all shops, '
                    . 'each product counts once with the settings of its default shop. A list of shops (shopIds) is '
                    . 'refused (422) and an unknown shop group answers 404; an unknown shopId currently fails in the shop '
                    . 'context of the Admin API before the count. '
                    . 'This is a singleton resource: it has no identifier. Available from PrestaShop 9.3.0.',
            ),
        ),
        new CQRSCreate(
            uriTemplate: '/search-indexation',
            status: Response::HTTP_OK,
            // The response is read back with GetIndexedProductsCount, which only exists since PrestaShop 9.3.0
            extraProperties: [
                'minVersion' => '9.3.0',
                'defaultValues' => self::INDEXATION_DEFAULT_VALUES,
            ],
            validationContext: ['groups' => ['Default', 'Create']],
            // Every field has a default: a POST without body indexes the products not indexed yet
            allowEmptyBody: true,
            CQRSCommand: SearchIndexationCommand::class,
            CQRSQuery: GetIndexedProductsCount::class,
            scopes: ['search_write'],
            experimentalOperation: true,
            CQRSCommandMapping: self::COMMAND_MAPPING,
            CQRSQueryMapping: self::QUERY_MAPPING,
            exceptionToStatus: [
                SearchIndexationProductNotFoundException::class => Response::HTTP_NOT_FOUND,
                SearchIndexationShopNotFoundException::class => Response::HTTP_NOT_FOUND,
                SearchIndexationShopGroupNotFoundException::class => Response::HTTP_NOT_FOUND,
                SearchIndexationException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
            ],
            openapi: new OpenApiOperation(
                summary: 'Index the products for the search.',
                description: 'Indexes the products of the shop context for the search, then returns the status of the index '
                    . '(200). With full set to true the whole index is rebuilt, otherwise only the products not indexed yet '
                    . 'are added (the default, also without body); productId restricts the indexation to one product. A list '
                    . 'of shops (shopIds) is refused (422) and an unknown shop group answers 404; an unknown shopId currently '
                    . 'fails in the shop context of the Admin API before the indexation. Replaces the cron link of the back '
                    . 'office. Available from PrestaShop 9.3.0.',
            ),
        ),
    ],
)]
class SearchIndexation
{
    #[ApiProperty(
        openapiContext: [
            'description' => 'Number of searchable products that are indexed. Read only.',
            'example' => 18,
        ],
    )]
    public int $indexed;

    #[ApiProperty(
        openapiContext: [
            'description' => 'Number of searchable products: enabled and visible in search. Read only.',
            'example' => 19,
        ],
    )]
    public int $total;

    // Written by POST /search-indexation only
    #[ApiProperty(
        readable: false,
        openapiContext: [
            'description' => 'True to rebuild the whole index, false to index only the products not indexed yet.',
            'example' => false,
        ],
    )]
    // Nullable so that an explicit null answers the 422 of NotNull, not a 400 of the serializer
    #[Assert\NotNull(groups: ['Create'])]
    public ?bool $full = null;

    // Written by POST /search-indexation only
    #[ApiProperty(
        readable: false,
        openapiContext: [
            'description' => 'Restricts the indexation to this product. Omitted or null: every product of the shop context.',
            'example' => 5,
        ],
    )]
    #[Assert\Positive]
    public ?int $productId = null;

    public const QUERY_MAPPING = [
        '[_context][shopConstraint]' => '[shopConstraint]',
    ];

    public const COMMAND_MAPPING = [
        '[_context][shopConstraint]' => '[shopConstraint]',
    ];

    public const INDEXATION_DEFAULT_VALUES = [
        'full' => false,
    ];
}
