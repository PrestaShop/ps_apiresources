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

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\ApiClient;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use PrestaShop\PrestaShop\Core\Domain\ApiClient\Command\ForceApiClientSecretCommand;
use PrestaShop\PrestaShop\Core\Domain\ApiClient\Command\GenerateApiClientSecretCommand;
use PrestaShop\PrestaShop\Core\Domain\ApiClient\Exception\ApiClientConstraintException;
use PrestaShop\PrestaShop\Core\Domain\ApiClient\Exception\ApiClientNotFoundException;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSCreate;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSPartialUpdate;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The secret of an API client, which both operations below share the URI of.
 *
 * The secret is stored hashed, so there is no read side: it can only ever be known at the
 * moment it is set. That is why the POST (which lets the core generate a random secret) is
 * the only operation returning content — it is the caller's single chance to read it. The
 * PATCH sets a secret the caller already knows, so it answers an empty 204.
 */
#[ApiResource(
    operations: [
        new CQRSCreate(
            uriTemplate: '/api-clients/{apiClientId}/secrets',
            requirements: ['apiClientId' => '\d+'],
            read: false,
            allowEmptyBody: true,
            CQRSCommand: GenerateApiClientSecretCommand::class,
            scopes: ['api_client_write'],
            ApiResourceMapping: self::RESOURCE_MAPPING,
            openapi: new OpenApiOperation(
                summary: 'Generate a new secret for an API client.',
                description: 'Generates a new random secret for the API client and returns it with a 201. The request body is '
                    . 'empty. The secret is stored hashed, so this response is the only time it can be read: store it right '
                    . 'away. The new secret replaces the previous one, which can no longer be used to request an access '
                    . 'token; access tokens already issued stay valid until they expire. Available from PrestaShop 9.2.2.',
            ),
            extraProperties: [
                // The generated secret is the scalar result of the command, returned by the core from PrestaShop
                // 9.2.2 (PrestaShop/PrestaShop#41964)
                'minVersion' => '9.2.2',
            ],
        ),
        new CQRSPartialUpdate(
            uriTemplate: '/api-clients/{apiClientId}/secrets',
            requirements: ['apiClientId' => '\d+'],
            validationContext: ['groups' => ['Default', 'Force']],
            read: false,
            output: false,
            CQRSCommand: ForceApiClientSecretCommand::class,
            scopes: ['api_client_write'],
            openapi: new OpenApiOperation(
                summary: 'Set the secret of an API client.',
                description: 'Sets the secret of the API client to the value sent, between 32 and 72 bytes, and answers an '
                    . 'empty 204. The secret is stored hashed and can never be read back. The new secret replaces the '
                    . 'previous one, which can no longer be used to request an access token; access tokens already issued '
                    . 'stay valid until they expire.',
            ),
        ),
    ],
    exceptionToStatus: [
        ApiClientNotFoundException::class => Response::HTTP_NOT_FOUND,
        ApiClientConstraintException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class ApiClientSecret
{
    #[ApiProperty(identifier: true)]
    public int $apiClientId;

    /**
     * Required by the PATCH, ignored by the POST which generates it. The length bounds are the
     * ones of the core value object (ApiClientSecret::MIN_SIZE / MAX_SIZE), checked here so that
     * the violation is reported on the field without echoing the secret sent. The core counts
     * bytes (strlen()), so does this constraint.
     */
    #[Assert\NotBlank(groups: ['Force'])]
    #[Assert\Length(min: 32, max: 72, countUnit: Assert\Length::COUNT_BYTES, groups: ['Force'])]
    public string $secret;

    public const RESOURCE_MAPPING = [
        // GenerateApiClientSecretCommand returns the generated secret as a scalar,
        // wrapped as _commandResult by the core.
        '[_commandResult]' => '[secret]',
    ];
}
