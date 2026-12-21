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
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    operations: [
        new CQRSGet(
            uriTemplate: '/stubs/{stubId}',
            scopes: ['stub_read'],
        ),
        new CQRSDelete(
            uriTemplate: '/stubs/bulk-delete',
            scopes: ['stub_write'],
        ),
    ],
)]
class IntegerLists
{
    /**
     * @var int[]
     */
    #[Assert\NotBlank]
    #[Assert\All([new Assert\Sequentially([new Assert\Type('integer'), new Assert\Positive()])])]
    public array $validIds;

    /**
     * @var int[]|null
     */
    #[Assert\All([new Assert\Sequentially([new Assert\Type(['integer', 'digit']), new Assert\PositiveOrZero()], groups: ['Create'])])]
    public ?array $nullableIds;

    /**
     * @var int[]
     */
    #[Assert\NotBlank]
    public array $uncheckedIds;

    /**
     * @var int[]
     */
    #[Assert\All([new Assert\Type('integer'), new Assert\Positive()])]
    public array $plainAllIds;

    /**
     * @var int[]
     */
    #[Assert\All([new Assert\Sequentially([new Assert\Positive()])])]
    public array $untypedIds;

    /**
     * @var int[]
     */
    #[Assert\All([new Assert\Sequentially([new Assert\Type('integer'), new Assert\Positive()])], groups: ['Create'])]
    public array $groupedAllIds;

    /**
     * @var int[]
     */
    #[Assert\All([new Assert\Sequentially([new Assert\Type('string'), new Assert\Positive()])])]
    public array $stringTypedIds;

    /**
     * @var int[]
     */
    #[Assert\All([new Assert\Sequentially([new Assert\Type('integer')])])]
    public array $unsignedIds;

    /**
     * @var int[]
     */
    #[Assert\All([new Assert\Sequentially([new Assert\Positive(), new Assert\Type('integer')])])]
    public array $signBeforeTypeIds;

    /**
     * Not an id list: negative values are valid, the sign is not required
     *
     * @var int[]
     */
    #[Assert\All([new Assert\Sequentially([new Assert\Type('integer')])])]
    public array $deltas;

    /**
     * @var int[]
     */
    #[Assert\All([new Assert\Sequentially([new Assert\Type('integer'), new Assert\Range(min: -10, max: 10)])])]
    public array $offsets;

    /**
     * @var int[]
     */
    public array $uncheckedDeltas;

    /**
     * @var string[]
     */
    public array $names;
}

#[ApiResource(
    operations: [
        new CQRSGet(
            uriTemplate: '/read-only-stubs/{stubId}',
            scopes: ['stub_read'],
        ),
    ],
)]
class ReadOnlyIntegerLists
{
    /**
     * @var int[]
     */
    public array $shopIds;
}
