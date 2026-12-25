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

use Symfony\Component\HttpFoundation\Response;
use Tests\Resources\DatabaseDump;

class ProfilePermissionEndpointTest extends ApiTestCase
{
    private const SUPER_ADMIN_PROFILE_ID = 1;
    private const UNKNOWN_ID = 99999;
    private const NO_TAB_PERMISSION = ['view' => false, 'add' => false, 'edit' => false, 'delete' => false];
    private const NO_MODULE_PERMISSION = ['view' => false, 'configure' => false, 'uninstall' => false];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (self::isVersionAtLeast('9.3.0')) {
            self::createApiClient(['profile_write', 'profile_permission_read', 'profile_permission_write']);
        }
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        DatabaseDump::restoreTables(['profile', 'profile_lang', 'access', 'module_access', 'authorization_role']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkippedByMinVersion('9.3.0');
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'get endpoint' => ['GET', '/profiles/1/permissions'];

        yield 'update endpoint' => ['PATCH', '/profiles/1/permissions', 'application/merge-patch+json'];
    }

    public function testGetPermissions(): int
    {
        $profileId = (int) $this->createItem('/profiles', [
            'names' => ['en-US' => 'API permission test profile', 'fr-FR' => 'API permission test profile'],
        ], ['profile_write'])['profileId'];

        $permissions = $this->getPermissions($profileId);
        $this->assertSame(['profileId', 'superAdmin', 'tabPermissions', 'modulePermissions'], array_keys($permissions));
        $this->assertSame($profileId, $permissions['profileId']);
        $this->assertFalse($permissions['superAdmin']);
        $this->assertNotEmpty($permissions['tabPermissions']);
        $this->assertNotEmpty($permissions['modulePermissions']);

        // A new profile has no permission
        $orders = $this->findTab($permissions, 'AdminOrders');
        $this->assertSame(['tabId' => $orders['tabId'], 'className' => 'AdminOrders'] + self::NO_TAB_PERMISSION, $orders);
        $module = $permissions['modulePermissions'][0];
        $this->assertSame(
            ['moduleId' => $module['moduleId'], 'technicalName' => $module['technicalName']] + self::NO_MODULE_PERMISSION,
            $module
        );

        return $profileId;
    }

    public function testGetSuperAdminPermissions(): void
    {
        $permissions = $this->getPermissions(self::SUPER_ADMIN_PROFILE_ID);

        $this->assertTrue($permissions['superAdmin']);
        $this->assertTrue($this->findTab($permissions, 'AdminOrders')['delete']);
    }

    /**
     * @depends testGetPermissions
     */
    public function testUpdatePermissions(int $profileId): int
    {
        $expected = $this->getPermissions($profileId);
        $ordersIndex = array_search('AdminOrders', array_column($expected['tabPermissions'], 'className'), true);
        $expected['tabPermissions'][$ordersIndex] = array_replace($expected['tabPermissions'][$ordersIndex], ['view' => true, 'edit' => true]);
        $expected['modulePermissions'][0] = array_replace($expected['modulePermissions'][0], ['view' => true, 'configure' => true]);

        // The items returned by the GET can be sent back as is, the other ones are unchanged
        $updated = $this->partialUpdateItem('/profiles/' . $profileId . '/permissions', [
            'tabPermissions' => [$expected['tabPermissions'][$ordersIndex]],
            'modulePermissions' => [$expected['modulePermissions'][0]],
        ], ['profile_permission_write']);
        $this->assertSame($expected, $updated);
        $this->assertSame($expected, $this->getPermissions($profileId));

        // A list left out is unchanged, an item without any permission removes all of them
        $expected['tabPermissions'][$ordersIndex] = array_replace($expected['tabPermissions'][$ordersIndex], self::NO_TAB_PERMISSION);
        $updated = $this->partialUpdateItem('/profiles/' . $profileId . '/permissions', [
            'tabPermissions' => [['tabId' => $expected['tabPermissions'][$ordersIndex]['tabId']] + self::NO_TAB_PERMISSION],
        ], ['profile_permission_write']);
        $this->assertSame($expected, $updated);

        return $profileId;
    }

    /**
     * @depends testUpdatePermissions
     */
    public function testInvalidUpdatesAreRefused(int $profileId): void
    {
        $before = $this->getPermissions($profileId);
        $tab = ['tabId' => $this->findTab($before, 'AdminOrders')['tabId'], 'view' => true] + self::NO_TAB_PERMISSION;
        $module = ['moduleId' => $before['modulePermissions'][0]['moduleId'], 'view' => true] + self::NO_MODULE_PERMISSION;

        $invalidBodies = [
            'missing permission' => ['tabPermissions' => [array_diff_key($tab, ['delete' => 0])]],
            'missing tab id' => ['tabPermissions' => [self::NO_TAB_PERMISSION]],
            'invalid tab id' => ['tabPermissions' => [['tabId' => 0] + $tab]],
            'duplicated tab' => ['tabPermissions' => [$tab, $tab]],
            'missing module permission' => ['modulePermissions' => [array_diff_key($module, ['uninstall' => 0])]],
            'duplicated module' => ['modulePermissions' => [$module, $module]],
        ];
        foreach ($invalidBodies as $body) {
            $this->partialUpdateItem('/profiles/' . $profileId . '/permissions', $body, ['profile_permission_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Nothing is saved when one of the items is unknown
        $this->partialUpdateItem('/profiles/' . $profileId . '/permissions', [
            'tabPermissions' => [$tab, ['tabId' => self::UNKNOWN_ID] + $tab],
        ], ['profile_permission_write'], Response::HTTP_NOT_FOUND);
        $this->partialUpdateItem('/profiles/' . $profileId . '/permissions', [
            'tabPermissions' => [$tab],
            'modulePermissions' => [['moduleId' => self::UNKNOWN_ID] + $module],
        ], ['profile_permission_write'], Response::HTTP_NOT_FOUND);

        $this->assertSame($before, $this->getPermissions($profileId));

        $this->partialUpdateItem('/profiles/' . self::SUPER_ADMIN_PROFILE_ID . '/permissions', [
            'tabPermissions' => [$tab],
        ], ['profile_permission_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testInvalidProfile(): void
    {
        foreach ([self::UNKNOWN_ID => Response::HTTP_NOT_FOUND, 0 => Response::HTTP_UNPROCESSABLE_ENTITY] as $profileId => $status) {
            $this->getItem('/profiles/' . $profileId . '/permissions', ['profile_permission_read'], $status);
            $this->partialUpdateItem('/profiles/' . $profileId . '/permissions', ['tabPermissions' => []], ['profile_permission_write'], $status);
        }
    }

    private function getPermissions(int $profileId): array
    {
        return $this->getItem('/profiles/' . $profileId . '/permissions', ['profile_permission_read']);
    }

    private function findTab(array $permissions, string $className): array
    {
        foreach ($permissions['tabPermissions'] as $tab) {
            if ($tab['className'] === $className) {
                return $tab;
            }
        }

        $this->fail(sprintf('Tab %s is not part of the permissions.', $className));
    }
}
