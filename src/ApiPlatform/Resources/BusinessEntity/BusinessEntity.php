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
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Query\GetBusinessEntityForEditing;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGet;
use Symfony\Component\HttpFoundation\Response;

#[ApiResource(
    operations: [
        new CQRSGet(
            uriTemplate: '/business-entities/{businessEntityId}',
            requirements: ['businessEntityId' => '\d+'],
            CQRSQuery: GetBusinessEntityForEditing::class,
            scopes: ['business_entity_read'],
            experimentalOperation: true,
            extraProperties: ['minVersion' => '9.3.0'],
            openapi: new OpenApiOperation(
                summary: 'Get the editable fields of a business entity.',
                description: 'Available from PrestaShop 9.3. Returns 404 if the entity is outside the current shop context.',
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    exceptionToStatus: [
        BusinessEntityNotFoundException::class => Response::HTTP_NOT_FOUND,
        BusinessEntityConstraintException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
final class BusinessEntity
{
    #[ApiProperty(identifier: true)]
    public int $businessEntityId;

    public string $name;

    public ?string $legalName;

    public ?string $externalRef;

    public bool $deliveryAuthorized;

    #[ApiProperty(openapiContext: ['enum' => ['pending', 'active', 'inactive', 'rejected']])]
    public string $status;

    public int $customerGroupId;

    public int $shopId;
}
