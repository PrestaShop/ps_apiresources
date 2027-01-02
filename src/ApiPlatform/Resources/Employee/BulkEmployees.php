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

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\Employee;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use PrestaShop\PrestaShop\Core\Domain\Employee\Command\BulkDeleteEmployeeCommand;
use PrestaShop\PrestaShop\Core\Domain\Employee\Command\BulkUpdateEmployeeStatusCommand;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\EmployeeException;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\EmployeeNotFoundException;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSDelete;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSPartialUpdate;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The bulk operations of the domain share this class: the body of each operation is documented from its
 * command, so only the fields that command takes appear; the validation groups keep the field of one
 * operation optional for the others.
 */
#[ApiResource(
    operations: [
        new CQRSDelete(
            uriTemplate: '/employees/bulk-delete',
            CQRSCommand: BulkDeleteEmployeeCommand::class,
            scopes: ['employee_write'],
            allowEmptyBody: false,
            openapi: new OpenApiOperation(
                summary: 'Delete several employees.',
                description: 'Deletes the listed employees in order. The first employee that cannot be deleted (unknown: 404; '
                    . 'the only SuperAdmin of the shop: 422) stops the request: the employees listed '
                    . 'before it are deleted, the ones after it are kept. ' . Employee::SUPER_ADMIN_NOTE . ' ' . Employee::CONTEXT_EMPLOYEE_NOTE,
            ),
        ),
        new CQRSPartialUpdate(
            uriTemplate: '/employees/bulk-update-status',
            output: false,
            validationContext: ['groups' => ['Default', 'BulkUpdateStatus']],
            CQRSCommand: BulkUpdateEmployeeStatusCommand::class,
            CQRSCommandMapping: [
                '[enabled]' => '[status]',
            ],
            scopes: ['employee_write'],
            openapi: new OpenApiOperation(
                summary: 'Enable or disable several employees.',
                description: 'Sets the status of the listed employees in order. The first employee that cannot be changed '
                    . '(unknown: 404; the only SuperAdmin of the shop: 422) stops the request: the employees listed before '
                    . 'it are changed, the ones after it are not. ' . Employee::SUPER_ADMIN_NOTE . ' '
                    . Employee::CONTEXT_EMPLOYEE_NOTE,
            ),
        ),
    ],
    exceptionToStatus: [
        // The specific one first: AdminEmployeeException, EmployeeCannotChangeItselfException and
        // InvalidEmployeeIdException extend EmployeeException
        EmployeeNotFoundException::class => Response::HTTP_NOT_FOUND,
        EmployeeException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class BulkEmployees
{
    /**
     * Checked one by one: the commands cast each id with (int), "3abc" would act on employee 3.
     *
     * @var int[]
     */
    #[ApiProperty(openapiContext: ['example' => [1, 3]])]
    #[Assert\NotBlank]
    #[Assert\All([new Assert\Sequentially([new Assert\Type('integer'), new Assert\Positive()])])]
    public array $employeeIds;

    #[ApiProperty(openapiContext: ['description' => 'Status to set on every listed employee.'])]
    #[Assert\NotNull(groups: ['BulkUpdateStatus'])]
    public bool $enabled;
}
