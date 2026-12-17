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

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\Order;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Exception\CarrierConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Order\Exception\OrderException;
use PrestaShop\PrestaShop\Core\Domain\Product\Combination\Exception\CombinationConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Product\Exception\ProductConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Shipment\Command\CreateShipment;
use PrestaShop\PrestaShop\Core\Domain\Shipment\Exception\ShipmentException;
use PrestaShop\PrestaShop\Core\Domain\Shipment\Exception\ShipmentNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Shipment\Query\GetShipmentForEditing;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSCreate;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGet;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    operations: [
        new CQRSCreate(
            uriTemplate: '/orders/{orderId}/shipments',
            requirements: ['orderId' => '\d+'],
            validationContext: ['groups' => ['Default', 'Create']],
            CQRSCommand: CreateShipment::class,
            CQRSQuery: GetShipmentForEditing::class,
            scopes: ['shipment_write'],
            CQRSQueryMapping: self::QUERY_MAPPING,
        ),
        new CQRSGet(
            uriTemplate: '/orders/{orderId}/shipments/{shipmentId}',
            requirements: ['orderId' => '\d+', 'shipmentId' => '\d+'],
            CQRSQuery: GetShipmentForEditing::class,
            scopes: ['shipment_read'],
            CQRSQueryMapping: self::QUERY_MAPPING,
        ),
    ],
    exceptionToStatus: [
        ShipmentNotFoundException::class => Response::HTTP_NOT_FOUND,
        OrderException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
        CarrierConstraintException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
        ProductConstraintException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
        CombinationConstraintException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
        ShipmentException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class Shipment
{
    #[ApiProperty(identifier: true)]
    public int $orderId;

    // Not an identifier: the POST URI has no shipmentId, API Platform would answer 404 on it
    public int $shipmentId;

    #[Assert\NotNull(groups: ['Create'])]
    public int $carrierId;

    /**
     * The first product of the shipment, only read by the POST.
     */
    #[ApiProperty(readable: false)]
    #[Assert\NotNull(groups: ['Create'])]
    public ?int $productId = null;

    /**
     * The quantity of the first product, only read by the POST.
     */
    #[ApiProperty(readable: false)]
    #[Assert\NotNull(groups: ['Create'])]
    #[Assert\Positive]
    public ?int $quantity = null;

    /**
     * The combination of the first product, only read by the POST.
     */
    #[ApiProperty(readable: false)]
    public ?int $combinationId = null;

    public string $trackingNumber;

    #[ApiProperty(openapiContext: [
        'type' => 'object',
        'additionalProperties' => ['type' => 'integer'],
        'description' => 'Map of productId to quantity for the products currently assigned to this shipment.',
    ])]
    public array $selectedProducts = [];

    public const QUERY_MAPPING = [
        '[productsIds]' => '[selectedProducts]',
    ];
}
