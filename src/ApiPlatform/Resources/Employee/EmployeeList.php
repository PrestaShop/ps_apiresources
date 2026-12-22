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

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\Employee;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use PrestaShop\PrestaShop\Core\Search\Filters\EmployeeFilters;
use PrestaShopBundle\ApiPlatform\Metadata\PaginatedList;

#[ApiResource(
    operations: [
        new PaginatedList(
            uriTemplate: '/employees',
            ApiResourceMapping: self::API_RESOURCE_MAPPING,
            gridDataFactory: 'prestashop.core.grid.data_provider.employee',
            filtersClass: EmployeeFilters::class,
            filtersMapping: [
                '[employeeId]' => '[id_employee]',
                '[firstName]' => '[firstname]',
                '[lastName]' => '[lastname]',
                '[profileId]' => '[profile]',
                // The grid filters and sorts on the active column
                '[enabled]' => '[active]',
                // Sort only, the grid does not filter on them
                '[profileName]' => '[profile_name]',
                '[lastConnectionDate]' => '[last_connection_date]',
            ],
            scopes: [
                'employee_read',
            ],
            openapi: new OpenApiOperation(
                summary: 'List the employees.',
                description: 'Lists the employees associated with the shops of the context. Filters: employeeId, '
                    . 'profileId and enabled (0 or 1) match exactly, firstName, lastName and email match partially; '
                    . 'any other filter is ignored. orderBy accepts every returned field, profileId sorts on the '
                    . 'profile name.',
            ),
        ),
    ],
    // lastConnectionDate is null until the employee signs in for the first time, and the key
    // would otherwise disappear from the row: the list keeps a stable shape instead.
    normalizationContext: ['skip_null_values' => false],
)]
class EmployeeList
{
    /**
     * The grid selects `e.*, pl.name as profile_name`, so the raw rows carry every employee
     * column — the password hash and the reset token included. Only the columns listed below
     * are declared, so only those are ever normalized out.
     */
    public const API_RESOURCE_MAPPING = [
        '[id_employee]' => '[employeeId]',
        '[firstname]' => '[firstName]',
        '[lastname]' => '[lastName]',
        '[id_profile]' => '[profileId]',
        '[profile_name]' => '[profileName]',
        '[active]' => '[enabled]',
        '[last_connection_date]' => '[lastConnectionDate]',
    ];

    #[ApiProperty(identifier: true)]
    public int $employeeId;

    public string $firstName;

    public string $lastName;

    public string $email;

    public int $profileId;

    public string $profileName;

    public bool $enabled;

    // Null as long as the employee has never signed in
    public ?string $lastConnectionDate = null;
}
