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
use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\DefaultLanguage;
use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\TypedRegex;
use PrestaShop\PrestaShop\Core\Domain\Profile\Command\AddProfileCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\Command\DeleteProfileCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\Command\EditProfileCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Profile\ProfileSettings;
use PrestaShop\PrestaShop\Core\Domain\Profile\Query\GetProfileForEditing;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSCreate;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSDelete;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGet;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSPartialUpdate;
use PrestaShopBundle\ApiPlatform\Metadata\LocalizedValue;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    operations: [
        new CQRSGet(
            uriTemplate: '/profiles/{profileId}',
            requirements: ['profileId' => '\d+'],
            CQRSQuery: GetProfileForEditing::class,
            scopes: ['profile_read'],
            CQRSQueryMapping: self::QUERY_MAPPING,
        ),
        new CQRSCreate(
            uriTemplate: '/profiles',
            validationContext: ['groups' => ['Default', 'Create']],
            CQRSCommand: AddProfileCommand::class,
            CQRSQuery: GetProfileForEditing::class,
            scopes: ['profile_write'],
            CQRSQueryMapping: self::QUERY_MAPPING,
            CQRSCommandMapping: self::COMMAND_MAPPING,
        ),
        new CQRSPartialUpdate(
            uriTemplate: '/profiles/{profileId}',
            requirements: ['profileId' => '\d+'],
            validationContext: ['groups' => ['Default', 'Update']],
            CQRSCommand: EditProfileCommand::class,
            CQRSQuery: GetProfileForEditing::class,
            scopes: ['profile_write'],
            CQRSQueryMapping: self::QUERY_MAPPING,
            CQRSCommandMapping: self::COMMAND_MAPPING,
            openapi: new OpenApiOperation(
                summary: 'Update a profile.',
                description: 'Updates the names of the profile, and returns it. names is required. From PrestaShop '
                    . '9.3.0 a language not sent is unchanged. Before, names must carry the default language, and a '
                    . 'language not sent takes the name sent for the default language.',
            ),
        ),
        new CQRSDelete(
            uriTemplate: '/profiles/{profileId}',
            requirements: ['profileId' => '\d+'],
            CQRSCommand: DeleteProfileCommand::class,
            scopes: ['profile_write'],
        ),
    ],
    exceptionToStatus: [
        ProfileNotFoundException::class => Response::HTTP_NOT_FOUND,
        // Also the SuperAdmin profile or a profile assigned to an employee on delete
        ProfileException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class Profile
{
    #[ApiProperty(identifier: true)]
    public int $profileId;

    /**
     * Before 9.3.0 EditProfileCommand requires the names (NotNull on Update, a 422 instead of the 400 of a missing
     * constructor argument) and EditProfileHandler replaces all of them: a language not sent takes the name of the
     * default language, and an update without the default language passes DefaultLanguage and is refused by the handler
     * (ProfileException, 422). From 9.3.0 a language not sent is unchanged.
     */
    #[LocalizedValue]
    #[DefaultLanguage(groups: ['Create'], fieldName: 'names')]
    #[DefaultLanguage(groups: ['Update'], fieldName: 'names', allowNull: true)]
    #[Assert\NotNull(groups: ['Update'])]
    #[Assert\All(constraints: [
        new TypedRegex([
            'type' => TypedRegex::TYPE_GENERIC_NAME,
        ]),
        new Assert\Length(max: ProfileSettings::NAME_MAX_LENGTH),
    ])]
    public array $names;

    protected const QUERY_MAPPING = [
        '[localizedNames]' => '[names]',
    ];

    protected const COMMAND_MAPPING = [
        '[names]' => '[localizedNames]',
    ];
}
