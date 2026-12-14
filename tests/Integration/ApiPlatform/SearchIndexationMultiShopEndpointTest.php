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
use Tests\Resources\Resetter\ConfigurationResetter;
use Tests\Resources\Resetter\FeatureFlagResetter;
use Tests\Resources\Resetter\ShopResetter;

/**
 * The shop context of the search indexation: an unknown shop group answers 404 on the status and on the indexation.
 */
class SearchIndexationMultiShopEndpointTest extends ApiTestCase
{
    private const DEFAULT_SHOP_ID = 1;
    private const NON_EXISTENT_SHOP_GROUP_ID = 999;

    private static int $secondShopId;

    public static function setUpBeforeClass(): void
    {
        // The indexation status only exists since PrestaShop 9.3.0
        if (self::isVersionUnder('9.3.0')) {
            static::markTestSkipped('The search indexation endpoints require PrestaShop 9.3.0.');

            return;
        }

        parent::setUpBeforeClass();
        ShopResetter::resetShops();
        ConfigurationResetter::resetConfiguration();

        self::updateConfiguration(MultistoreConfig::FEATURE_STATUS, 1);
        self::updateConfiguration('PS_ADMIN_API_FORCE_DEBUG_SECURED', 0);
        self::$secondShopId = self::addShop('Second shop for search indexation tests', (int) \Shop::getGroupFromShop(self::DEFAULT_SHOP_ID, true));
        self::createApiClient(['search_read', 'search_write']);
        self::getContainer()->get(FeatureFlagManager::class)->enable(FeatureFlagSettings::FEATURE_FLAG_ADMIN_API_MULTISTORE);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        ShopResetter::resetShops();
        ConfigurationResetter::resetConfiguration();
        FeatureFlagResetter::resetFeatureFlags();
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'get indexation endpoint' => ['GET', '/search-indexation?allShops=1'];
        yield 'indexation endpoint' => ['POST', '/search-indexation?allShops=1'];
    }

    public function testUnknownShopGroup(): void
    {
        $context = '?shopGroupId=' . self::NON_EXISTENT_SHOP_GROUP_ID;
        $this->getItem('/search-indexation' . $context, ['search_read'], Response::HTTP_NOT_FOUND);
        $this->createItem('/search-indexation' . $context, ['full' => false], ['search_write'], Response::HTTP_NOT_FOUND);
    }

    public function testListOfShopsIsRefused(): void
    {
        // The indexation and its count only run on one shop, one shop group or all shops
        $context = '?shopIds=' . self::DEFAULT_SHOP_ID . ',' . self::$secondShopId;
        $this->getItem('/search-indexation' . $context, ['search_read'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->createItem('/search-indexation' . $context, ['full' => false], ['search_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
