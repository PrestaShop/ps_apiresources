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

use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagManager;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagSettings;
use PrestaShop\PrestaShop\Core\Multistore\MultistoreConfig;
use Symfony\Component\HttpFoundation\Response;
use Tests\Resources\DatabaseDump;
use Tests\Resources\Resetter\ConfigurationResetter;
use Tests\Resources\Resetter\FeatureFlagResetter;
use Tests\Resources\Resetter\ShopResetter;

/**
 * The shop context of the search settings and of the search indexation: a setting updated for a shop is overridden
 * for that shop only, a list of shops is refused by the settings, an unknown shop group answers 404.
 */
class SearchMultiShopEndpointTest extends ApiTestCase
{
    private const DEFAULT_SHOP_ID = 1;
    private const NON_EXISTENT_SHOP_GROUP_ID = 999;

    private static int $secondShopId;

    public static function setUpBeforeClass(): void
    {
        // The search settings and the indexation status only exist since PrestaShop 9.3.0
        if (self::isVersionUnder('9.3.0')) {
            static::markTestSkipped('The search settings endpoints require PrestaShop 9.3.0.');

            return;
        }

        parent::setUpBeforeClass();
        ShopResetter::resetShops();
        ConfigurationResetter::resetConfiguration();
        DatabaseDump::restoreTables(['configuration_lang']);

        self::updateConfiguration(MultistoreConfig::FEATURE_STATUS, 1);
        self::$secondShopId = self::addShop('Second shop for search tests', (int) \Shop::getGroupFromShop(self::DEFAULT_SHOP_ID, true));
        self::createApiClient(['search_read', 'search_write']);
        self::getContainer()->get(FeatureFlagManager::class)->enable(FeatureFlagSettings::FEATURE_FLAG_ADMIN_API_MULTISTORE);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        ShopResetter::resetShops();
        ConfigurationResetter::resetConfiguration();
        FeatureFlagResetter::resetFeatureFlags();
        DatabaseDump::restoreTables(['configuration_lang']);
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'get settings endpoint' => ['GET', '/search-settings?allShops=1'];
        yield 'update settings endpoint' => ['PATCH', '/search-settings?allShops=1'];
        yield 'indexation endpoint' => ['POST', '/search-indexation?allShops=1'];
    }

    public function testSettingUpdatedForOneShop(): void
    {
        $allShops = $this->partialUpdateItem('/search-settings?allShops=1', ['productNameWeight' => 6, 'referenceWeight' => 10], ['search_write']);
        $defaultShop = $this->getItem('/search-settings?shopId=' . self::DEFAULT_SHOP_ID, ['search_read']);

        $secondShop = $this->partialUpdateItem('/search-settings?shopId=' . self::$secondShopId, ['productNameWeight' => 15], ['search_write']);
        $expectedSecondShop = array_replace($allShops, ['productNameWeight' => 15]);
        $this->assertEquals($expectedSecondShop, $secondShop);
        $this->assertEquals($expectedSecondShop, $this->getItem('/search-settings?shopId=' . self::$secondShopId, ['search_read']));

        // The other shop and the all shops values are untouched
        $this->assertEquals($defaultShop, $this->getItem('/search-settings?shopId=' . self::DEFAULT_SHOP_ID, ['search_read']));
        $this->assertEquals($allShops, $this->getItem('/search-settings?allShops=1', ['search_read']));

        // Only the setting sent is overridden: the second shop keeps following the all shops value of the others
        $this->partialUpdateItem('/search-settings?allShops=1', ['referenceWeight' => 11], ['search_write']);
        $this->assertEquals(
            array_replace($expectedSecondShop, ['referenceWeight' => 11]),
            $this->getItem('/search-settings?shopId=' . self::$secondShopId, ['search_read'])
        );
    }

    public function testListOfShopsIsRefusedBySettings(): void
    {
        $shopIds = self::DEFAULT_SHOP_ID . ',' . self::$secondShopId;
        $this->getItem('/search-settings?shopIds=' . $shopIds, ['search_read'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->partialUpdateItem('/search-settings?shopIds=' . $shopIds, ['productNameWeight' => 3], ['search_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testUnknownShopGroup(): void
    {
        $context = '?shopGroupId=' . self::NON_EXISTENT_SHOP_GROUP_ID;
        $this->getItem('/search-settings' . $context, ['search_read'], Response::HTTP_NOT_FOUND);
        $this->partialUpdateItem('/search-settings' . $context, ['productNameWeight' => 3], ['search_write'], Response::HTTP_NOT_FOUND);
        $this->createItem('/search-indexation' . $context, ['full' => false], ['search_write'], Response::HTTP_NOT_FOUND);
    }
}
