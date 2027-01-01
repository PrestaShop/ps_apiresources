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

use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductType;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagSettings;
use PrestaShop\PrestaShop\Core\Multistore\MultistoreConfig;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\Resources\Resetter\ConfigurationResetter;
use Tests\Resources\Resetter\FeatureFlagResetter;
use Tests\Resources\Resetter\ProductResetter;
use Tests\Resources\Resetter\ShopResetter;

class ProductMultiShopEndpointTest extends ApiTestCase
{
    protected const ROOT_CATEGORY_ID = 2;
    protected const ROOT_CATEGORY_NAME = 'Home';
    protected const DEFAULT_SHOP_GROUP_ID = 1;
    protected static int $secondShopGroupId;

    protected const DEFAULT_SHOP_ID = 1;
    protected static int $secondShopId;
    protected static int $thirdShopId;
    protected static int $fourthShopId;

    protected static array $defaultProductData = [
        'type' => ProductType::TYPE_STANDARD,
        'names' => [
            'en-US' => 'product name',
            'fr-FR' => 'nom produit',
        ],
        'descriptions' => [
            'en-US' => '',
            'fr-FR' => '',
        ],
        'shortDescriptions' => [
            'en-US' => '',
            'fr-FR' => '',
        ],
        'tags' => [],
        'priceTaxExcluded' => 0.0,
        'priceTaxIncluded' => 0.0,
        'ecotaxTaxExcluded' => 0.0,
        'ecotaxTaxIncluded' => 0.0,
        'taxRulesGroupId' => 9,
        'onSale' => false,
        'wholesalePrice' => 0.0,
        'unitPriceTaxExcluded' => 0.0,
        'unitPriceTaxIncluded' => 0.0,
        'unity' => '',
        'unitPriceRatio' => 0.0,
        'visibility' => 'both',
        'availableForOrder' => true,
        'onlineOnly' => false,
        'showPrice' => true,
        'condition' => 'new',
        'showCondition' => false,
        'manufacturerId' => 0,
        'isbn' => '',
        'upc' => '',
        'gtin' => '',
        'mpn' => '',
        'reference' => '',
        'width' => 0.0,
        'height' => 0.0,
        'depth' => 0.0,
        'weight' => 0.0,
        'additionalShippingCost' => 0.0,
        'carrierReferenceIds' => [],
        'deliveryTimeNoteType' => 1,
        'deliveryTimeInStockNotes' => [
            'en-US' => '',
            'fr-FR' => '',
        ],
        'deliveryTimeOutOfStockNotes' => [
            'en-US' => '',
            'fr-FR' => '',
        ],
        'metaTitles' => [
            'en-US' => '',
            'fr-FR' => '',
        ],
        'metaDescriptions' => [
            'en-US' => '',
            'fr-FR' => '',
        ],
        'linkRewrites' => [
            'en-US' => 'product-name',
            'fr-FR' => 'nom-produit',
        ],
        'redirectOption' => [
            'redirectType' => 'default',
            'redirectTargetId' => 0,
        ],
        'packStockType' => 3,
        'outOfStockType' => 2,
        'quantity' => 0,
        'minimalQuantity' => 1,
        'lowStockThreshold' => 0,
        'lowStockAlertEnabled' => false,
        'availableNowLabels' => [
            'en-US' => '',
            'fr-FR' => '',
        ],
        'location' => '',
        'availableLaterLabels' => [
            'en-US' => '',
            'fr-FR' => '',
        ],
        'coverThumbnailUrl' => 'http://myshop.com/img/p/en-default-cart_default.jpg',
        'enabled' => false,
        'shopIds' => [
            self::DEFAULT_SHOP_ID,
        ],
        'categories' => [
            [
                'categoryId' => self::ROOT_CATEGORY_ID,
                'name' => self::ROOT_CATEGORY_NAME,
                'displayName' => self::ROOT_CATEGORY_NAME,
            ],
        ],
        'defaultCategoryId' => self::ROOT_CATEGORY_ID,
    ];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        ProductResetter::resetProducts();
        ShopResetter::resetShops();
        ConfigurationResetter::resetConfiguration();

        self::updateConfiguration(MultistoreConfig::FEATURE_STATUS, 1);
        // Disable secure protection for the tests (the configuration reset forced the default config back)
        self::updateConfiguration('PS_ADMIN_API_FORCE_DEBUG_SECURED', 0);
        self::$secondShopGroupId = self::addShopGroup('Second group');
        self::$secondShopId = self::addShop('Second shop', self::DEFAULT_SHOP_GROUP_ID);
        self::$thirdShopId = self::addShop('Third shop', self::$secondShopGroupId);
        self::$fourthShopId = self::addShop('Fourth shop', self::$secondShopGroupId);
        self::createApiClient(['product_write', 'product_read']);

        $featureFlagManager = self::getContainer()->get('PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagManager');
        $featureFlagManager->enable(FeatureFlagSettings::FEATURE_FLAG_ADMIN_API_MULTISTORE);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        ProductResetter::resetProducts();
        ShopResetter::resetShops();
        ConfigurationResetter::resetConfiguration();
        FeatureFlagResetter::resetFeatureFlags();
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'get endpoint' => [
            'GET',
            '/products/1',
        ];
    }

    public function testShopContextIsRequired(): void
    {
        $errorResponse = $this->createItem('/products', [
            'type' => ProductType::TYPE_STANDARD,
            'names' => [
                'en-US' => 'product name',
                'fr-FR' => 'nom produit',
            ],
        ], ['product_write'], Response::HTTP_BAD_REQUEST);
        $this->assertEquals('Multi shop is enabled, you must specify a shop context', $errorResponse);
    }

    public function testCreateProductForFirstShop(): int
    {
        $product = $this->createItem('/products', [
            'type' => ProductType::TYPE_STANDARD,
            'names' => [
                'en-US' => 'product name',
                'fr-FR' => 'nom produit',
            ],
        ], ['product_write'], Response::HTTP_CREATED, [
            'extra' => [
                'parameters' => [
                    'shopId' => self::DEFAULT_SHOP_ID,
                ],
            ],
        ]);
        $this->assertArrayHasKey('productId', $product);
        $productId = $product['productId'];
        $this->assertProductData($productId, self::$defaultProductData, $product);

        return $productId;
    }

    /**
     * @depends testCreateProductForFirstShop
     *
     * @param int $productId
     *
     * @return int
     */
    public function testGetProductForFirstShopIsSuccessful(int $productId): int
    {
        $product = $this->getItem('/products/' . $productId, ['product_read'], Response::HTTP_OK, [
            'extra' => [
                'parameters' => [
                    'shopId' => self::DEFAULT_SHOP_ID,
                ],
            ],
        ]);
        $this->assertProductData($productId, self::$defaultProductData, $product);

        return $productId;
    }

    /**
     * @depends testGetProductForFirstShopIsSuccessful
     *
     * @param int $productId
     *
     * @return int
     */
    public function testGetProductForSecondShopIsFailing(int $productId): int
    {
        $errorResponse = $this->getItem('/products/' . $productId, ['product_read'], Response::HTTP_NOT_FOUND, [
            'extra' => [
                'parameters' => [
                    'shopId' => self::$secondShopId,
                ],
            ],
        ]);
        $this->assertEquals(sprintf(
            'Could not find association between Product %d and Shop %d',
            $productId,
            self::$secondShopId
        ), $errorResponse['detail']);

        return $productId;
    }

    /**
     * @depends testGetProductForSecondShopIsFailing
     *
     * @param int $productId
     *
     * @return int
     */
    public function testAssociateProductToShops(int $productId): int
    {
        $allShopIds = [
            self::DEFAULT_SHOP_ID,
            self::$secondShopId,
            self::$thirdShopId,
            self::$fourthShopId,
        ];
        $updatedProduct = $this->partialUpdateItem('/products/' . $productId . '/shops', [
            'sourceShopId' => self::DEFAULT_SHOP_ID,
            'associatedShopIds' => $allShopIds,
        ], ['product_write'], Response::HTTP_OK, [
            'extra' => [
                'parameters' => [
                    'shopId' => self::DEFAULT_SHOP_ID,
                ],
            ],
        ]);
        $this->assertEquals($productId, $updatedProduct['productId']);
        $this->assertEquals($allShopIds, $updatedProduct['shopIds']);

        return $productId;
    }

    /**
     * @depends testAssociateProductToShops
     *
     * @param int $productId
     *
     * @return int
     */
    public function testUpdateProductForShops(int $productId): int
    {
        $bearerToken = $this->getBearerToken(['product_write']);
        // Modify name for all shops
        $this->partialUpdateItem('/products/' . $productId, [
            'names' => [
                'en-US' => 'global product name',
            ],
        ], ['product_write'], Response::HTTP_OK, [
            'extra' => [
                'parameters' => [
                    'allShops' => true,
                ],
            ],
        ]);

        // Check that all shops have been modified
        foreach ([self::DEFAULT_SHOP_ID, self::$secondShopId, self::$thirdShopId, self::$fourthShopId] as $shopId) {
            $product = $this->getProduct($productId, $shopId);
            $this->assertEquals('global product name', $product['names']['en-US']);
        }

        // Modify names for second group shop
        $this->partialUpdateItem('/products/' . $productId, [
            'names' => [
                'en-US' => 'second group product name',
            ],
        ], ['product_write'], Response::HTTP_OK, [
            'extra' => [
                'parameters' => [
                    'shopGroupId' => self::$secondShopGroupId,
                ],
            ],
        ]);

        // Modify names for first shop
        $this->partialUpdateItem('/products/' . $productId, [
            'names' => [
                'en-US' => 'first shop product name',
            ],
        ], ['product_write'], Response::HTTP_OK, [
            'extra' => [
                'parameters' => [
                    'shopId' => self::DEFAULT_SHOP_ID,
                ],
            ],
        ]);

        // Modify names for shop2 and shop4
        $this->partialUpdateItem('/products/' . $productId, [
            'names' => [
                'en-US' => 'even shops product name',
            ],
        ], ['product_write'], Response::HTTP_OK, [
            'extra' => [
                'parameters' => [
                    'shopIds' => [self::$secondShopId, self::$fourthShopId],
                ],
            ],
        ]);

        // Now check each shop modified content
        $product = $this->getProduct($productId, self::DEFAULT_SHOP_ID);
        $this->assertEquals('first shop product name', $product['names']['en-US']);
        $product = $this->getProduct($productId, self::$secondShopId);
        $this->assertEquals('even shops product name', $product['names']['en-US']);
        $product = $this->getProduct($productId, self::$thirdShopId);
        $this->assertEquals('second group product name', $product['names']['en-US']);
        $product = $this->getProduct($productId, self::$fourthShopId);
        $this->assertEquals('even shops product name', $product['names']['en-US']);

        return $productId;
    }

    /**
     * @depends testUpdateProductForShops
     */
    public function testInvalidProductShops(int $productId): void
    {
        // Both the source shop and the associated shops are required
        $validationErrorsResponse = $this->partialUpdateItem('/products/' . $productId . '/shops', [
            'sourceShopId' => 0,
            'associatedShopIds' => [],
        ], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY, [
            'extra' => [
                'parameters' => [
                    'shopId' => self::DEFAULT_SHOP_ID,
                ],
            ],
        ]);
        $this->assertIsArray($validationErrorsResponse);
        $this->assertValidationErrors([
            [
                'propertyPath' => 'sourceShopId',
                'message' => 'This value should be positive.',
            ],
            [
                'propertyPath' => 'associatedShopIds',
                'message' => 'This value should not be blank.',
            ],
        ], $validationErrorsResponse);

        // The source shop must be part of the associated shops
        $this->partialUpdateItem('/products/' . $productId . '/shops', [
            'sourceShopId' => self::DEFAULT_SHOP_ID,
            'associatedShopIds' => [self::$secondShopId],
        ], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY, [
            'extra' => [
                'parameters' => [
                    'shopId' => self::DEFAULT_SHOP_ID,
                ],
            ],
        ]);
    }

    /**
     * @dataProvider provideUnsupportedShopContexts
     */
    public function testUnsupportedShopContext(string $uri, string $scope, string $shopContext, ?string $minVersion = null): void
    {
        if (null !== $minVersion) {
            $this->markTestSkippedByMinVersion($minVersion);
        }

        $this->getItem($uri . '?' . $shopContext, [$scope], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public static function provideUnsupportedShopContexts(): iterable
    {
        $shopGroup = 'shopGroupId=' . self::DEFAULT_SHOP_GROUP_ID;
        $shopCollection = 'shopIds=' . self::DEFAULT_SHOP_ID;
        $allShops = 'allShops=1';

        yield 'attribute groups, shop group' => ['/attributes/groups-with-attributes', 'attribute_group_read', $shopGroup];
        yield 'product attribute groups, shop group' => ['/products/1/attribute-groups', 'product_read', $shopGroup];
        yield 'combination, shop group' => ['/products/combinations/1', 'product_read', $shopGroup];

        foreach (['shop group' => $shopGroup, 'shop collection' => $shopCollection, 'all shops' => $allShops] as $name => $shopContext) {
            yield 'product images, ' . $name => ['/products/1/images', 'product_read', $shopContext];
            // The older cores throw a generic exception that cannot be mapped
            yield 'combinations, ' . $name => ['/products/1/combinations', 'product_read', $shopContext, '9.2.3'];
            yield 'combination ids, ' . $name => ['/products/1/combination-ids', 'product_read', $shopContext, '9.2.3'];
        }
    }

    public function testProductOutsideTheRequestedShop(): void
    {
        $product = $this->createItem('/products', [
            'type' => ProductType::TYPE_COMBINATIONS,
            'names' => [
                'en-US' => 'second shop product',
                'fr-FR' => 'produit de la deuxieme boutique',
            ],
        ], ['product_write'], Response::HTTP_CREATED, [
            'extra' => [
                'parameters' => [
                    'shopId' => self::$secondShopId,
                ],
            ],
        ]);

        foreach (['images', 'combinations'] as $subResource) {
            $uri = '/products/' . $product['productId'] . '/' . $subResource;
            $this->getItem($uri . '?shopId=' . self::$secondShopId, ['product_read']);
            $this->getItem($uri . '?shopId=' . self::DEFAULT_SHOP_ID, ['product_read'], Response::HTTP_NOT_FOUND);
        }
    }

    protected function getProduct(int $productId, int $shopId): array
    {
        return $this->getItem('/products/' . $productId, ['product_read'], Response::HTTP_OK, [
            'extra' => [
                'parameters' => [
                    'shopId' => $shopId,
                ],
            ],
        ]);
    }

    protected function assertProductData(int $productId, array $expectedData, array $productData): void
    {
        // Merge expected data with default one, this way no need to always specify all the fields
        $checkedData = $expectedData + ['productId' => $productId] + self::$defaultProductData;
        $this->assertNotFalse($productData);
        $this->assertArrayHasKey('productId', $productData);
        $this->assertEquals(
            $checkedData,
            $productData
        );
    }

    public function testInvalidIntegerLists(): void
    {
        // The requests are refused by the validation, before any command: the fixture product 1 is never modified
        $this->assertIntegerListRejected(Request::METHOD_PATCH, '/products/1/shops', 'associatedShopIds', ['product_write'], requestOptions: [
            'extra' => [
                'parameters' => [
                    'shopId' => self::DEFAULT_SHOP_ID,
                ],
            ],
        ]);
    }
}
