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

namespace PsApiResourcesTest\Integration\ApiPlatform;

use PrestaShop\PrestaShop\Core\Crypto\Hashing;
use Symfony\Component\HttpFoundation\Response;
use Tests\Resources\DatabaseDump;

class EmployeeEndpointTest extends ApiTestCase
{
    private static int $profileId;

    private static int $langId;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::resetTables();
        self::createApiClient(['employee_write', 'employee_read']);

        // Any profile but the super admin one, which no employee may grant
        self::$profileId = (int) \Db::getInstance()->getValue(
            'SELECT id_profile FROM `' . _DB_PREFIX_ . 'profile` WHERE id_profile <> 1 ORDER BY id_profile ASC'
        );
        self::$langId = (int) \Configuration::get('PS_LANG_DEFAULT');
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        self::resetTables();
    }

    protected static function resetTables(): void
    {
        DatabaseDump::restoreTables([
            'employee',
            'employee_shop',
        ]);
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'get endpoint' => [
            'GET',
            '/employees/1',
        ];

        if (self::isVersionAtLeast('9.2.2')) {
            yield 'update endpoint' => [
                'PATCH',
                '/employees/1',
            ];
        }

        yield 'delete endpoint' => [
            'DELETE',
            '/employees/1',
        ];

        yield 'list endpoint' => [
            'GET',
            '/employees',
        ];

        yield 'toggle status endpoint' => [
            'PUT',
            '/employees/1/toggle-status',
        ];

        yield 'bulk update status endpoint' => [
            'PATCH',
            '/employees/bulk-update-status',
        ];

        yield 'bulk delete endpoint' => [
            'DELETE',
            '/employees/bulk-delete',
        ];
    }

    /**
     * Seeded through the legacy object model, and not through the API: this resource has no
     * create operation, because AddEmployeeCommand builds the Password value object itself and
     * so requires the password policy bounds the CQRS normalizer has no way to supply. See the
     * class docblock of the Employee resource.
     *
     * @todo Create the fixtures through POST /employees once the core builds the Password value object
     *       from the password policy it injects, and the resource declares the create operation.
     */
    private function createEmployee(string $email, ?int $profileId = null): int
    {
        $employee = new \Employee();
        $employee->id_profile = $profileId ?? self::$profileId;
        $employee->id_lang = self::$langId;
        $employee->firstname = 'John';
        $employee->lastname = 'Doe';
        $employee->email = $email;
        $employee->passwd = (new Hashing())->hash('Pr3st@Sh0p!Test');
        $employee->active = true;
        $employee->default_tab = self::accessibleTabId();
        $employee->add();

        return (int) $employee->id;
    }

    /**
     * EditEmployeeHandler refuses a default page the profile cannot view, so the fixtures and
     * the update payload have to agree on a tab this profile actually has access to.
     */
    private static function accessibleTabId(): int
    {
        $tabIds = self::viewableTabIds(self::$profileId);
        self::assertNotEmpty($tabIds, sprintf('Profile %d can view no tab at all.', self::$profileId));

        return $tabIds[0];
    }

    /**
     * @return int[]
     */
    private static function viewableTabIds(int $profileId): array
    {
        // Profile::getProfileAccesses() keeps its result in a static cache
        return array_keys(array_filter(
            \Profile::getProfileAccesses($profileId),
            static fn (array $access): bool => '1' === $access['view']
        ));
    }

    /**
     * The GET payload of a fixture built by createEmployee().
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function expectedEmployee(int $employeeId, string $email, array $overrides = []): array
    {
        return array_replace([
            'employeeId' => $employeeId,
            'firstName' => 'John',
            'lastName' => 'Doe',
            'email' => $email,
            'defaultPageId' => self::accessibleTabId(),
            'languageId' => self::$langId,
            'enabled' => true,
            'profileId' => self::$profileId,
            'shopIds' => [1],
            'hasEnabledGravatar' => false,
            'avatarUrl' => null,
        ], $overrides);
    }

    private function isEmployeeEnabled(int $employeeId): bool
    {
        return (bool) $this->getItem('/employees/' . $employeeId, ['employee_read'])['enabled'];
    }

    public function testGetEmployee(): int
    {
        $employeeId = $this->createEmployee('john.doe@example.com');

        $employee = $this->getItem('/employees/' . $employeeId, ['employee_read']);
        // The avatar URL depends on the shop URL: its format is checked, then it is copied into the expected payload
        $this->assertArrayHasKey('avatarUrl', $employee);
        $this->assertIsString($employee['avatarUrl']);
        // The resource carries no password property at all, in either direction
        $this->assertEquals(
            $this->expectedEmployee($employeeId, 'john.doe@example.com', ['avatarUrl' => $employee['avatarUrl']]),
            $employee
        );

        return $employeeId;
    }

    /**
     * @depends testGetEmployee
     */
    public function testListEmployees(int $employeeId): int
    {
        $employees = $this->listItems('/employees', ['employee_read']);
        $this->assertGreaterThanOrEqual(1, $employees['totalItems']);

        // Search for the one created previously during the tests
        $testEmployee = null;
        foreach ($employees['items'] as $employee) {
            if ($employee['employeeId'] === $employeeId) {
                $testEmployee = $employee;
                break;
            }
        }
        $this->assertNotNull($testEmployee);
        // The grid selects e.*, so the raw rows carry the password hash and the reset token —
        // neither is declared on the resource, so neither is normalized out
        $this->assertIsString($testEmployee['profileName']);
        $this->assertEquals(
            [
                'employeeId' => $employeeId,
                'firstName' => 'John',
                'lastName' => 'Doe',
                'email' => 'john.doe@example.com',
                'profileId' => self::$profileId,
                'profileName' => $testEmployee['profileName'],
                'enabled' => true,
                'lastConnectionDate' => null,
            ],
            $testEmployee
        );

        return $employeeId;
    }

    /**
     * @depends testListEmployees
     */
    public function testDeleteEmployee(int $employeeId): void
    {
        $return = $this->deleteItem('/employees/' . $employeeId, ['employee_write']);
        // This endpoint returns empty response and 204 HTTP code
        $this->assertNull($return);

        // Getting the item should result in a 404 now
        $this->getItem('/employees/' . $employeeId, ['employee_read'], Response::HTTP_NOT_FOUND);
    }

    public function testToggleStatus(): void
    {
        $employeeId = $this->createEmployee('toggle.actions@example.com');
        $expected = $this->getItem('/employees/' . $employeeId, ['employee_read']);
        $this->assertTrue($expected['enabled']);

        // Blind toggle: enabled -> disabled, the updated employee is returned
        $expected['enabled'] = false;
        $this->assertEquals($expected, $this->updateItem('/employees/' . $employeeId . '/toggle-status', null, ['employee_write']));
        $this->assertEquals($expected, $this->getItem('/employees/' . $employeeId, ['employee_read']));

        // Blind toggle again: disabled -> enabled
        $expected['enabled'] = true;
        $this->assertEquals($expected, $this->updateItem('/employees/' . $employeeId . '/toggle-status', null, ['employee_write']));
        $this->assertEquals($expected, $this->getItem('/employees/' . $employeeId, ['employee_read']));
    }

    public function testToggleStatusNotFound(): void
    {
        $this->updateItem('/employees/999999/toggle-status', null, ['employee_write'], Response::HTTP_NOT_FOUND);
    }

    public function testGetNonExistentEmployee(): void
    {
        $this->getItem('/employees/999999', ['employee_read'], Response::HTTP_NOT_FOUND);
    }

    public function testDeleteNonExistentEmployee(): void
    {
        $this->deleteItem('/employees/999999', ['employee_write'], Response::HTTP_NOT_FOUND);
    }

    public function testInvalidEmail(): void
    {
        $this->markTestSkippedByMinVersion('9.2.2');

        $employeeId = $this->createEmployee('invalid.email@example.com');

        // The core Email value object answers an empty or too long address with an unmapped exception
        // and the object model refuses a non-ASCII local part
        foreach (['not-an-email', '', 'john@' . str_repeat('a', 250) . '.com', 'jöhn@example.com'] as $email) {
            $response = $this->partialUpdateItem('/employees/' . $employeeId, [
                'email' => $email,
            ], ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
            $this->assertValidationErrors([
                ['propertyPath' => 'email'],
            ], $response);
        }
        $this->assertEquals('invalid.email@example.com', $this->getItem('/employees/' . $employeeId, ['employee_read'])['email']);
    }

    /**
     * The API does not update the password (see the Employee resource): sending it answers 422
     */
    public function testPasswordIsRefused(): void
    {
        $this->markTestSkippedByMinVersion('9.2.2');

        $employeeId = $this->createEmployee('password.refused@example.com');
        $getPasswordHash = static fn (): string => (string) \Db::getInstance()->getValue(
            'SELECT passwd FROM `' . _DB_PREFIX_ . 'employee` WHERE id_employee = ' . $employeeId,
            false
        );
        $passwordHash = $getPasswordHash();
        $this->assertNotEmpty($passwordHash);

        $response = $this->partialUpdateItem('/employees/' . $employeeId, [
            'plainPassword' => ['plainPassword' => 'a', 'minLength' => 1, 'maxLength' => 72, 'minScore' => 0],
        ], ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'plainPassword'],
        ], $response);
        $this->assertSame($passwordHash, $getPasswordHash());
    }

    /**
     * The back office form requires both names (NotBlank) up to 255 characters: an empty name used to reach the
     * object model, whose validation answers 500
     */
    public function testInvalidNames(): void
    {
        $this->markTestSkippedByMinVersion('9.2.2');

        $employeeId = $this->createEmployee('invalid.names@example.com');
        $employee = $this->getItem('/employees/' . $employeeId, ['employee_read']);

        foreach (['firstName', 'lastName'] as $field) {
            foreach (['', str_repeat('a', 256)] as $value) {
                $response = $this->partialUpdateItem('/employees/' . $employeeId, [
                    $field => $value,
                ], ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
                $this->assertValidationErrors([
                    ['propertyPath' => $field],
                ], $response);
            }
        }
        $this->assertEquals($employee, $this->getItem('/employees/' . $employeeId, ['employee_read']));
    }

    /**
     * Employee 1 is the only SuperAdmin of the test shop
     */
    public function testOnlySuperAdminIsProtected(): void
    {
        $this->updateItem('/employees/1/toggle-status', null, ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->deleteItem('/employees/1', ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->partialUpdateItem('/employees/bulk-update-status', [
            'employeeIds' => [1],
            'enabled' => false,
        ], ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->bulkDeleteItems('/employees/bulk-delete', [
            'employeeIds' => [1],
        ], ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->assertTrue($this->isEmployeeEnabled(1));
    }

    public function testInvalidIds(): void
    {
        $this->markTestSkippedByMinVersion('9.2.2');

        $employeeId = $this->createEmployee('invalid.ids@example.com');
        $employee = $this->getItem('/employees/' . $employeeId, ['employee_read']);

        foreach (['defaultPageId', 'languageId', 'profileId'] as $field) {
            foreach ([0, -1] as $value) {
                $response = $this->partialUpdateItem('/employees/' . $employeeId, [
                    $field => $value,
                ], ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
                $this->assertValidationErrors([
                    ['propertyPath' => $field],
                ], $response);
            }
        }
        $this->assertEquals($employee, $this->getItem('/employees/' . $employeeId, ['employee_read']));
    }

    public function testInvalidIntegerLists(): void
    {
        $this->assertIntegerListRejected('PATCH', '/employees/bulk-update-status', 'employeeIds', ['employee_write']);
        $this->assertIntegerListRejected('DELETE', '/employees/bulk-delete', 'employeeIds', ['employee_write']);
        if (self::isVersionAtLeast('9.2.2')) {
            $employeeId = $this->createEmployee('invalid.shops@example.com');
            $this->assertIntegerListRejected('PATCH', '/employees/' . $employeeId, 'shopIds', ['employee_write']);
        }
    }

    public function testBulkUpdateStatus(): void
    {
        $employeeIds = [
            $this->createEmployee('bulk1.actions@example.com'),
            $this->createEmployee('bulk2.actions@example.com'),
        ];

        $this->partialUpdateItem('/employees/bulk-update-status', [
            'employeeIds' => $employeeIds,
            'enabled' => false,
        ], ['employee_write'], Response::HTTP_NO_CONTENT);

        foreach ($employeeIds as $employeeId) {
            $this->assertFalse($this->isEmployeeEnabled($employeeId));
        }

        $this->partialUpdateItem('/employees/bulk-update-status', [
            'employeeIds' => $employeeIds,
            'enabled' => true,
        ], ['employee_write'], Response::HTTP_NO_CONTENT);

        foreach ($employeeIds as $employeeId) {
            $this->assertTrue($this->isEmployeeEnabled($employeeId));
        }
    }

    public function testFilterEmployeesByStatus(): void
    {
        $enabledEmployeeId = $this->createEmployee('filter.enabled@example.com');
        $disabledEmployeeId = $this->createEmployee('filter.disabled@example.com');
        $this->updateItem('/employees/' . $disabledEmployeeId . '/toggle-status', null, ['employee_write']);

        // The email filter is a LIKE: "filter." matches both fixtures, and only them
        $employees = $this->listItems('/employees', ['employee_read'], ['email' => 'filter.', 'enabled' => 0]);
        $this->assertEquals(['email' => 'filter.', 'enabled' => 0], $employees['filters']);
        $this->assertEquals(1, $employees['totalItems']);
        $this->assertIsString($employees['items'][0]['profileName']);
        $profileName = $employees['items'][0]['profileName'];

        $expectedItem = static fn (int $employeeId, string $email, bool $enabled): array => [
            'employeeId' => $employeeId,
            'firstName' => 'John',
            'lastName' => 'Doe',
            'email' => $email,
            'profileId' => self::$profileId,
            'profileName' => $profileName,
            'enabled' => $enabled,
            'lastConnectionDate' => null,
        ];
        $this->assertEquals([$expectedItem($disabledEmployeeId, 'filter.disabled@example.com', false)], $employees['items']);

        // Sorted on the active column too
        $employees = $this->listItems('/employees?orderBy=enabled&sortOrder=asc', ['employee_read'], ['email' => 'filter.']);
        $this->assertEquals('enabled', $employees['orderBy']);
        $this->assertEquals(2, $employees['totalItems']);
        $this->assertEquals(
            [
                $expectedItem($disabledEmployeeId, 'filter.disabled@example.com', false),
                $expectedItem($enabledEmployeeId, 'filter.enabled@example.com', true),
            ],
            $employees['items']
        );
    }

    public function testSortEmployees(): void
    {
        $neverConnectedId = $this->createEmployee('sort.never@example.com');
        $connectedId = $this->createEmployee('sort.connected@example.com');
        // No endpoint sets the last connection date
        \Db::getInstance()->update('employee', ['last_connection_date' => '2026-01-15'], 'id_employee = ' . $connectedId);

        $employees = $this->listItems('/employees?orderBy=lastConnectionDate&sortOrder=desc', ['employee_read'], ['email' => 'sort.']);
        $this->assertEquals('lastConnectionDate', $employees['orderBy']);
        $this->assertSame([$connectedId, $neverConnectedId], array_column($employees['items'], 'employeeId'));

        // Employee 1 is the only SuperAdmin
        $employees = $this->listItems('/employees?orderBy=profileName&sortOrder=desc', ['employee_read']);
        $this->assertEquals('profileName', $employees['orderBy']);
        $this->assertSame(1, $employees['items'][0]['employeeId']);
    }

    public function testBulkActionsRefuseInvalidIds(): void
    {
        $employeeId = $this->createEmployee('bulkinvalid.actions@example.com');

        // The commands cast each id with (int): "<id>abc" must not act on the employee
        $response = $this->partialUpdateItem('/employees/bulk-update-status', [
            'employeeIds' => [$employeeId . 'abc', -1],
            'enabled' => false,
        ], ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'employeeIds[0]'],
            ['propertyPath' => 'employeeIds[1]'],
        ], $response);
        $this->assertTrue($this->isEmployeeEnabled($employeeId));

        $response = $this->partialUpdateItem('/employees/bulk-update-status', [
            'employeeIds' => [$employeeId],
        ], ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'enabled'],
        ], $response);

        $response = $this->requestApi('DELETE', '/employees/bulk-delete', [
            'employeeIds' => [$employeeId . 'abc'],
        ], ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'employeeIds[0]'],
        ], $response);
        $this->getItem('/employees/' . $employeeId, ['employee_read']);
    }

    public function testBulkActionsRefuseEmptyIds(): void
    {
        $response = $this->partialUpdateItem('/employees/bulk-update-status', [
            'employeeIds' => [],
            'enabled' => false,
        ], ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'employeeIds'],
        ], $response);

        $response = $this->bulkDeleteItems('/employees/bulk-delete', [
            'employeeIds' => [],
        ], ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'employeeIds'],
        ], $response);
    }

    public function testBulkUpdateStatusStopsAtTheFirstUnknownId(): void
    {
        $firstEmployeeId = $this->createEmployee('bulkstatuspartial1.actions@example.com');
        $lastEmployeeId = $this->createEmployee('bulkstatuspartial2.actions@example.com');

        // Core behaviour: the ids before the unknown one are changed, the following ones are not
        $this->partialUpdateItem('/employees/bulk-update-status', [
            'employeeIds' => [$firstEmployeeId, 999999, $lastEmployeeId],
            'enabled' => false,
        ], ['employee_write'], Response::HTTP_NOT_FOUND);

        $this->assertFalse($this->isEmployeeEnabled($firstEmployeeId));
        $this->assertTrue($this->isEmployeeEnabled($lastEmployeeId));
    }

    public function testBulkDelete(): void
    {
        $employeeIds = [
            $this->createEmployee('bulkdelete1.actions@example.com'),
            $this->createEmployee('bulkdelete2.actions@example.com'),
        ];

        $this->bulkDeleteItems('/employees/bulk-delete', [
            'employeeIds' => $employeeIds,
        ], ['employee_write']);

        // Deleted employees are really gone, the GET no longer resolves them
        foreach ($employeeIds as $employeeId) {
            $this->getItem('/employees/' . $employeeId, ['employee_read'], Response::HTTP_NOT_FOUND);
        }
    }

    /**
     * The PATCH needs PrestaShop/PrestaShop#43276 (9.2.2): before it, EditEmployeeHandler overwrites every field
     * whether it was sent or not, and saves a new employee on an unknown id. Each request sends one field only and
     * the whole payload is asserted, so a field reset by the handler fails the test.
     */
    public function testPartialUpdateEmployee(): void
    {
        $this->markTestSkippedByMinVersion('9.2.2');

        $employeeId = $this->createEmployee('partial.update@example.com');
        $expectedEmployee = $this->getItem('/employees/' . $employeeId, ['employee_read']);
        $this->assertEquals($this->expectedEmployee($employeeId, 'partial.update@example.com', [
            'avatarUrl' => $expectedEmployee['avatarUrl'],
        ]), $expectedEmployee);

        $expectedEmployee['firstName'] = 'Johnny';
        $this->assertEquals(
            $expectedEmployee,
            $this->partialUpdateItem('/employees/' . $employeeId, ['firstName' => 'Johnny'], ['employee_write'])
        );

        // The first name of the previous request is kept
        $expectedEmployee['lastName'] = 'Durand';
        $this->assertEquals(
            $expectedEmployee,
            $this->partialUpdateItem('/employees/' . $employeeId, ['lastName' => 'Durand'], ['employee_write'])
        );

        $expectedEmployee['enabled'] = false;
        $this->assertEquals(
            $expectedEmployee,
            $this->partialUpdateItem('/employees/' . $employeeId, ['enabled' => false], ['employee_write'])
        );

        // A page and a profile that go together: the core refuses a default page the profile cannot view
        $otherProfileId = (int) \Db::getInstance()->getValue(
            'SELECT id_profile FROM `' . _DB_PREFIX_ . 'profile` WHERE id_profile NOT IN (1, ' . self::$profileId . ') ORDER BY id_profile DESC'
        );
        $commonTabIds = array_diff(
            array_intersect(self::viewableTabIds(self::$profileId), self::viewableTabIds($otherProfileId)),
            [self::accessibleTabId()]
        );
        $this->assertNotEmpty($commonTabIds);

        $updates = [
            'email' => 'partial.updated@example.com',
            'languageId' => (int) \Language::getIdByLocale('fr-FR', true),
            'defaultPageId' => reset($commonTabIds),
            'profileId' => $otherProfileId,
        ];
        foreach ($updates as $field => $value) {
            $this->assertNotEquals($value, $expectedEmployee[$field]);
            $expectedEmployee[$field] = $value;
            $this->assertEquals(
                $expectedEmployee,
                $this->partialUpdateItem('/employees/' . $employeeId, [$field => $value], ['employee_write'])
            );
        }

        // The avatar comes from Gravatar once it is enabled
        $employee = $this->partialUpdateItem('/employees/' . $employeeId, ['hasEnabledGravatar' => true], ['employee_write']);
        $this->assertStringContainsString('gravatar.com', $employee['avatarUrl']);
        $expectedEmployee['hasEnabledGravatar'] = true;
        $expectedEmployee['avatarUrl'] = $employee['avatarUrl'];
        $this->assertEquals($expectedEmployee, $employee);

        $this->assertEquals($expectedEmployee, $this->getItem('/employees/' . $employeeId, ['employee_read']));

        $this->partialUpdateItem('/employees/999999', ['lastName' => 'Durand'], ['employee_write'], Response::HTTP_NOT_FOUND);
    }

    /**
     * PrestaShop/PrestaShop#43738 (9.2.2): like the status toggle, the PATCH keeps the only SuperAdmin of the
     * shop (employee 1) an enabled SuperAdmin
     */
    public function testOnlySuperAdminKeepsItsStatusAndProfile(): void
    {
        $this->markTestSkippedByMinVersion('9.2.2');

        $superAdmin = $this->getItem('/employees/1', ['employee_read']);
        $this->assertEquals(1, $superAdmin['profileId']);

        $this->partialUpdateItem('/employees/1', ['enabled' => false], ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        // The default page is sent too, so that the profile check is the one that answers
        $this->partialUpdateItem('/employees/1', [
            'profileId' => self::$profileId,
            'defaultPageId' => self::accessibleTabId(),
        ], ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertEquals($superAdmin, $this->getItem('/employees/1', ['employee_read']));
    }

    /**
     * PrestaShop/PrestaShop#43450 (9.2.3): only a super admin changes a super admin, and an API client has no
     * employee, so it cannot change any of them, even when the shop has another one
     */
    public function testSuperAdminCannotBeChangedByAnApiClient(): void
    {
        $this->markTestSkippedByMinVersion('9.2.3');

        $superAdminId = $this->createEmployee('other.superadmin@example.com', 1);
        $superAdmin = $this->getItem('/employees/' . $superAdminId, ['employee_read']);

        $this->partialUpdateItem('/employees/' . $superAdminId, ['lastName' => 'Durand'], ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->updateItem('/employees/' . $superAdminId . '/toggle-status', null, ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->deleteItem('/employees/' . $superAdminId, ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->partialUpdateItem('/employees/bulk-update-status', [
            'employeeIds' => [$superAdminId],
            'enabled' => false,
        ], ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->bulkDeleteItems('/employees/bulk-delete', [
            'employeeIds' => [$superAdminId],
        ], ['employee_write'], Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->assertEquals($superAdmin, $this->getItem('/employees/' . $superAdminId, ['employee_read']));
    }

    /**
     * PrestaShop/PrestaShop#43450 (9.2.3): the profile, language, shops and default page sent must exist
     */
    public function testUnknownReferencesAreRefused(): void
    {
        $this->markTestSkippedByMinVersion('9.2.3');

        $employeeId = $this->createEmployee('unknown.references@example.com');
        $employee = $this->getItem('/employees/' . $employeeId, ['employee_read']);

        foreach ([
            'profileId' => 999999,
            'languageId' => 999999,
            'shopIds' => [999999],
            'defaultPageId' => 999999,
        ] as $field => $value) {
            $this->partialUpdateItem('/employees/' . $employeeId, [
                $field => $value,
            ], ['employee_write'], Response::HTTP_NOT_FOUND);
        }

        $this->assertEquals($employee, $this->getItem('/employees/' . $employeeId, ['employee_read']));
    }

    /**
     * PrestaShop/PrestaShop#43450 (9.2.3): a sort field the resource does not expose, such as the password
     * hash, is ignored and the default order applies
     */
    public function testSortByUnexposedFieldIsIgnored(): void
    {
        $this->markTestSkippedByMinVersion('9.2.3');

        // The sort order still applies, to the default field
        $defaultOrder = $this->listItems('/employees?sortOrder=desc', ['employee_read']);
        $employees = $this->listItems('/employees?orderBy=passwd&sortOrder=desc', ['employee_read']);

        $this->assertEquals($defaultOrder['orderBy'], $employees['orderBy']);
        $this->assertSame(
            array_column($defaultOrder['items'], 'employeeId'),
            array_column($employees['items'], 'employeeId')
        );
    }

    public function testBulkDeleteStopsAtTheFirstUnknownId(): void
    {
        $firstEmployeeId = $this->createEmployee('bulkpartial1.actions@example.com');
        $lastEmployeeId = $this->createEmployee('bulkpartial2.actions@example.com');

        // Core behaviour: the ids before the unknown one are deleted, the following ones are kept
        $this->bulkDeleteItems('/employees/bulk-delete', [
            'employeeIds' => [$firstEmployeeId, 999999, $lastEmployeeId],
        ], ['employee_write'], Response::HTTP_NOT_FOUND);

        $this->getItem('/employees/' . $firstEmployeeId, ['employee_read'], Response::HTTP_NOT_FOUND);
        $this->getItem('/employees/' . $lastEmployeeId, ['employee_read']);
    }
}
