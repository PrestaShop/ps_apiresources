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
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use PrestaShop\Module\APIResources\ApiPlatform\Metadata\CQRSCreateCollection;
use PrestaShop\PrestaShop\Core\Domain\Order\Exception\OrderDetailNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Order\Exception\OrderException;
use PrestaShop\PrestaShop\Core\Domain\Product\Combination\Exception\CombinationConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Product\Exception\ProductConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Shipment\Command\AddProductToShipment;
use PrestaShop\PrestaShop\Core\Domain\Shipment\Exception\ShipmentException;
use PrestaShop\PrestaShop\Core\Domain\Shipment\Exception\ShipmentNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Shipment\Query\GetShipmentProducts;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGetCollection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    operations: [
        new CQRSGetCollection(
            uriTemplate: '/orders/{orderId}/shipments/{shipmentId}/products',
            requirements: ['orderId' => '\d+', 'shipmentId' => '\d+'],
            openapi: new OpenApiOperation(
                summary: 'List the products of a shipment.',
                description: 'Each item is an order line of the shipment with the quantity it ships. The product name is '
                    . 'in the language of the context. The list is empty for an unknown shipment.',
            ),
            CQRSQuery: GetShipmentProducts::class,
            scopes: ['shipment_read'],
        ),
        new CQRSCreateCollection(
            uriTemplate: '/orders/{orderId}/shipments/{shipmentId}/products',
            requirements: ['orderId' => '\d+', 'shipmentId' => '\d+'],
            openapi: new OpenApiOperation(
                summary: 'Add a product of the order to a shipment.',
                description: 'Requires PrestaShop 9.2.2. Adds the order line of the product (and of its combination '
                    . 'when combinationId is sent) to the shipment, then answers the products of the shipment, like the GET.',
            ),
            validationContext: ['groups' => ['Default', 'Create']],
            CQRSCommand: AddProductToShipment::class,
            CQRSQuery: GetShipmentProducts::class,
            scopes: ['shipment_write'],
            extraProperties: [
                'minVersion' => '9.2.2',
            ],
        ),
    ],
    exceptionToStatus: [
        ShipmentNotFoundException::class => Response::HTTP_NOT_FOUND,
        OrderDetailNotFoundException::class => Response::HTTP_NOT_FOUND,
        OrderException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
        ProductConstraintException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
        CombinationConstraintException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
        ShipmentException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class ShipmentProductList
{
    #[ApiProperty(identifier: true)]
    public int $orderId;

    #[ApiProperty(identifier: true)]
    public int $shipmentId;

    public int $orderDetailId;

    public int $quantity;

    public string $productName;

    public string $productReference;

    public string $productImagePath;

    /**
     * The product to add, only read by the POST.
     */
    #[ApiProperty(readable: false)]
    #[Assert\NotNull(groups: ['Create'])]
    public ?int $productId = null;

    /**
     * The combination of the product to add, only read by the POST.
     */
    #[ApiProperty(readable: false)]
    public ?int $combinationId = null;
}
