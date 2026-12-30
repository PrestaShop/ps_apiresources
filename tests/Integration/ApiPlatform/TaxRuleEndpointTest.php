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

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\Resources\DatabaseDump;

class TaxRuleEndpointTest extends ApiTestCase
{
    public static function setUpBeforeClass(): void
    {
        if (self::isVersionUnder('9.2.0')) {
            static::markTestSkipped('No tax rule endpoint exist before 9.2.0');

            return;
        }

        parent::setUpBeforeClass();
        self::createApiClient(['tax_rule_read', 'tax_rule_write', 'tax_write', 'tax_rules_group_write']);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        // Reset DB as it was before this test
        DatabaseDump::restoreTables(['tax', 'tax_lang', 'tax_rule', 'tax_rules_group', 'tax_rules_group_shop']);
    }

    public static function getProtectedEndpoints(): iterable
    {
        // Data providers are resolved when PHPUnit builds the test suite, before setUpBeforeClass
        // gets a chance to skip the class, and an empty provider is reported as an error. So the
        // endpoints are yielded unconditionally; on cores < 9.2.0 the whole class is skipped anyway
        // and these data sets are never executed.
        yield 'list endpoint' => [
            'GET',
            '/tax-rules',
        ];

        yield 'create endpoint' => [
            'POST',
            '/tax-rules',
        ];

        yield 'delete endpoint' => [
            'DELETE',
            '/tax-rules/1',
        ];

        yield 'bulk delete endpoint' => [
            'DELETE',
            '/tax-rules/bulk-delete',
        ];
    }

    public function testListTaxRules(): array
    {
        $fixtures = $this->createTaxRuleFixtures();

        // Filtered by group: works the same on every version, so also reveals whether the
        // extended columns (taxRulesGroupId, countryId, stateId, taxName) exist on this Core.
        $taxRules = $this->listItems('/tax-rules', ['tax_rule_read'], [
            'taxRulesGroupId' => $fixtures['taxRulesGroupId'],
        ]);
        $this->assertEquals(3, $taxRules['totalItems']);

        $hasExtendedColumns = $taxRules['items'][0]['taxRulesGroupId'] !== null;

        $this->assertEquals(
            [
                'taxRuleId' => $fixtures['taxRuleIds']['FR'],
                'taxRulesGroupId' => $hasExtendedColumns ? $fixtures['taxRulesGroupId'] : null,
                'countryId' => $hasExtendedColumns ? $fixtures['countryIds']['FR'] : null,
                'countryName' => 'France',
                'stateId' => $hasExtendedColumns ? 0 : null,
                'stateName' => '--',
                'zipcode' => '--',
                'behavior' => 0,
                'rate' => 10.0,
                'taxName' => $hasExtendedColumns ? 'API Test Tax' : null,
                'description' => 'API test rule FR',
            ],
            $taxRules['items'][0]
        );

        // Check the filters details are returned with the API field names
        $this->assertEquals([
            'taxRulesGroupId' => $fixtures['taxRulesGroupId'],
        ], $taxRules['filters']);

        // Unfiltered listing only works once the group filter is optional (9.2+); empty on older Core.
        $allTaxRules = $this->listItems('/tax-rules', ['tax_rule_read']);
        if ($hasExtendedColumns) {
            $this->assertGreaterThanOrEqual(3, $allTaxRules['totalItems']);
        } else {
            $this->assertEquals(0, $allTaxRules['totalItems']);
        }

        $fixtures['hasExtendedColumns'] = $hasExtendedColumns;

        return $fixtures;
    }

    /**
     * @depends testListTaxRules
     */
    public function testFilterTaxRules(array $fixtures): array
    {
        // The grid query has no filtering mechanism at all before 9.2 (only the mandatory group filter
        // exists), so none of these filters are recognized on older Core: they're silently ignored
        if ($fixtures['hasExtendedColumns']) {
            // Filter by behavior inside the fixtures group
            $taxRules = $this->listItems('/tax-rules', ['tax_rule_read'], [
                'taxRulesGroupId' => $fixtures['taxRulesGroupId'],
                'behavior' => 1,
            ]);
            $this->assertEquals(1, $taxRules['totalItems']);
            $this->assertEquals($fixtures['taxRuleIds']['IT'], $taxRules['items'][0]['taxRuleId']);
            $this->assertEquals('Italy', $taxRules['items'][0]['countryName']);

            // Filter by country name (partial match)
            $taxRules = $this->listItems('/tax-rules', ['tax_rule_read'], [
                'taxRulesGroupId' => $fixtures['taxRulesGroupId'],
                'countryName' => 'Germ',
            ]);
            $this->assertEquals(1, $taxRules['totalItems']);
            $this->assertEquals($fixtures['taxRuleIds']['DE'], $taxRules['items'][0]['taxRuleId']);

            // Filter by country id (exact match)
            $taxRules = $this->listItems('/tax-rules', ['tax_rule_read'], [
                'taxRulesGroupId' => $fixtures['taxRulesGroupId'],
                'countryId' => $fixtures['countryIds']['IT'],
            ]);
            $this->assertEquals(1, $taxRules['totalItems']);
            $this->assertEquals($fixtures['taxRuleIds']['IT'], $taxRules['items'][0]['taxRuleId']);
            $this->assertEquals($fixtures['countryIds']['IT'], $taxRules['items'][0]['countryId']);
        }

        // Matches all fixture rules either way, since they share the same tax
        $taxRules = $this->listItems('/tax-rules', ['tax_rule_read'], [
            'taxRulesGroupId' => $fixtures['taxRulesGroupId'],
            'taxName' => 'API Test Tax',
        ]);
        $this->assertEquals(3, $taxRules['totalItems']);

        return $fixtures;
    }

    /**
     * @depends testFilterTaxRules
     */
    public function testListTaxRulesPagination(array $fixtures): array
    {
        $firstPage = $this->listItems('/tax-rules?limit=2', ['tax_rule_read'], [
            'taxRulesGroupId' => $fixtures['taxRulesGroupId'],
        ]);
        $this->assertEquals(3, $firstPage['totalItems']);
        $this->assertCount(2, $firstPage['items']);
        $this->assertEquals(2, $firstPage['limit']);

        $secondPage = $this->listItems('/tax-rules?limit=2&offset=2', ['tax_rule_read'], [
            'taxRulesGroupId' => $fixtures['taxRulesGroupId'],
        ]);
        $this->assertEquals(3, $secondPage['totalItems']);
        $this->assertCount(1, $secondPage['items']);

        $firstPageIds = array_column($firstPage['items'], 'taxRuleId');
        $secondPageIds = array_column($secondPage['items'], 'taxRuleId');
        $this->assertEmpty(array_intersect($firstPageIds, $secondPageIds));

        return $fixtures;
    }

    public function testListTaxRuleWithoutTax(): void
    {
        // A tax rule with id_tax = 0 has no associated tax: rate and taxName must be null, not a 500 error
        $taxRulesGroup = $this->createItem('/tax-rules-groups', [
            'name' => 'API Test No Tax Group',
            'enabled' => true,
            'shopIds' => [1],
        ], ['tax_rules_group_write']);
        $taxRulesGroupId = $taxRulesGroup['taxRulesGroupId'];

        $countryId = (int) \Country::getByIso('FR');
        $this->assertGreaterThan(0, $countryId);
        $noTaxRuleId = $this->createTaxRuleFixture($taxRulesGroupId, $countryId, 0, 0, 'API test rule no tax');

        $taxRules = $this->listItems('/tax-rules', ['tax_rule_read'], [
            'taxRulesGroupId' => $taxRulesGroupId,
        ]);

        $this->assertEquals(1, $taxRules['totalItems']);
        $noTaxItem = $taxRules['items'][0];
        $this->assertEquals($noTaxRuleId, $noTaxItem['taxRuleId']);
        $this->assertNull($noTaxItem['rate'] ?? null, 'rate must be null or absent when no tax is associated');
        $this->assertNull($noTaxItem['taxName'] ?? null, 'taxName must be null or absent when no tax is associated');
    }

    /**
     * @depends testListTaxRulesPagination
     */
    public function testSortTaxRules(array $fixtures): void
    {
        // Sort by ID in descending order, the last created rule comes first
        $taxRules = $this->listItems('/tax-rules?orderBy=taxRuleId&sortOrder=desc', ['tax_rule_read'], [
            'taxRulesGroupId' => $fixtures['taxRulesGroupId'],
        ]);
        $this->assertEquals('taxRuleId', $taxRules['orderBy']);
        $this->assertEquals($fixtures['taxRuleIds']['DE'], $taxRules['items'][0]['taxRuleId']);

        // Sort by country name in ascending order: France, Germany, Italy
        $taxRules = $this->listItems('/tax-rules?orderBy=countryName&sortOrder=asc', ['tax_rule_read'], [
            'taxRulesGroupId' => $fixtures['taxRulesGroupId'],
        ]);
        $this->assertEquals('countryName', $taxRules['orderBy']);
        $this->assertEquals(
            ['France', 'Germany', 'Italy'],
            array_column($taxRules['items'], 'countryName')
        );
    }

    /**
     * @return array{taxRuleId: int, taxRulesGroupId: int}
     */
    public function testAddTaxRule(): array
    {
        $taxRulesGroup = $this->createItem('/tax-rules-groups', [
            'name' => 'API Test Add/Delete Tax Rule Group',
            'enabled' => true,
            'shopIds' => [1],
        ], ['tax_rules_group_write']);
        $taxRulesGroupId = $taxRulesGroup['taxRulesGroupId'];

        $tax = $this->createItem('/taxes', [
            'names' => ['en-US' => 'API Test Add Tax', 'fr-FR' => 'API Test Add Tax'],
            'enabled' => true,
            'rate' => 15.0,
        ], ['tax_write']);
        $taxId = $tax['taxId'];

        $countryId = (int) \Country::getByIso('ES');
        $this->assertGreaterThan(0, $countryId);

        $taxRule = $this->createItem('/tax-rules', [
            'taxRulesGroupId' => $taxRulesGroupId,
            'countryId' => $countryId,
            'taxId' => $taxId,
            'behavior' => 1,
            'description' => 'API test add tax rule',
        ], ['tax_rule_write']);
        $this->assertArrayHasKey('taxRuleId', $taxRule);
        $taxRuleId = $taxRule['taxRuleId'];
        $this->assertNotNull($taxRuleId);

        $taxRules = $this->listItems('/tax-rules', ['tax_rule_read'], [
            'taxRulesGroupId' => $taxRulesGroupId,
        ]);
        $this->assertEquals(1, $taxRules['totalItems']);
        $this->assertEquals(
            [
                'taxRuleId' => $taxRuleId,
                'taxRulesGroupId' => $taxRulesGroupId,
                'countryId' => $countryId,
                'countryName' => 'Spain',
                'stateId' => 0,
                'stateName' => '--',
                'zipcode' => '--',
                'behavior' => 1,
                'rate' => 15.0,
                'taxName' => 'API Test Add Tax',
                'description' => 'API test add tax rule',
            ],
            $taxRules['items'][0]
        );

        return ['taxRuleId' => $taxRuleId, 'taxRulesGroupId' => $taxRulesGroupId];
    }

    /**
     * @depends testAddTaxRule
     *
     * @param array{taxRuleId: int, taxRulesGroupId: int} $fixtures
     */
    public function testDeleteTaxRule(array $fixtures): void
    {
        $this->deleteItem('/tax-rules/' . $fixtures['taxRuleId'], ['tax_rule_write']);

        $taxRules = $this->listItems('/tax-rules', ['tax_rule_read'], [
            'taxRulesGroupId' => $fixtures['taxRulesGroupId'],
        ]);
        $this->assertEquals(0, $taxRules['totalItems']);
    }

    public function testBulkDeleteTaxRules(): void
    {
        // A dedicated group with three rules, so the remaining set is known
        $fixtures = $this->createTaxRuleFixtures();

        $this->assertNull($this->bulkDeleteItems(
            '/tax-rules/bulk-delete',
            [
                'taxRulesGroupId' => $fixtures['taxRulesGroupId'],
                'taxRuleIds' => [$fixtures['taxRuleIds']['FR'], $fixtures['taxRuleIds']['IT']],
            ],
            ['tax_rule_write'],
            Response::HTTP_NO_CONTENT
        ));

        $this->assertEquals(
            $this->expectedTaxRuleListOfGroup($fixtures, [
                $this->expectedTaxRuleListItem($fixtures, 'DE', 'Germany', 2, 'API test rule DE'),
            ]),
            $this->listTaxRulesOfGroup($fixtures['taxRulesGroupId'])
        );
    }

    public function testBulkDeleteTaxRulesWithUnknownTaxRule(): void
    {
        $fixtures = $this->createTaxRuleFixtures();

        // The core handler deletes the known tax rules, then refuses the request as a whole
        $this->bulkDeleteItems(
            '/tax-rules/bulk-delete',
            [
                'taxRulesGroupId' => $fixtures['taxRulesGroupId'],
                'taxRuleIds' => [$fixtures['taxRuleIds']['FR'], 999999],
            ],
            ['tax_rule_write'],
            Response::HTTP_UNPROCESSABLE_ENTITY
        );

        $this->assertEquals(
            $this->expectedTaxRuleListOfGroup($fixtures, [
                $this->expectedTaxRuleListItem($fixtures, 'IT', 'Italy', 1, 'API test rule IT'),
                $this->expectedTaxRuleListItem($fixtures, 'DE', 'Germany', 2, 'API test rule DE'),
            ]),
            $this->listTaxRulesOfGroup($fixtures['taxRulesGroupId'])
        );
    }

    public function testBulkDeleteTaxRulesWithUnknownGroup(): void
    {
        $fixtures = $this->createTaxRuleFixtures();

        // An unknown group is refused before any tax rule is deleted
        $this->bulkDeleteItems(
            '/tax-rules/bulk-delete',
            ['taxRulesGroupId' => 999999, 'taxRuleIds' => [$fixtures['taxRuleIds']['FR']]],
            ['tax_rule_write'],
            Response::HTTP_NOT_FOUND
        );

        $this->assertEquals(
            $this->expectedTaxRuleListOfGroup($fixtures, [
                $this->expectedTaxRuleListItem($fixtures, 'FR', 'France', 0, 'API test rule FR'),
                $this->expectedTaxRuleListItem($fixtures, 'IT', 'Italy', 1, 'API test rule IT'),
                $this->expectedTaxRuleListItem($fixtures, 'DE', 'Germany', 2, 'API test rule DE'),
            ]),
            $this->listTaxRulesOfGroup($fixtures['taxRulesGroupId'])
        );
    }

    public function testInvalidBulkDeleteTaxRules(): void
    {
        // The payload is validated before anything runs
        $response = $this->bulkDeleteItems(
            '/tax-rules/bulk-delete',
            ['taxRulesGroupId' => 1, 'taxRuleIds' => [0, '3abc', null]],
            ['tax_rule_write'],
            Response::HTTP_UNPROCESSABLE_ENTITY
        );
        $this->assertIsArray($response);
        $this->assertValidationErrors([
            ['propertyPath' => 'taxRuleIds[0]', 'message' => 'This value should be positive.'],
            ['propertyPath' => 'taxRuleIds[1]', 'message' => 'This value should be of type integer.'],
            ['propertyPath' => 'taxRuleIds[2]', 'message' => 'This value should not be null.'],
        ], $response);

        $response = $this->bulkDeleteItems(
            '/tax-rules/bulk-delete',
            ['taxRulesGroupId' => 0, 'taxRuleIds' => []],
            ['tax_rule_write'],
            Response::HTTP_UNPROCESSABLE_ENTITY
        );
        $this->assertIsArray($response);
        $this->assertValidationErrors([
            ['propertyPath' => 'taxRulesGroupId', 'message' => 'This value should be positive.'],
            ['propertyPath' => 'taxRuleIds', 'message' => 'This value should not be blank.'],
        ], $response);
    }

    public function testInvalidTaxRule(): void
    {
        // countryId = 0 is Core's "all active countries" fan-out sentinel: rejected here since this
        // endpoint always creates exactly one tax rule per call
        $validationErrorsResponse = $this->createItem('/tax-rules', [
            'taxRulesGroupId' => 1,
            'countryId' => 0,
            'taxId' => 1,
        ], ['tax_rule_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertIsArray($validationErrorsResponse);
        $this->assertValidationErrors([
            [
                'propertyPath' => 'countryId',
                'message' => 'This value should be greater than 0.',
            ],
        ], $validationErrorsResponse);

        // behavior must be 0 (this tax only), 1 (combine) or 2 (one after another)
        $validationErrorsResponse = $this->createItem('/tax-rules', [
            'taxRulesGroupId' => 1,
            'countryId' => 1,
            'taxId' => 1,
            'behavior' => 5,
        ], ['tax_rule_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertIsArray($validationErrorsResponse);
        $this->assertValidationErrors([
            [
                'propertyPath' => 'behavior',
                'message' => 'This value should be between 0 and 2.',
            ],
        ], $validationErrorsResponse);
    }

    /**
     * Creates a dedicated tax rules group containing three tax rules (France, Italy, Germany)
     * sharing the same tax, so the listing assertions rely on deterministic data.
     *
     * @return array{taxRulesGroupId: int, taxId: int, taxRuleIds: array<string, int>, countryIds: array<string, int>}
     */
    private function createTaxRuleFixtures(): array
    {
        $tax = $this->createItem('/taxes', [
            'names' => ['en-US' => 'API Test Tax', 'fr-FR' => 'API Test Tax'],
            'enabled' => true,
            'rate' => 10.0,
        ], ['tax_write']);
        $taxId = $tax['taxId'];

        $taxRulesGroup = $this->createItem('/tax-rules-groups', [
            'name' => 'API Test Tax Rules Group',
            'enabled' => true,
            'shopIds' => [1],
        ], ['tax_rules_group_write']);
        $taxRulesGroupId = $taxRulesGroup['taxRulesGroupId'];

        $taxRuleIds = [];
        $countryIds = [];
        $countriesData = [
            'FR' => ['behavior' => 0, 'description' => 'API test rule FR'],
            'IT' => ['behavior' => 1, 'description' => 'API test rule IT'],
            'DE' => ['behavior' => 2, 'description' => 'API test rule DE'],
        ];
        foreach ($countriesData as $isoCode => $countryData) {
            $countryId = (int) \Country::getByIso($isoCode);
            $this->assertGreaterThan(0, $countryId);
            $countryIds[$isoCode] = $countryId;
            $taxRuleIds[$isoCode] = $this->createTaxRuleFixture($taxRulesGroupId, $countryId, $taxId, $countryData['behavior'], $countryData['description']);
        }

        return [
            'taxRulesGroupId' => $taxRulesGroupId,
            'taxId' => $taxId,
            'taxRuleIds' => $taxRuleIds,
            'countryIds' => $countryIds,
        ];
    }

    /**
     * @return array<string, mixed> the whole list response, envelope included
     */
    private function listTaxRulesOfGroup(int $taxRulesGroupId): array
    {
        return $this->listItems('/tax-rules?orderBy=taxRuleId&sortOrder=asc', ['tax_rule_read'], [
            'taxRulesGroupId' => $taxRulesGroupId,
        ]);
    }

    /**
     * @param array{taxRulesGroupId: int, taxId: int, taxRuleIds: array<string, int>, countryIds: array<string, int>} $fixtures
     * @param array<int, array<string, mixed>> $items
     *
     * @return array<string, mixed>
     */
    private function expectedTaxRuleListOfGroup(array $fixtures, array $items): array
    {
        $expected = [
            'totalItems' => count($items),
            'orderBy' => 'taxRuleId',
            'sortOrder' => 'asc',
            'limit' => 50,
            'offset' => 0,
            'filters' => ['taxRulesGroupId' => $fixtures['taxRulesGroupId']],
            'items' => $items,
        ];
        if (self::isVersionUnder('9.2.2')) {
            // The first page has a null offset the serializer drops, PrestaShop 9.2.2 returns 0
            unset($expected['offset']);
        }

        return $expected;
    }

    /**
     * @param array{taxRulesGroupId: int, taxId: int, taxRuleIds: array<string, int>, countryIds: array<string, int>} $fixtures
     *
     * @return array<string, mixed>
     */
    private function expectedTaxRuleListItem(array $fixtures, string $isoCode, string $countryName, int $behavior, string $description): array
    {
        return [
            'taxRuleId' => $fixtures['taxRuleIds'][$isoCode],
            'taxRulesGroupId' => $fixtures['taxRulesGroupId'],
            'countryId' => $fixtures['countryIds'][$isoCode],
            'countryName' => $countryName,
            'stateId' => 0,
            'stateName' => '--',
            'zipcode' => '--',
            'behavior' => $behavior,
            'rate' => 10.0,
            'taxName' => 'API Test Tax',
            'description' => $description,
        ];
    }

    private function createTaxRuleFixture(int $taxRulesGroupId, int $countryId, int $taxId, int $behavior, string $description): int
    {
        $taxRule = $this->createItem('/tax-rules', [
            'taxRulesGroupId' => $taxRulesGroupId,
            'countryId' => $countryId,
            'taxId' => $taxId,
            'behavior' => $behavior,
            'description' => $description,
        ], ['tax_rule_write']);

        return $taxRule['taxRuleId'];
    }

    public function testInvalidIntegerLists(): void
    {
        $this->assertIntegerListRejected(Request::METHOD_POST, '/tax-rules', 'stateIds', ['tax_rule_write'], true);
    }
}
