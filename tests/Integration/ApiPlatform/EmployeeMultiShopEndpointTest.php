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
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagManager;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagSettings;
use PrestaShop\PrestaShop\Core\Multistore\MultistoreConfig;
use Symfony\Component\HttpFoundation\Response;
use Tests\Resources\DatabaseDump;
use Tests\Resources\Resetter\ConfigurationResetter;
use Tests\Resources\Resetter\FeatureFlagResetter;
use Tests\Resources\Resetter\ShopResetter;

/**
 * The core only writes the shop association of an employee when the multistore is active.
 */
class EmployeeMultiShopEndpointTest extends ApiTestCase
{
    protected const DEFAULT_SHOP_ID = 1;
    protected static int $secondShopId;

    public static function setUpBeforeClass(): void
    {
        if (self::isVersionUnder('9.2.2')) {
            static::markTestSkipped('The employee PATCH requires PrestaShop 9.2.2');

            return;
        }

        parent::setUpBeforeClass();
        ShopResetter::resetShops();
        ConfigurationResetter::resetConfiguration();
        self::restoreEmployeeTables();

        self::updateConfiguration(MultistoreConfig::FEATURE_STATUS, 1);
        self::updateConfiguration('PS_ADMIN_API_FORCE_DEBUG_SECURED', 0);
        self::$secondShopId = self::addShop('Second shop for employee tests', self::DEFAULT_SHOP_ID);
        self::createApiClient(['employee_write', 'employee_read']);

        $featureFlagManager = self::getContainer()->get(FeatureFlagManager::class);
        $featureFlagManager->enable(FeatureFlagSettings::FEATURE_FLAG_ADMIN_API_MULTISTORE);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        ShopResetter::resetShops();
        ConfigurationResetter::resetConfiguration();
        FeatureFlagResetter::resetFeatureFlags();
        self::restoreEmployeeTables();
    }

    protected static function restoreEmployeeTables(): void
    {
        DatabaseDump::restoreTables(['employee', 'employee_shop']);
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'update endpoint' => ['PATCH', '/employees/1'];
    }

    public function testUpdateShopIds(): void
    {
        $shopContext = ['extra' => ['parameters' => ['shopId' => self::DEFAULT_SHOP_ID]]];
        $employeeId = $this->createEmployee();
        $expectedEmployee = $this->getItem('/employees/' . $employeeId, ['employee_read'], Response::HTTP_OK, $shopContext);

        foreach ([[self::$secondShopId], [self::DEFAULT_SHOP_ID, self::$secondShopId], [self::DEFAULT_SHOP_ID]] as $shopIds) {
            $expectedEmployee['shopIds'] = $shopIds;
            $this->assertEquals(
                $expectedEmployee,
                $this->partialUpdateItem('/employees/' . $employeeId, ['shopIds' => $shopIds], ['employee_write'], Response::HTTP_OK, $shopContext)
            );
            $this->assertEquals(
                $expectedEmployee,
                $this->getItem('/employees/' . $employeeId, ['employee_read'], Response::HTTP_OK, $shopContext)
            );
        }
    }

    /**
     * Through the object model: the resource has no create operation (see the Employee resource).
     */
    private function createEmployee(): int
    {
        // Any profile but the SuperAdmin one, which accesses every shop, with a default page it can view
        $profileId = (int) \Db::getInstance()->getValue(
            'SELECT id_profile FROM `' . _DB_PREFIX_ . 'profile` WHERE id_profile <> 1 ORDER BY id_profile ASC'
        );
        $viewableTabs = array_filter(
            \Profile::getProfileAccesses($profileId),
            static fn (array $access): bool => '1' === $access['view']
        );

        $employee = new \Employee();
        $employee->id_profile = $profileId;
        $employee->id_lang = (int) \Configuration::get('PS_LANG_DEFAULT');
        $employee->firstname = 'John';
        $employee->lastname = 'Doe';
        $employee->email = 'multishop@example.com';
        $employee->passwd = (new Hashing())->hash('Pr3st@Sh0p!Test');
        $employee->active = true;
        $employee->default_tab = (int) array_key_first($viewableTabs);
        $employee->add();

        return (int) $employee->id;
    }
}
