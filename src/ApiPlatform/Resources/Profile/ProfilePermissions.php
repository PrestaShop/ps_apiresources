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

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\Profile;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Query\GetPermissionsForConfiguration;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGet;
use Symfony\Component\HttpFoundation\Response;

/**
 * The permission configuration of the back office, as seen by a profile.
 *
 * GetPermissionsForConfiguration returns the permissions of every profile; the profile of the
 * URI is the one the configuration is computed for (hasEmployeeEditPermission), the profile of
 * the employee looking at it.
 *
 * Experimental: the payload is the data of the back office permissions page as the core
 * returns it (legacy column names, "0" / "1" flags, maps keyed by profile, tab and module).
 * Mapping cannot rebuild two nested maps (one index level), so the API format waits for a
 * core read model; until then the operation is not part of the stable contract.
 */
#[ApiResource(
    operations: [
        new CQRSGet(
            uriTemplate: '/profiles/{profileId}/permissions',
            requirements: ['profileId' => '\d+'],
            // The payload is the raw back office data until the core has a read model for it
            experimentalOperation: true,
            CQRSQuery: GetPermissionsForConfiguration::class,
            CQRSQueryMapping: self::QUERY_MAPPING,
            scopes: ['profile_read'],
            openapi: new OpenApiOperation(
                summary: 'Get the permission configuration of the back office.',
                description: 'Experimental: the payload is the data of the back office permissions page as the core '
                    . 'returns it, and will change once the core has a read model for it. Returns the page and module '
                    . 'permissions of every profile (profilePermissionsForTabs and profilePermissionsForModules, maps '
                    . 'keyed by profile id, then by tab id or module name, with the legacy columns and "0" / "1" flags), '
                    . 'with the catalogues of profiles (id, name, is_administrator), pages (tabs, keyed by tab id) and '
                    . 'permissions. profileId is the profile of the employee looking at '
                    . 'the configuration: hasEmployeeEditPermission tells whether that profile may edit the '
                    . 'permissions. The core does not check that the profile exists: an unknown profileId answers 200 with '
                    . 'the same configuration and hasEmployeeEditPermission false. Before PrestaShop 9.2.2 (PrestaShop/PrestaShop#43298), this endpoint answers 500 '
                    . 'to an API client, since the core asks the back office voters about a logged-in employee. '
                    . 'bulkConfiguration is always empty until the core exposes it (PrestaShop/PrestaShop#42048).',
            ),
        ),
    ],
    exceptionToStatus: [
        // profileId 0
        ProfileConstraintException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class ProfilePermissions
{
    // ConfigurablePermissions exposes hasEmployeeEditPermission(), which the serializer
    // normalizes to "employeeEditPermission" — without this the property is never populated
    // and the field silently disappears from the response.
    public const QUERY_MAPPING = [
        // The profile of the URI is the employeeProfileId of the query, and of its result
        '[profileId]' => '[employeeProfileId]',
        '[employeeProfileId]' => '[profileId]',
        '[employeeEditPermission]' => '[hasEmployeeEditPermission]',
    ];

    #[ApiProperty(identifier: true)]
    public int $profileId;

    public bool $hasEmployeeEditPermission;

    /** Map { profileId: { tabId: {view, add, edit, delete}[] } } */
    #[ApiProperty(openapiContext: ['type' => 'object'])]
    public array $profilePermissionsForTabs;

    /** Map { profileId: { MODULE_NAME: {id_module, view, configure, uninstall...} } }, keyed by the upper case technical name */
    #[ApiProperty(openapiContext: ['type' => 'object'])]
    public array $profilePermissionsForModules;

    /**
     * Map { profileId: { view, add, edit, delete, all } }.
     *
     * Requires PrestaShop/PrestaShop#42048: ConfigurablePermissions only exposes the per
     * profile isBulkXConfigurationEnabled() accessors on the current cores, so the raw map is
     * unreachable and this stays an empty array until that core PR is merged.
     */
    #[ApiProperty(openapiContext: ['type' => ['object', 'array']])]
    public array $bulkConfiguration = [];

    /** List of { id, name, is_administrator } */
    #[ApiProperty(openapiContext: ['type' => 'array', 'items' => ['type' => 'object']])]
    public array $profiles;

    /** Map { tabId: { id_tab, id_parent, class_name, name, children... } } */
    #[ApiProperty(openapiContext: ['type' => 'object'])]
    public array $tabs;

    /**
     * @var string[]
     */
    public array $permissions;
}
