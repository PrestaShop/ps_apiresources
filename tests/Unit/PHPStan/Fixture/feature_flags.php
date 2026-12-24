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

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\Stub;

use ApiPlatform\Metadata\ApiResource;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Query\GetAvailableCarriers;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Query\GetCarrierForEditing;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Query\GetCarriersForProduct;
use PrestaShop\PrestaShop\Core\Domain\Country\Command\DeleteCountryCommand;
use PrestaShop\PrestaShop\Core\Domain\Country\Query\GetCountryForEditing;
use PrestaShop\PrestaShop\Core\Domain\Discount\Command\DeleteDiscountCommand;
use PrestaShop\PrestaShop\Core\Domain\Discount\Query\GetDiscountForEditing;
use PrestaShop\PrestaShop\Core\Domain\Zone\Query\GetZoneForEditing;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSDelete;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGet;
use PrestaShopBundle\ApiPlatform\Metadata\PaginatedList;

#[ApiResource(
    operations: [
        new CQRSGet(
            uriTemplate: '/zones/{zoneId}',
            CQRSQuery: GetZoneForEditing::class,
        ),
        new CQRSGet(
            uriTemplate: '/discounts/{discountId}',
            CQRSQuery: GetDiscountForEditing::class,
            experimentalOperation: true,
        ),
        new CQRSDelete(
            uriTemplate: '/discounts/{discountId}',
            CQRSCommand: DeleteDiscountCommand::class,
        ),
        new PaginatedList(
            uriTemplate: '/discounts',
            gridDataFactory: 'prestashop.core.grid.data.factory.discount',
            experimentalOperation: false,
        ),
        new CQRSGet(
            uriTemplate: '/countries/{countryId}',
            CQRSQuery: GetCountryForEditing::class,
            extraProperties: ['minVersion' => '9.2.2'],
        ),
        new CQRSDelete(
            uriTemplate: '/countries/{countryId}',
            CQRSCommand: DeleteCountryCommand::class,
            CQRSQuery: GetCountryForEditing::class,
        ),
        new PaginatedList(
            uriTemplate: '/countries',
            gridDataFactory: 'prestashop.core.grid.data.factory.country',
        ),
        new CQRSGet(
            uriTemplate: '/carriers/available',
            CQRSQuery: GetAvailableCarriers::class,
            minVersion: '9.2.0',
        ),
        new CQRSGet(
            uriTemplate: '/products/{productId}/carriers',
            CQRSQuery: GetCarriersForProduct::class,
        ),
        new CQRSGet(
            uriTemplate: '/carriers/{carrierId}',
            CQRSQuery: GetCarrierForEditing::class,
        ),
    ],
)]
class FeatureFlagStub
{
    public int $stubId;
}
