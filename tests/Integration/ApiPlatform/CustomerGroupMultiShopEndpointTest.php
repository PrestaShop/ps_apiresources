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

use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotDeleteGroupException;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagManager;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagSettings;
use PrestaShop\PrestaShop\Core\Multistore\MultistoreConfig;
use Symfony\Component\HttpFoundation\Response;
use Tests\Resources\DatabaseDump;
use Tests\Resources\Resetter\ConfigurationResetter;
use Tests\Resources\Resetter\FeatureFlagResetter;
use Tests\Resources\Resetter\LanguageResetter;
use Tests\Resources\Resetter\ShopResetter;

/**
 * The shops of a created customer group: the shops of the request context are only a default value for shopIds.
 */
class CustomerGroupMultiShopEndpointTest extends ApiTestCase
{
    protected const DEFAULT_SHOP_ID = 1;
    protected static int $secondShopId;

    public static function setUpBeforeClass(): void
    {
        if (self::isVersionUnder('9.2.0')) {
            static::markTestSkipped('The context default values require PrestaShop 9.2.0');

            return;
        }

        parent::setUpBeforeClass();
        LanguageResetter::resetLanguages();
        self::addLanguageByLocale('fr-FR');
        ShopResetter::resetShops();
        ConfigurationResetter::resetConfiguration();
        self::restoreGroupTables();

        self::updateConfiguration(MultistoreConfig::FEATURE_STATUS, 1);
        self::updateConfiguration('PS_ADMIN_API_FORCE_DEBUG_SECURED', 0);
        self::$secondShopId = self::addShop('Second shop for customer group tests', self::DEFAULT_SHOP_ID);
        self::createApiClient(['customer_group_write', 'customer_group_read']);

        $featureFlagManager = self::getContainer()->get(FeatureFlagManager::class);
        $featureFlagManager->enable(FeatureFlagSettings::FEATURE_FLAG_ADMIN_API_MULTISTORE);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        LanguageResetter::resetLanguages();
        ShopResetter::resetShops();
        ConfigurationResetter::resetConfiguration();
        FeatureFlagResetter::resetFeatureFlags();
        self::restoreGroupTables();
    }

    protected static function restoreGroupTables(): void
    {
        DatabaseDump::restoreTables(['group', 'group_lang', 'group_reduction', 'group_shop', 'category_group']);
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'create endpoint' => ['POST', '/customers/groups'];
        yield 'delete endpoint' => ['DELETE', '/customers/groups/1'];
    }

    public function testDeleteDefaultGroupOfAnotherShop(): void
    {
        $defaultShopContext = ['extra' => ['parameters' => ['shopId' => self::DEFAULT_SHOP_ID]]];
        $postData = $this->getPayload() + ['shopIds' => [self::DEFAULT_SHOP_ID, self::$secondShopId]];
        $customerGroup = $this->createItem('/customers/groups', $postData, ['customer_group_write'], Response::HTTP_CREATED, $defaultShopContext);
        $customerGroupId = $customerGroup['customerGroupId'];
        $expectedCustomerGroup = ['customerGroupId' => $customerGroupId] + $postData;
        $this->assertEquals($expectedCustomerGroup, $customerGroup);
        // No endpoint sets the default groups of a shop
        self::updateConfiguration('PS_CUSTOMER_GROUP', $customerGroupId, ShopConstraint::shop(self::$secondShopId));

        if (!defined(CannotDeleteGroupException::class . '::GROUP_USED_AS_DEFAULT')) {
            // On the cores without this error code, only the default groups of the context shop are checked: the group
            // is deleted and the second shop is left with a default group that no longer exists
            $this->deleteItem('/customers/groups/' . $customerGroupId, ['customer_group_write'], Response::HTTP_NO_CONTENT, $defaultShopContext);
            $this->getItem('/customers/groups/' . $customerGroupId, ['customer_group_read'], Response::HTTP_NOT_FOUND, $defaultShopContext);

            return;
        }

        $this->deleteItem('/customers/groups/' . $customerGroupId, ['customer_group_write'], Response::HTTP_UNPROCESSABLE_ENTITY, $defaultShopContext);
        $this->assertEquals(
            $expectedCustomerGroup,
            $this->getItem('/customers/groups/' . $customerGroupId, ['customer_group_read'], Response::HTTP_OK, $defaultShopContext)
        );
    }

    public function testShopIdsDefaultToTheContextShops(): void
    {
        $customerGroup = $this->createItem('/customers/groups', $this->getPayload(), ['customer_group_write'], Response::HTTP_CREATED, [
            'extra' => [
                'parameters' => [
                    'shopId' => self::$secondShopId,
                ],
            ],
        ]);

        $this->assertSame([self::$secondShopId], $customerGroup['shopIds']);
    }

    public function testShopIdsOfThePayloadAreKept(): void
    {
        $customerGroup = $this->createItem('/customers/groups', $this->getPayload() + [
            'shopIds' => [self::DEFAULT_SHOP_ID, self::$secondShopId],
        ], ['customer_group_write'], Response::HTTP_CREATED, [
            'extra' => [
                'parameters' => [
                    'shopId' => self::DEFAULT_SHOP_ID,
                ],
            ],
        ]);

        $this->assertSame([self::DEFAULT_SHOP_ID, self::$secondShopId], $customerGroup['shopIds']);
    }

    protected function getPayload(): array
    {
        return [
            'names' => [
                'en-US' => 'multishop group',
                'fr-FR' => 'groupe multiboutique',
            ],
            'reductionPercent' => 5,
            'displayPriceTaxExcluded' => false,
            'showPrice' => true,
        ];
    }
}
