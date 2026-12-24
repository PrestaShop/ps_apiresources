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

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\BusinessEntity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\BusinessEntityGridDataFactory;
use PrestaShop\PrestaShop\Core\Search\Filters\BusinessEntityFilters;
use PrestaShopBundle\ApiPlatform\Metadata\PaginatedList;

#[ApiResource(
    operations: [
        new PaginatedList(
            uriTemplate: '/business-entities',
            scopes: ['business_entity_read'],
            experimentalOperation: true,
            extraProperties: ['minVersion' => '9.3.0'],
            ApiResourceMapping: [
                '[id_business_entity]' => '[businessEntityId]',
                '[legal_name]' => '[legalName]',
                '[shop_name]' => '[shopName]',
                '[customers_count]' => '[linkedCustomersCount]',
            ],
            gridDataFactory: BusinessEntityGridDataFactory::class,
            filtersClass: BusinessEntityFilters::class,
            filtersMapping: [
                '[businessEntityId]' => '[id_business_entity]',
                '[legalName]' => '[legal_name]',
                '[shopName]' => '[shop_name]',
                '[linkedCustomersCount]' => '[customers_count]',
            ],
            openapi: new OpenApiOperation(
                summary: 'List business entities.',
                description: 'Available from PrestaShop 9.3. Lists business entities in the current shop context. '
                    . 'Filter by exact businessEntityId or status, or by part of name, legalName or shopName. '
                    . 'You can sort by linkedCustomersCount but cannot filter by it.',
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class BusinessEntityList
{
    #[ApiProperty(identifier: true)]
    public int $businessEntityId;

    public string $name;

    public ?string $legalName;

    #[ApiProperty(openapiContext: ['enum' => ['pending', 'active', 'inactive', 'rejected']])]
    public string $status;

    public ?string $shopName;

    public int $linkedCustomersCount;
}
