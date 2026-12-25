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
use PrestaShop\Module\APIResources\ApiPlatform\Resources\Profile\Dto\ProfileModulePermission;
use PrestaShop\Module\APIResources\ApiPlatform\Resources\Profile\Dto\ProfileTabPermission;
use PrestaShop\PrestaShop\Core\Domain\Module\Exception\ModuleNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Command\UpdateProfilePermissionsCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Query\GetProfilePermissions;
use PrestaShop\PrestaShop\Core\Domain\Tab\Exception\TabNotFoundException;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGet;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSPartialUpdate;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Experimental: the back office page based on these CQRS classes is behind the beta feature flag "permission".
 */
#[ApiResource(
    operations: [
        new CQRSGet(
            uriTemplate: '/profiles/{profileId}/permissions',
            requirements: ['profileId' => '\d+'],
            openapi: new OpenApiOperation(
                summary: 'Get the permissions of a profile.',
                description: 'Requires PrestaShop 9.3.0. Returns the permissions of the profile on every configurable '
                    . 'back office page (tabPermissions) and on every module (modulePermissions). The SuperAdmin profile '
                    . '(superAdmin true) always has all of them.',
            ),
            // The body errors of the PATCH do not apply
            exceptionToStatus: [
                ProfileNotFoundException::class => Response::HTTP_NOT_FOUND,
                ProfileException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
            ],
            CQRSQuery: GetProfilePermissions::class,
            scopes: ['profile_permission_read'],
            experimentalOperation: true,
            extraProperties: [
                'minVersion' => '9.3.0',
            ],
        ),
        new CQRSPartialUpdate(
            uriTemplate: '/profiles/{profileId}/permissions',
            requirements: ['profileId' => '\d+'],
            openapi: new OpenApiOperation(
                summary: 'Update the permissions of a profile.',
                description: 'Requires PrestaShop 9.3.0. Updates the listed pages and modules, all or none of them, and '
                    . 'returns all the permissions of the profile. tabPermissions is a list of {tabId, create, read, '
                    . 'update, delete} objects, modulePermissions a list of {moduleId, read, update, delete} objects '
                    . '(update configures the module, delete uninstalls it). An item replaces all the permissions of its page or module, so all its booleans are required. A page '
                    . 'or a module left out is unchanged. An unknown profile, page or module answers 404; an incomplete or '
                    . 'duplicated item and the SuperAdmin profile answer 422. A page is allowed independently from its '
                    . 'parent, but the back office menu does not show it when the parent has no read permission.',
            ),
            CQRSCommand: UpdateProfilePermissionsCommand::class,
            CQRSQuery: GetProfilePermissions::class,
            scopes: ['profile_permission_write'],
            experimentalOperation: true,
            extraProperties: [
                'minVersion' => '9.3.0',
            ],
        ),
    ],
    exceptionToStatus: [
        ProfileNotFoundException::class => Response::HTTP_NOT_FOUND,
        TabNotFoundException::class => Response::HTTP_NOT_FOUND,
        ModuleNotFoundException::class => Response::HTTP_NOT_FOUND,
        // Invalid items and SuperAdmin profile
        ProfileException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class ProfilePermissions
{
    #[ApiProperty(identifier: true)]
    public int $profileId;

    public bool $superAdmin;

    /**
     * @var ProfileTabPermission[]
     */
    #[Assert\Valid]
    public array $tabPermissions;

    /**
     * @var ProfileModulePermission[]
     */
    #[Assert\Valid]
    public array $modulePermissions;
}
