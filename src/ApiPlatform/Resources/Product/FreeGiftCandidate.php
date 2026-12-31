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

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\Product;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Parameters;
use ApiPlatform\Metadata\QueryParameter;
use PrestaShop\PrestaShop\Core\Domain\Product\Exception\ProductConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Product\Query\SearchProductsForFreeGift;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGetCollection;
use Symfony\Component\HttpFoundation\Response;

#[ApiResource(
    operations: [
        new CQRSGetCollection(
            uriTemplate: '/products/free-gift-candidates',
            extraProperties: [
                'minVersion' => '9.2.0',
            ],
            // The number of matches is capped by the limit parameter, so the page parameter ApiPlatform
            // documents by default on every collection operation would be misleading
            paginationEnabled: false,
            CQRSQuery: SearchProductsForFreeGift::class,
            scopes: ['product_read'],
            experimentalOperation: true,
            CQRSQueryMapping: [
                '[_context][langId]' => '[languageId]',
                '[_context][shopId]' => '[shopId]',
            ],
            parameters: new Parameters([
                new QueryParameter(
                    key: 'phrase',
                    required: true,
                    description: 'Search phrase (minimum 3 characters)'
                ),
                new QueryParameter(
                    key: 'limit',
                    required: false,
                    description: 'Optional maximum number of matches (positive integer)'
                ),
            ]),
            openapiContext: [
                'parameters' => [
                    ['name' => 'phrase', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'minLength' => 3]],
                    ['name' => 'limit', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'integer', 'minimum' => 1]],
                ],
            ],
        ),
    ],
    exceptionToStatus: [
        // Thrown for a too short search phrase or a non positive limit
        ProductConstraintException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class FreeGiftCandidate
{
    #[ApiProperty(identifier: true)]
    public int $productId;

    public string $name;

    public string $reference;

    public string $imageUrl;

    public string $productType;

    public bool $disabled;

    /**
     * Filled only when the product is disabled as a free gift candidate.
     */
    public ?string $disabledReason = null;
}
