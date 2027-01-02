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
use PrestaShopBundle\ApiPlatform\Metadata\CQRSDelete;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGet;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSPartialUpdate;
use PrestaShopBundle\ApiPlatform\Metadata\PaginatedList;

#[ApiResource(
    operations: [
        new CQRSGet(
            uriTemplate: '/stubs/{stubId}',
            requirements: ['stubId' => '\d+'],
        ),
        new CQRSPartialUpdate(
            uriTemplate: '/stubs/{stubId}',
        ),
        new CQRSDelete(
            uriTemplate: '/stubs/{stubId}/parts/{partId}/{mode}',
            requirements: ['stubId' => '\d+', 'partId' => '\w+'],
        ),
        new PaginatedList(
            uriTemplate: '/stubs',
        ),
        new CQRSGet(
            uriTemplate: '/stubs/{stubId}/details',
            requirements: self::REQUIREMENTS,
        ),
    ],
)]
class IdRequirement
{
    public const REQUIREMENTS = ['stubId' => '\d+'];

    public int $stubId;
}

#[ApiResource(
    operations: [
        new CQRSGet(
            uriTemplate: '/others/{otherId}',
        ),
        new CQRSDelete(
            uriTemplate: '/others/{otherId}/links/{linkId}',
            requirements: ['linkId' => '\d+'],
        ),
    ],
    requirements: ['otherId' => '\d+'],
)]
class ResourceLevelIdRequirement
{
    public int $otherId;
}
