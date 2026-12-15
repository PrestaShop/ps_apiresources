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

use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\ValueObject\PriorityList;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductType;
use PrestaShop\PrestaShop\Core\Domain\ValueObject\Reduction;
use Symfony\Component\HttpFoundation\Response;
use Tests\Resources\DatabaseDump;
use Tests\Resources\Resetter\ProductResetter;

class SpecificPriceEndpointTest extends ApiTestCase
{
    // Demo data of the test shop: customer John DOE, France, the Customer group
    private const CUSTOMER_ID = 1;
    private const COUNTRY_ID = 8;
    private const CURRENCY_ID = 1;
    private const GROUP_ID = 3;
    private const SHOP_ID = 1;

    // Specific price of the demo data on product 1: 20% off, no condition, no period (0000-00-00 in the database)
    private const DEMO_SPECIFIC_PRICE_ID = 1;

    // The customer group created for the names of the list in both languages
    private const GROUP_TABLES = ['group', 'group_lang', 'group_reduction', 'group_shop', 'category_group'];

    public static function setUpBeforeClass(): void
    {
        // Before the parent, which installs fr-FR: the demo groups keep a name in that language
        DatabaseDump::restoreTables(self::GROUP_TABLES);
        parent::setUpBeforeClass();
        // Restores the products and their specific prices and priorities
        ProductResetter::resetProducts();
        self::createApiClient(['product_read', 'product_write', 'customer_group_read', 'customer_group_write']);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        ProductResetter::resetProducts();
        DatabaseDump::restoreTables(self::GROUP_TABLES);
    }

    // The creation, an open period and null conditions on write require PrestaShop 9.2.3; the other operations exist on
    // every supported core
    private const CREATE_MIN_VERSION = '9.2.3';

    private const NULL_PERIOD_AND_CONDITIONS = [
        'dateTimeFrom' => null,
        'dateTimeTo' => null,
        'combinationId' => null,
        'shopId' => null,
        'currencyId' => null,
        'countryId' => null,
        'groupId' => null,
        'customerId' => null,
    ];

    public static function getProtectedEndpoints(): iterable
    {
        if (self::isVersionAtLeast(self::CREATE_MIN_VERSION)) {
            yield 'create endpoint' => ['POST', '/products/specific-prices'];
        }
        yield 'get endpoint' => ['GET', '/products/specific-prices/1'];
        yield 'update endpoint' => ['PATCH', '/products/specific-prices/1'];
        yield 'delete endpoint' => ['DELETE', '/products/specific-prices/1'];
        yield 'list endpoint' => ['GET', '/products/1/specific-prices'];
        yield 'set priorities endpoint' => ['PUT', '/products/1/specific-price-priorities'];
        yield 'reset priorities endpoint' => ['DELETE', '/products/1/specific-price-priorities'];
    }

    public function testAddSpecificPrice(): array
    {
        $this->markTestSkippedByMinVersion(self::CREATE_MIN_VERSION);
        $productId = $this->createTestProduct();
        $specificPrice = $this->createItem('/products/specific-prices', $this->getCreatePayload($productId), ['product_write']);
        $this->assertEquals($this->expectedSpecificPrice($specificPrice['specificPriceId'], $productId), $specificPrice);

        return [$productId, $specificPrice['specificPriceId']];
    }

    /**
     * @depends testAddSpecificPrice
     */
    public function testGetSpecificPrice(array $ids): array
    {
        [$productId, $specificPriceId] = $ids;
        $this->assertEquals(
            $this->expectedSpecificPrice($specificPriceId, $productId),
            $this->getItem('/products/specific-prices/' . $specificPriceId, ['product_read'])
        );

        return $ids;
    }

    /**
     * @depends testGetSpecificPrice
     */
    public function testEditSpecificPrice(array $ids): array
    {
        [$productId, $specificPriceId] = $ids;
        $patchData = [
            'reduction' => ['reductionType' => Reduction::TYPE_AMOUNT, 'reductionValue' => 5.5],
            'includesTax' => false,
            'fixedPrice' => 80,
            'fromQuantity' => 3,
            'dateTimeFrom' => '2026-02-01 00:00:00',
            'dateTimeTo' => '2026-11-30 23:59:59',
            // 0 removes the condition, null is read back
            'currencyId' => 0,
            'customerId' => 0,
        ];
        $expected = $this->expectedSpecificPrice($specificPriceId, $productId, array_replace($patchData, [
            'currencyId' => null,
            'customerId' => null,
            'customer' => null,
        ]));

        $updated = $this->partialUpdateItem('/products/specific-prices/' . $specificPriceId, $patchData, ['product_write']);
        $this->assertEquals($expected, $updated);
        // The persisted state matches the PATCH response
        $this->assertEquals($expected, $this->getItem('/products/specific-prices/' . $specificPriceId, ['product_read']));

        // A partial update with one field leaves the others untouched
        $expected = array_replace($expected, ['fromQuantity' => 4]);
        $updated = $this->partialUpdateItem('/products/specific-prices/' . $specificPriceId, ['fromQuantity' => 4], ['product_write']);
        $this->assertEquals($expected, $updated);
        $this->assertEquals($expected, $this->getItem('/products/specific-prices/' . $specificPriceId, ['product_read']));

        return $ids;
    }

    /**
     * @depends testEditSpecificPrice
     */
    public function testListSpecificPrices(array $ids): array
    {
        [$productId, $specificPriceId] = $ids;
        // A customer group with a name in each language: the names of the list are localized
        $group = $this->createItem('/customers/groups', [
            'names' => [
                'en-US' => 'Specific price group',
                'fr-FR' => 'Groupe de prix spécifique',
            ],
            'reductionPercent' => 0,
            'displayPriceTaxExcluded' => false,
            'showPrice' => true,
            'shopIds' => [self::SHOP_ID],
        ], ['customer_group_write']);
        $groupId = $group['customerGroupId'];
        $this->assertEquals($group, $this->getItem('/customers/groups/' . $groupId, ['customer_group_read']));
        $secondSpecificPrice = $this->createItem('/products/specific-prices', $this->getCreatePayload($productId, [
            'reduction' => ['reductionType' => Reduction::TYPE_PERCENTAGE, 'reductionValue' => 15],
            'fromQuantity' => 10,
            'shopId' => 0,
            'currencyId' => 0,
            'countryId' => 0,
            'groupId' => $groupId,
            'customerId' => 0,
        ]), ['product_write']);
        $this->assertEquals(
            $secondSpecificPrice,
            $this->getItem('/products/specific-prices/' . $secondSpecificPrice['specificPriceId'], ['product_read'])
        );

        $firstItem = [
            'productId' => $productId,
            'specificPriceId' => $specificPriceId,
            'reduction' => ['reductionType' => Reduction::TYPE_AMOUNT, 'reductionValue' => 5.5],
            'includesTax' => false,
            'fixedPrice' => 80,
            'fromQuantity' => 4,
            'dateTimeFrom' => '2026-02-01 00:00:00',
            'dateTimeTo' => '2026-11-30 23:59:59',
            'combinationName' => null,
            'shopName' => 'test_shop',
            'currencyName' => null,
            'currencyIsoCode' => null,
            'countryName' => 'France',
            'groupName' => 'Customer',
            'customerName' => null,
        ];
        $secondItem = [
            'productId' => $productId,
            'specificPriceId' => $secondSpecificPrice['specificPriceId'],
            'reduction' => ['reductionType' => Reduction::TYPE_PERCENTAGE, 'reductionValue' => 15],
            'includesTax' => true,
            'fixedPrice' => -1,
            'fromQuantity' => 10,
            'dateTimeFrom' => '2026-01-01 00:00:00',
            'dateTimeTo' => '2026-12-31 23:59:59',
            'combinationName' => null,
            'shopName' => null,
            'currencyName' => null,
            'currencyIsoCode' => null,
            'countryName' => null,
            'groupName' => 'Specific price group',
            'customerName' => null,
        ];

        $list = $this->listItems('/products/' . $productId . '/specific-prices', ['product_read']);
        $this->assertEquals($this->expectedList(2, [$firstItem, $secondItem]), $list);

        // The names of the conditions are in the language of the request
        $list = $this->listItems('/products/' . $productId . '/specific-prices?langId=' . \Language::getIdByLocale('fr-FR'), ['product_read']);
        $this->assertEquals($this->expectedList(2, [
            $firstItem,
            array_replace($secondItem, ['groupName' => 'Groupe de prix spécifique']),
        ]), $list);

        // Pagination
        $list = $this->listItems('/products/' . $productId . '/specific-prices?limit=1&offset=1', ['product_read']);
        $this->assertEquals($this->expectedList(2, [$secondItem], 1, 1), $list);

        // The shopIds filter keeps the specific prices restricted to these shops, 0 for the ones of every shop
        $list = $this->listItems('/products/' . $productId . '/specific-prices', ['product_read'], ['shopIds' => [self::SHOP_ID]]);
        $this->assertEquals($this->expectedList(1, [$firstItem], filters: ['shopIds' => [self::SHOP_ID]]), $list);
        $list = $this->listItems('/products/' . $productId . '/specific-prices', ['product_read'], ['shopIds' => [0]]);
        $this->assertEquals($this->expectedList(1, [$secondItem], filters: ['shopIds' => [0]]), $list);

        // The query does not check the product: an unknown product has no specific price
        $this->assertEquals($this->expectedList(0, []), $this->listItems('/products/999999/specific-prices', ['product_read']));

        return $ids;
    }

    /**
     * @depends testListSpecificPrices
     */
    public function testDeleteSpecificPrice(array $ids): void
    {
        [, $specificPriceId] = $ids;
        $this->assertNull($this->deleteItem('/products/specific-prices/' . $specificPriceId, ['product_write']));
        $this->getItem('/products/specific-prices/' . $specificPriceId, ['product_read'], Response::HTTP_NOT_FOUND);
    }

    public function testAddSpecificPriceWithDefaultValues(): void
    {
        $this->markTestSkippedByMinVersion(self::CREATE_MIN_VERSION);
        $productId = $this->createTestProduct();
        $payload = [
            'productId' => $productId,
            'reduction' => ['reductionType' => Reduction::TYPE_AMOUNT, 'reductionValue' => 2],
        ];

        $specificPrice = $this->createItem('/products/specific-prices', $payload, ['product_write']);
        // The defaults of the back office form: no period, every condition removed
        $expected = [
            'specificPriceId' => $specificPrice['specificPriceId'],
            'productId' => $productId,
            'reduction' => ['reductionType' => Reduction::TYPE_AMOUNT, 'reductionValue' => 2],
            'includesTax' => true,
            'fixedPrice' => -1,
            'fromQuantity' => 1,
            'dateTimeFrom' => null,
            'dateTimeTo' => null,
            'combinationId' => null,
            'shopId' => null,
            'currencyId' => null,
            'countryId' => null,
            'groupId' => null,
            'customerId' => null,
            'customer' => null,
        ];
        $this->assertEquals($expected, $specificPrice);
        $this->assertEquals($expected, $this->getItem('/products/specific-prices/' . $specificPrice['specificPriceId'], ['product_read']));
    }

    public function testSpecificPriceWithoutPeriod(): void
    {
        // A specific price created in the back office without period is read with null dates from PrestaShop 9.2.0,
        // older date normalizers turn 0000-00-00 00:00:00 into -0001-11-30 00:00:00
        $openDate = self::isVersionAtLeast('9.2.0') ? null : '-0001-11-30 00:00:00';
        $expected = [
            'specificPriceId' => self::DEMO_SPECIFIC_PRICE_ID,
            'productId' => 1,
            'reduction' => ['reductionType' => Reduction::TYPE_PERCENTAGE, 'reductionValue' => 20],
            'includesTax' => true,
            'fixedPrice' => -1,
            'fromQuantity' => 1,
            'dateTimeFrom' => $openDate,
            'dateTimeTo' => $openDate,
            'combinationId' => null,
            'shopId' => null,
            'currencyId' => null,
            'countryId' => null,
            'groupId' => null,
            'customerId' => null,
            'customer' => null,
        ];
        $this->assertEquals($expected, $this->getItem('/products/specific-prices/' . self::DEMO_SPECIFIC_PRICE_ID, ['product_read']));

        // A partial update keeps the open period
        $expected = array_replace($expected, ['fromQuantity' => 2]);
        $updated = $this->partialUpdateItem('/products/specific-prices/' . self::DEMO_SPECIFIC_PRICE_ID, ['fromQuantity' => 2], ['product_write']);
        $this->assertEquals($expected, $updated);
        $this->assertEquals($expected, $this->getItem('/products/specific-prices/' . self::DEMO_SPECIFIC_PRICE_ID, ['product_read']));
        // Writing an open period: testAddSpecificPriceWithoutPeriodNorCondition, testEditSpecificPriceWithNullPeriodAndConditions
    }

    public function testNotFoundSpecificPrice(): void
    {
        $this->getItem('/products/specific-prices/999999', ['product_read'], Response::HTTP_NOT_FOUND);
        $this->partialUpdateItem('/products/specific-prices/999999', ['fromQuantity' => 2], ['product_write'], Response::HTTP_NOT_FOUND);
        $this->deleteItem('/products/specific-prices/999999', ['product_write'], Response::HTTP_NOT_FOUND);
    }

    public function testInvalidSpecificPriceId(): void
    {
        // The id passes the \d+ requirement and is refused by the value object: a mapped exception, no field list
        $this->getItem('/products/specific-prices/0', ['product_read'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->partialUpdateItem('/products/specific-prices/0', ['fromQuantity' => 2], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->deleteItem('/products/specific-prices/0', ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->getItem('/products/0/specific-prices', ['product_read'], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testAddSpecificPriceWithInvalidData(): void
    {
        $this->markTestSkippedByMinVersion(self::CREATE_MIN_VERSION);
        // An empty JSON object (an empty data array sends no body): the other fields have a default value
        $response = $this->createItem('/products/specific-prices', null, ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY, ['json' => []]);
        $notNull = ['message' => 'This value should not be null.'];
        $this->assertValidationErrors([
            ['propertyPath' => 'productId'] + $notNull,
            ['propertyPath' => 'reduction'] + $notNull,
        ], $response);

        // Required on creation, nullable for the partial update
        $response = $this->createItem('/products/specific-prices', $this->getCreatePayload(1, ['reduction' => null]), ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'reduction'] + $notNull,
        ], $response);
    }

    public function testAddSpecificPriceWithWrongTypes(): void
    {
        $this->markTestSkippedByMinVersion(self::CREATE_MIN_VERSION);
        // The types of the payload are enforced: a decimal id is refused, not truncated
        $this->createItem('/products/specific-prices', $this->getCreatePayload(1, ['productId' => 1.9]), ['product_write'], Response::HTTP_BAD_REQUEST);
        $this->createItem('/products/specific-prices', $this->getCreatePayload(1, ['shopId' => 1.5]), ['product_write'], Response::HTTP_BAD_REQUEST);
        $this->createItem('/products/specific-prices', $this->getCreatePayload(1, ['fixedPrice' => true]), ['product_write'], Response::HTTP_BAD_REQUEST);
    }

    public function testAddSpecificPriceWithInvalidValues(): void
    {
        $this->markTestSkippedByMinVersion(self::CREATE_MIN_VERSION);
        $response = $this->createItem('/products/specific-prices', $this->getCreatePayload(1, [
            'productId' => 0,
            'reduction' => ['reductionType' => 'discount'],
            'fromQuantity' => 0,
            'combinationId' => -1,
            'shopId' => -1,
            'currencyId' => -1,
            'countryId' => -1,
            'groupId' => -1,
            'customerId' => -1,
        ]), ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $positiveOrZero = ['message' => 'This value should be either positive or zero.'];
        $this->assertValidationErrors([
            ['propertyPath' => 'productId', 'message' => 'This value should be positive.'],
            ['propertyPath' => 'reduction.reductionType', 'message' => 'The value you selected is not a valid choice.'],
            ['propertyPath' => 'reduction.reductionValue', 'message' => 'This value should not be null.'],
            ['propertyPath' => 'fromQuantity', 'message' => 'This value should be positive.'],
            ['propertyPath' => 'combinationId'] + $positiveOrZero,
            ['propertyPath' => 'shopId'] + $positiveOrZero,
            ['propertyPath' => 'currencyId'] + $positiveOrZero,
            ['propertyPath' => 'countryId'] + $positiveOrZero,
            ['propertyPath' => 'groupId'] + $positiveOrZero,
            ['propertyPath' => 'customerId'] + $positiveOrZero,
        ], $response);
    }

    public function testEditSpecificPriceWithInvalidValues(): void
    {
        $url = '/products/specific-prices/' . self::DEMO_SPECIFIC_PRICE_ID;
        // The two fields of the reduction are sent together
        $response = $this->partialUpdateItem($url, ['reduction' => ['reductionType' => Reduction::TYPE_AMOUNT]], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'reduction.reductionValue', 'message' => 'This value should not be null.'],
        ], $response);

        $response = $this->partialUpdateItem($url, ['fromQuantity' => 0, 'countryId' => -1], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'fromQuantity', 'message' => 'This value should be positive.'],
            ['propertyPath' => 'countryId', 'message' => 'This value should be either positive or zero.'],
        ], $response);
    }

    /**
     * @dataProvider notNullableOnWriteProvider
     */
    public function testAddSpecificPriceWithNullValue(string $field): void
    {
        $this->markTestSkippedByMinVersion(self::CREATE_MIN_VERSION);
        // The value cannot be denormalized: refused before the validation, no field list
        $this->createItem('/products/specific-prices', $this->getCreatePayload(1, [$field => null]), ['product_write'], self::getNullValueStatus($field));
    }

    /**
     * @dataProvider notNullableOnWriteProvider
     */
    public function testEditSpecificPriceWithNullValue(string $field): void
    {
        $this->partialUpdateItem('/products/specific-prices/' . self::DEMO_SPECIFIC_PRICE_ID, [$field => null], ['product_write'], self::getNullValueStatus($field));
    }

    private static function getNullValueStatus(string $field): int
    {
        // A null decimal answers 400 from PrestaShop 9.2.0, the decimal library raised an unmapped exception before
        if ('fixedPrice' === $field && self::isVersionUnder('9.2.0')) {
            return Response::HTTP_INTERNAL_SERVER_ERROR;
        }

        return Response::HTTP_BAD_REQUEST;
    }

    public static function notNullableOnWriteProvider(): iterable
    {
        yield 'includesTax' => ['includesTax'];
        yield 'fixedPrice' => ['fixedPrice'];
        yield 'fromQuantity' => ['fromQuantity'];
    }

    public function testAddSpecificPriceWithoutPeriodNorCondition(): void
    {
        $this->markTestSkippedByMinVersion(self::CREATE_MIN_VERSION);
        $productId = $this->createTestProduct();

        // Null for an open period and for every shop, currency, country, group and customer: read back as sent
        $specificPrice = $this->createItem('/products/specific-prices', $this->getCreatePayload($productId, self::NULL_PERIOD_AND_CONDITIONS), ['product_write']);
        $expected = $this->expectedSpecificPrice($specificPrice['specificPriceId'], $productId, self::NULL_PERIOD_AND_CONDITIONS + ['customer' => null]);
        $this->assertEquals($expected, $specificPrice);
        $this->assertEquals($expected, $this->getItem('/products/specific-prices/' . $specificPrice['specificPriceId'], ['product_read']));
    }

    public function testEditSpecificPriceWithNullPeriodAndConditions(): void
    {
        $this->markTestSkippedByMinVersion(self::CREATE_MIN_VERSION);
        $productId = $this->createTestProduct();
        $specificPrice = $this->createItem('/products/specific-prices', $this->getCreatePayload($productId), ['product_write']);
        $url = '/products/specific-prices/' . $specificPrice['specificPriceId'];

        // Null removes the period and the conditions
        $expected = $this->expectedSpecificPrice($specificPrice['specificPriceId'], $productId, self::NULL_PERIOD_AND_CONDITIONS + ['customer' => null]);
        $this->assertEquals($expected, $this->partialUpdateItem($url, self::NULL_PERIOD_AND_CONDITIONS, ['product_write']));
        $this->assertEquals($expected, $this->getItem($url, ['product_read']));
    }

    public function testEditSpecificPriceWithNullReduction(): void
    {
        $url = '/products/specific-prices/' . self::DEMO_SPECIFIC_PRICE_ID;
        $specificPrice = $this->getItem($url, ['product_read']);

        // A null reduction cannot be told from an absent one: from PrestaShop 9.1.0 the partial update leaves it
        // untouched, older cores pass null to the multi-parameter setter (400)
        if (self::isVersionUnder('9.1.0')) {
            $this->partialUpdateItem($url, ['reduction' => null], ['product_write'], Response::HTTP_BAD_REQUEST);
        } else {
            $this->assertEquals($specificPrice, $this->partialUpdateItem($url, ['reduction' => null], ['product_write']));
        }
        $this->assertEquals($specificPrice, $this->getItem($url, ['product_read']));
    }

    public function testAddSpecificPriceOfUnknownProduct(): void
    {
        $this->markTestSkippedByMinVersion(self::CREATE_MIN_VERSION);
        $this->createItem('/products/specific-prices', $this->getCreatePayload(999999), ['product_write'], Response::HTTP_NOT_FOUND);
    }

    /**
     * @dataProvider unknownConditionProvider
     */
    public function testAddSpecificPriceWithUnknownCondition(array $overrides): void
    {
        $this->markTestSkippedByMinVersion(self::CREATE_MIN_VERSION);
        $this->createItem('/products/specific-prices', $this->getCreatePayload(1, $overrides), ['product_write'], Response::HTTP_NOT_FOUND);
    }

    /**
     * @dataProvider unknownConditionProvider
     */
    public function testEditSpecificPriceWithUnknownCondition(array $overrides): void
    {
        $this->partialUpdateItem('/products/specific-prices/' . self::DEMO_SPECIFIC_PRICE_ID, $overrides, ['product_write'], Response::HTTP_NOT_FOUND);
    }

    public static function unknownConditionProvider(): iterable
    {
        yield 'combination' => [['combinationId' => 999999]];
        yield 'shop' => [['shopId' => 999999]];
        yield 'currency' => [['currencyId' => 999999]];
        yield 'country' => [['countryId' => 999999]];
        yield 'group' => [['groupId' => 999999]];
        yield 'customer' => [['customerId' => 999999]];
    }

    public function testAddSpecificPriceRefusedByTheCore(): void
    {
        $this->markTestSkippedByMinVersion(self::CREATE_MIN_VERSION);
        $productId = $this->createTestProduct();
        $payload = $this->getCreatePayload($productId);

        // Percentage above 100, refused by the Reduction value object
        $this->createItem('/products/specific-prices', array_replace($payload, [
            'reduction' => ['reductionType' => Reduction::TYPE_PERCENTAGE, 'reductionValue' => 150],
        ]), ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        // Inverted period
        $this->createItem('/products/specific-prices', array_replace($payload, [
            'dateTimeFrom' => '2026-12-31 23:59:59',
            'dateTimeTo' => '2026-01-01 00:00:00',
        ]), ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        // Neither reduction nor price: a fixed price of 0 without reduction (-1 keeps the initial price)
        $this->createItem('/products/specific-prices', array_replace($payload, [
            'reduction' => ['reductionType' => Reduction::TYPE_AMOUNT, 'reductionValue' => 0],
            'fixedPrice' => 0,
        ]), ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);

        // A specific price with the same conditions already exists
        $specificPrice = $this->createItem('/products/specific-prices', $payload, ['product_write']);
        $this->assertEquals($specificPrice, $this->getItem('/products/specific-prices/' . $specificPrice['specificPriceId'], ['product_read']));
        $this->createItem('/products/specific-prices', $payload, ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testSpecificPricePriorities(): void
    {
        $productId = $this->createTestProduct();
        $productUrl = '/products/' . $productId;
        $prioritiesUrl = $productUrl . '/specific-price-priorities';
        // The product uses the priorities of the shop: the field is omitted
        $product = $this->getItem($productUrl, ['product_read']);
        $this->assertArrayNotHasKey('specificPricePriorities', $product);

        $priorities = [
            PriorityList::PRIORITY_CURRENCY,
            PriorityList::PRIORITY_SHOP,
            PriorityList::PRIORITY_COUNTRY,
            PriorityList::PRIORITY_GROUP,
        ];
        $updated = $this->updateItem($prioritiesUrl, ['specificPricePriorities' => $priorities], ['product_write']);
        $this->assertEquals($product + ['specificPricePriorities' => $priorities], $updated);
        $this->assertEquals($updated, $this->getItem($productUrl, ['product_read']));

        // The list is replaced as a whole
        $updated = $this->updateItem($prioritiesUrl, ['specificPricePriorities' => [PriorityList::PRIORITY_GROUP]], ['product_write']);
        $this->assertEquals($product + ['specificPricePriorities' => [PriorityList::PRIORITY_GROUP]], $updated);
        $this->assertEquals($updated, $this->getItem($productUrl, ['product_read']));

        // Reset to the priorities of the shop: the product is read back from PrestaShop 9.2.2
        if (self::isVersionAtLeast('9.2.2')) {
            $this->assertEquals($product, $this->deleteItem($prioritiesUrl, ['product_write'], Response::HTTP_OK));
        } else {
            $this->assertNull($this->deleteItem($prioritiesUrl, ['product_write']));
        }
        $this->assertEquals($product, $this->getItem($productUrl, ['product_read']));
    }

    public function testSetSpecificPricePrioritiesWithInvalidValues(): void
    {
        $url = '/products/1/specific-price-priorities';
        $response = $this->updateItem($url, null, ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY, ['json' => []]);
        $this->assertValidationErrors([
            ['propertyPath' => 'specificPricePriorities', 'message' => 'This value should not be null.'],
        ], $response);

        $response = $this->updateItem($url, ['specificPricePriorities' => []], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'specificPricePriorities', 'message' => 'This collection should contain 1 element or more.'],
        ], $response);

        $response = $this->updateItem($url, ['specificPricePriorities' => ['id_product', PriorityList::PRIORITY_SHOP, PriorityList::PRIORITY_SHOP]], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'specificPricePriorities[0]', 'message' => 'The value you selected is not a valid choice.'],
            ['propertyPath' => 'specificPricePriorities', 'message' => 'This collection should contain only unique elements.'],
        ], $response);
    }

    public function testSpecificPricePrioritiesOfUnknownProduct(): void
    {
        $this->updateItem('/products/999999/specific-price-priorities', ['specificPricePriorities' => [PriorityList::PRIORITY_SHOP]], ['product_write'], Response::HTTP_NOT_FOUND);
        $this->updateItem('/products/0/specific-price-priorities', ['specificPricePriorities' => [PriorityList::PRIORITY_SHOP]], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        // The removal command does not check the product, the product read back does: 404 on every core (before
        // PrestaShop 9.2.2 the product is read back but not returned)
        $this->deleteItem('/products/999999/specific-price-priorities', ['product_write'], Response::HTTP_NOT_FOUND);
    }

    private function createTestProduct(): int
    {
        $product = $this->createItem('/products', [
            'type' => ProductType::TYPE_STANDARD,
            'names' => [
                'en-US' => 'Product with specific prices',
                'fr-FR' => 'Produit avec prix spécifiques',
            ],
        ], ['product_write']);
        $this->assertEquals($product, $this->getItem('/products/' . $product['productId'], ['product_read']));

        return $product['productId'];
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function getCreatePayload(int $productId, array $overrides = []): array
    {
        return array_replace([
            'productId' => $productId,
            'reduction' => ['reductionType' => Reduction::TYPE_PERCENTAGE, 'reductionValue' => 10.5],
            'includesTax' => true,
            'fixedPrice' => -1,
            'fromQuantity' => 1,
            'dateTimeFrom' => '2026-01-01 00:00:00',
            'dateTimeTo' => '2026-12-31 23:59:59',
            'combinationId' => 0,
            'shopId' => self::SHOP_ID,
            'currencyId' => self::CURRENCY_ID,
            'countryId' => self::COUNTRY_ID,
            'groupId' => self::GROUP_ID,
            'customerId' => self::CUSTOMER_ID,
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function expectedSpecificPrice(int $specificPriceId, int $productId, array $overrides = []): array
    {
        return array_replace(['specificPriceId' => $specificPriceId] + $this->getCreatePayload($productId, [
            // 0 removes the condition, it is read back as null
            'combinationId' => null,
            'customer' => [
                'firstName' => 'John',
                'lastName' => 'DOE',
                'email' => 'pub@prestashop.com',
            ],
        ]), $overrides);
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function expectedList(int $totalItems, array $items, ?int $limit = null, int $offset = 0, array $filters = []): array
    {
        $expected = [
            'totalItems' => $totalItems,
            // The query has a fixed order and no default filters class
            'orderBy' => null,
            'sortOrder' => 'asc',
            'limit' => $limit ?? 10,
            'offset' => $offset,
            'filters' => $filters,
            'items' => $items,
        ];
        // Before PrestaShop 9.2.2 the offset of the first page is null (kept, the null values are not skipped)
        if (0 === $offset && self::isVersionUnder('9.2.2')) {
            $expected['offset'] = null;
        }

        return $expected;
    }
}
