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
use PrestaShop\PrestaShop\Core\Domain\Employee\Command\DeleteEmployeeCommand;
use PrestaShop\PrestaShop\Core\Domain\Employee\Command\EditEmployeeCommand;
use PrestaShop\PrestaShop\Core\Domain\Employee\Command\ToggleEmployeeStatusCommand;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\EmployeeException;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\EmployeeNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Employee\Query\GetEmployeeForEditing;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSDelete;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGet;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSPartialUpdate;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSUpdate;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The employee resource has no create operation, and no password property, on purpose.
 *
 * `AddEmployeeCommand::__construct()` and `EditEmployeeCommand::setPlainPassword()` both build
 * the `Password` value object themselves and therefore require `$minLength`, `$maxLength` and
 * `$minScore` — the shop's password policy, which the container injects into
 * `EmployeeFormDataHandler` from `PasswordPolicyConfiguration`. The CQRS normalizer builds the
 * command from the request payload alone, so those three bounds could only reach it by being
 * declared as writable properties, which would let a client relax the policy on the way in.
 *
 * Creating an employee, and setting a password, therefore need a core change first: either the
 * handler builds the `Password` from the injected policy, or the policy joins the parameters
 * `ContextParametersProvider` already exposes under `_context`.
 */
#[ApiResource(
    operations: [
        new CQRSGet(
            uriTemplate: '/employees/{employeeId}',
            requirements: ['employeeId' => '\d+'],
            CQRSQuery: GetEmployeeForEditing::class,
            scopes: [
                'employee_read',
            ],
            CQRSQueryMapping: self::QUERY_MAPPING,
        ),
        new CQRSPartialUpdate(
            uriTemplate: '/employees/{employeeId}',
            requirements: ['employeeId' => '\d+'],
            CQRSCommand: EditEmployeeCommand::class,
            CQRSQuery: GetEmployeeForEditing::class,
            scopes: [
                'employee_write',
            ],
            CQRSQueryMapping: self::QUERY_MAPPING,
            CQRSCommandMapping: self::COMMAND_MAPPING,
            openapi: new OpenApiOperation(
                summary: 'Update an employee.',
                description: 'Updates the fields sent and returns the updated employee. The only SuperAdmin of the '
                    . 'shop cannot be disabled or given another profile (422) from PrestaShop 9.2.2 '
                    . '(PrestaShop/PrestaShop#43738). Before PrestaShop 9.2.2 '
                    . '(PrestaShop/PrestaShop#43276), the core overwrites every field with the value of the request: '
                    . 'send the whole representation (firstName, lastName, email, defaultPageId, languageId, profileId, '
                    . 'shopIds, hasEnabledGravatar, enabled), a request without the email answers 500, and an '
                    . 'unknown employeeId answers 500 or 422 instead of 404.',
            ),
        ),
        new CQRSUpdate(
            uriTemplate: '/employees/{employeeId}/toggle-status',
            requirements: ['employeeId' => '\d+'],
            allowEmptyBody: true,
            CQRSCommand: ToggleEmployeeStatusCommand::class,
            CQRSQuery: GetEmployeeForEditing::class,
            scopes: [
                'employee_write',
            ],
            CQRSQueryMapping: self::QUERY_MAPPING,
            openapi: new OpenApiOperation(
                summary: 'Toggle the status of an employee.',
                description: 'Flips the enabled status without a body and returns the updated employee. To set a '
                    . 'given status, send enabled to PATCH /employees/{employeeId}. The only SuperAdmin of the shop '
                    . 'cannot be disabled (422). ' . self::CONTEXT_EMPLOYEE_NOTE,
            ),
        ),
        new CQRSDelete(
            uriTemplate: '/employees/{employeeId}',
            requirements: ['employeeId' => '\d+'],
            CQRSCommand: DeleteEmployeeCommand::class,
            scopes: [
                'employee_write',
            ],
            openapi: new OpenApiOperation(
                summary: 'Delete an employee.',
                description: 'Deletes the employee. The only SuperAdmin of the shop cannot be deleted (422). '
                    . self::CONTEXT_EMPLOYEE_NOTE,
            ),
        ),
    ],
    exceptionToStatus: [
        // The specific one first: ApiPlatform keeps the first entry the exception is an
        // instance of, and EmployeeNotFoundException extends EmployeeException
        EmployeeNotFoundException::class => Response::HTTP_NOT_FOUND,
        EmployeeException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class Employee
{
    /**
     * Shared by the operations whose handler reads the employee of the back office context.
     */
    public const CONTEXT_EMPLOYEE_NOTE = 'Before PrestaShop 9.2.2 (PrestaShop/PrestaShop#43276), the core reads the '
        . 'employee of the back office context, which an API client does not have: the operation runs, but a shop '
        . 'in debug mode turns the resulting PHP warning into a 500.';

    public const COMMAND_MAPPING = [
        '[employee_id]' => '[employeeId]',
        '[enabled]' => '[active]',
        '[shopIds]' => '[shopAssociation]',
    ];

    public const QUERY_MAPPING = [
        '[employee_id][value]' => '[employeeId]',
        '[active]' => '[enabled]',
        // EditableEmployee::hasEnabledGravatar() is read as "enabledGravatar"
        '[enabledGravatar]' => '[hasEnabledGravatar]',
        '[shopAssociation]' => '[shopIds]',
    ];

    #[ApiProperty(identifier: true)]
    public int $employeeId;

    public string $firstName;

    public string $lastName;

    // The core Email value object refuses an empty or too long address with an exception no status is mapped to
    #[Assert\NotBlank(allowNull: true)]
    #[Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT)]
    #[Assert\Length(max: 255)]
    public string $email;

    // The BO form only offers existing pages, languages and profiles; the core saves any integer
    #[ApiProperty(openapiContext: ['description' => 'Back office page (tab) id the employee lands on.', 'example' => 1])]
    #[Assert\Positive]
    public int $defaultPageId;

    #[ApiProperty(openapiContext: ['example' => 1])]
    #[Assert\Positive]
    public int $languageId;

    public bool $enabled;

    #[ApiProperty(openapiContext: ['example' => 1])]
    #[Assert\Positive]
    public int $profileId;

    /**
     * @var int[]
     */
    #[ApiProperty(openapiContext: [
        'description' => 'Ids of the shops the employee can access. A SuperAdmin accesses every shop, whatever is '
            . 'sent. The existence of the shops is not checked.',
        'example' => [1],
    ])]
    #[Assert\All([new Assert\Type('integer'), new Assert\Positive()])]
    public array $shopIds;

    public bool $hasEnabledGravatar;

    public ?string $avatarUrl = null;
}
