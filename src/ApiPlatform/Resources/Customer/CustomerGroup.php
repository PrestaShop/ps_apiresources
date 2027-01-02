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

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\Customer;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\AddCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\DeleteCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\EditCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotDeleteGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Query\GetCustomerGroupForEditing;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\ShopException;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\ShopNotFoundException;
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
            uriTemplate: '/customers/groups/{customerGroupId}',
            requirements: ['customerGroupId' => '\d+'],
            // The customer group endpoints rely on the customer group CQRS classes of PrestaShop 9.3.0
            extraProperties: [
                'minVersion' => '9.3.0',
            ],
            CQRSQuery: GetCustomerGroupForEditing::class,
            scopes: [
                'customer_group_read',
            ],
            CQRSQueryMapping: self::QUERY_MAPPING,
        ),
        new CQRSCreate(
            uriTemplate: '/customers/groups',
            CQRSCommand: AddCustomerGroupCommand::class,
            CQRSQuery: GetCustomerGroupForEditing::class,
            scopes: [
                'customer_group_write',
            ],
            CQRSQueryMapping: self::QUERY_MAPPING,
            CQRSCommandMapping: [
                '[groupId]' => '[customerGroupId]',
                '[names]' => '[localizedNames]',
            ],
            // The customer group endpoints rely on the customer group CQRS classes of PrestaShop 9.3.0
            extraProperties: [
                'minVersion' => '9.3.0',
                // The shops of the context are used only when the payload has no shopIds
                'defaultValues' => ['shopIds' => '[_context][shopIds]'],
            ],
            validationContext: ['groups' => ['Default', 'Create']],
        ),
        new CQRSPartialUpdate(
            uriTemplate: '/customers/groups/{customerGroupId}',
            requirements: ['customerGroupId' => '\d+'],
            // The customer group endpoints rely on the customer group CQRS classes of PrestaShop 9.3.0
            extraProperties: [
                'minVersion' => '9.3.0',
            ],
            read: false,
            CQRSCommand: EditCustomerGroupCommand::class,
            CQRSQuery: GetCustomerGroupForEditing::class,
            scopes: [
                'customer_group_write',
            ],
            CQRSQueryMapping: self::QUERY_MAPPING,
            CQRSCommandMapping: [
                '[names]' => '[localizedNames]',
            ],
            validationContext: ['groups' => ['Default', 'Update']],
        ),
        new CQRSDelete(
            uriTemplate: '/customers/groups/{customerGroupId}',
            requirements: ['customerGroupId' => '\d+'],
            // The customer group endpoints rely on the customer group CQRS classes of PrestaShop 9.3.0
            extraProperties: [
                'minVersion' => '9.3.0',
            ],
            CQRSCommand: DeleteCustomerGroupCommand::class,
            scopes: [
                'customer_group_write',
            ],
            // Here, we use query mapping to adapt URI parameters to the expected constructor parameter name
            CQRSCommandMapping: [
                '[customerGroupId]' => '[groupId]',
            ],
        ),
    ],
    exceptionToStatus: [
        GroupConstraintException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
        GroupNotFoundException::class => Response::HTTP_NOT_FOUND,
        // A group used as the visitors, guests or customers default group of a shop cannot be deleted
        CannotDeleteGroupException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
        // The first matching class wins: ShopNotFoundException extends ShopException (invalid shop id)
        ShopNotFoundException::class => Response::HTTP_NOT_FOUND,
        ShopException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class CustomerGroup
{
    #[ApiProperty(identifier: true)]
    public int $customerGroupId;

    #[LocalizedValue]
    public array $names;

    public DecimalNumber $reductionPercent;

    #[Assert\NotNull(groups: ['Create'])]
    public bool $displayPriceTaxExcluded;

    #[Assert\NotNull(groups: ['Create'])]
    public bool $showPrices;

    /**
     * @var int[]
     */
    #[ApiProperty(openapiContext: [
        'description' => 'Shops associated with the group. On creation, optional from PrestaShop 9.2.0 where it defaults '
            . 'to the shops of the context, required on older versions.',
    ])]
    // Never fires from PrestaShop 9.2.0, the default value is set before the validation
    #[Assert\NotNull(groups: ['Create'])]
    #[Assert\All([new Assert\Sequentially([new Assert\Type('integer'), new Assert\Positive()])])]
    public array $shopIds;

    public const QUERY_MAPPING = [
        // Null unless the request targets a single shop: the query then reads no authorized modules
        '[_context][shopConstraint][shopId]' => '[shopId]',
        '[id]' => '[customerGroupId]',
        '[localizedNames]' => '[names]',
        '[reduction]' => '[reductionPercent]',
    ];
}
