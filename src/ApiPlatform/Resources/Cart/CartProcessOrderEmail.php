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

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\Cart;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use PrestaShop\PrestaShop\Core\Domain\Cart\Exception\CartConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Cart\Exception\CartNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Order\Command\SendProcessOrderEmailCommand;
use PrestaShop\PrestaShop\Core\Domain\Order\Exception\OrderException;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSCreate;
use Symfony\Component\HttpFoundation\Response;

#[ApiResource(
    operations: [
        // Every call sends a new email: a non-idempotent action, hence the POST method
        new CQRSCreate(
            uriTemplate: '/carts/{cartId}/process-order-emails',
            requirements: ['cartId' => '\d+'],
            read: false,
            output: false,
            allowEmptyBody: true,
            CQRSCommand: SendProcessOrderEmailCommand::class,
            scopes: [
                'order_write',
            ],
        ),
    ],
    exceptionToStatus: [
        CartNotFoundException::class => Response::HTTP_NOT_FOUND,
        CustomerNotFoundException::class => Response::HTTP_NOT_FOUND,
        // A cart without customer (id_customer = 0): new CustomerId(0) in the handler
        CustomerConstraintException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
        CartConstraintException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
        // The handler wraps the legacy errors in it, and OrderEmailSendException (mail not sent) extends it
        OrderException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class CartProcessOrderEmail
{
    #[ApiProperty(identifier: true)]
    public int $cartId;
}
