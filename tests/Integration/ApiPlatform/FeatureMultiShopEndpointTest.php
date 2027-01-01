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

class FeatureMultiShopEndpointTest extends ApiTestCase
{
    protected const DEFAULT_SHOP_GROUP_ID = 1;
    protected const DEFAULT_SHOP_ID = 1;
    protected static int $secondShopId;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        ShopResetter::resetShops();
        ConfigurationResetter::resetConfiguration();
        self::resetTables();

        self::updateConfiguration(MultistoreConfig::FEATURE_STATUS, 1);
        self::updateConfiguration('PS_ADMIN_API_FORCE_DEBUG_SECURED', 0);
        self::$secondShopId = self::addShop('Second shop for feature tests', self::DEFAULT_SHOP_GROUP_ID);
        self::createApiClient(['feature_write', 'feature_read']);

        $featureFlagManager = self::getContainer()->get(FeatureFlagManager::class);
        $featureFlagManager->enable(FeatureFlagSettings::FEATURE_FLAG_ADMIN_API_MULTISTORE);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        ShopResetter::resetShops();
        ConfigurationResetter::resetConfiguration();
        FeatureFlagResetter::resetFeatureFlags();
        self::resetTables();
    }

    protected static function resetTables(): void
    {
        DatabaseDump::restoreTables(['feature', 'feature_lang', 'feature_shop']);
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'patch endpoint' => ['PATCH', '/features/1'];
    }

    public function testUpdateShopIds(): void
    {
        // Before 9.1.5 the core reads the employee of the context to associate the shops, the API has none
        $this->markTestSkippedByMinVersion('9.1.5');

        $shopContext = ['extra' => ['parameters' => ['shopId' => self::DEFAULT_SHOP_ID]]];
        $postData = [
            'names' => [
                'en-US' => 'Multishop feature EN',
                'fr-FR' => 'Multishop feature FR',
            ],
            'shopIds' => [self::DEFAULT_SHOP_ID],
        ];
        $feature = $this->createItem('/features', $postData, ['feature_write'], Response::HTTP_CREATED, $shopContext);
        $featureId = $feature['featureId'];
        $this->assertEquals(['featureId' => $featureId] + $postData, $feature);

        $shopLists = [
            [self::DEFAULT_SHOP_ID, self::$secondShopId],
            [self::DEFAULT_SHOP_ID],
        ];
        foreach ($shopLists as $shopIds) {
            $expectedFeature = array_replace($feature, ['shopIds' => $shopIds]);
            $this->assertEquals(
                $expectedFeature,
                $this->partialUpdateItem('/features/' . $featureId, ['shopIds' => $shopIds], ['feature_write'], Response::HTTP_OK, $shopContext)
            );
            $this->assertEquals(
                $expectedFeature,
                $this->getItem('/features/' . $featureId, ['feature_read'], Response::HTTP_OK, $shopContext)
            );

            // An update without shopIds keeps the association
            $feature['names'] = [
                'en-US' => 'Renamed in ' . count($shopIds) . ' shops EN',
                'fr-FR' => 'Renamed in ' . count($shopIds) . ' shops FR',
            ];
            $expectedFeature = array_replace($feature, ['shopIds' => $shopIds]);
            $this->assertEquals(
                $expectedFeature,
                $this->partialUpdateItem('/features/' . $featureId, ['names' => $feature['names']], ['feature_write'], Response::HTTP_OK, $shopContext)
            );
            $this->assertEquals(
                $expectedFeature,
                $this->getItem('/features/' . $featureId, ['feature_read'], Response::HTTP_OK, $shopContext)
            );
        }
    }
}
