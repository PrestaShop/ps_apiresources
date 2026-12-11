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

class SearchIndexationEndpointTest extends ApiTestCase
{
    private const TABLES = ['product', 'product_shop', 'search_index', 'search_word'];

    public static function setUpBeforeClass(): void
    {
        // GetIndexedProductsCount only exists since PrestaShop 9.3.0, both operations declare minVersion 9.3.0
        if (self::isVersionUnder('9.3.0')) {
            static::markTestSkipped('The search indexation endpoints require PrestaShop 9.3.0.');

            return;
        }

        parent::setUpBeforeClass();
        DatabaseDump::restoreTables(self::TABLES);
        self::createApiClient(['search_read', 'search_write']);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        DatabaseDump::restoreTables(self::TABLES);
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'get endpoint' => [
            'GET',
            '/search-indexation',
        ];

        yield 'indexation endpoint' => [
            'POST',
            '/search-indexation',
        ];
    }

    public function testRebuildIndex(): int
    {
        $total = $this->countSearchableProducts();
        $this->assertGreaterThan(2, $total);
        $this->unindexProducts();

        $this->assertEquals(
            ['indexed' => 0, 'total' => $total],
            $this->getItem('/search-indexation', ['search_read'])
        );

        $response = $this->createItem('/search-indexation', ['full' => true], ['search_write'], Response::HTTP_OK);
        $this->assertEquals(['indexed' => $total, 'total' => $total], $response);
        $this->assertEquals($response, $this->getItem('/search-indexation', ['search_read']));
        $this->assertProductIndexed(1);

        return $total;
    }

    /**
     * @depends testRebuildIndex
     */
    public function testIndexMissingProducts(int $total): void
    {
        $this->unindexProducts([1, 2]);
        $this->assertEquals(
            ['indexed' => $total - 2, 'total' => $total],
            $this->getItem('/search-indexation', ['search_read'])
        );

        // Without body full defaults to false: only the products not indexed yet are indexed
        $response = $this->createItem('/search-indexation', [], ['search_write'], Response::HTTP_OK);
        $this->assertEquals(['indexed' => $total, 'total' => $total], $response);
        $this->assertProductIndexed(1);
        $this->assertProductIndexed(2);
    }

    /**
     * @depends testRebuildIndex
     */
    public function testIndexOneProduct(int $total): void
    {
        $this->unindexProducts([1, 2]);

        $response = $this->createItem('/search-indexation', ['full' => false, 'productId' => 1], ['search_write'], Response::HTTP_OK);
        $this->assertEquals(['indexed' => $total - 1, 'total' => $total], $response);
        $this->assertProductIndexed(1);

        // Leave the index complete for the next tests
        $this->createItem('/search-indexation', ['full' => false], ['search_write'], Response::HTTP_OK);
    }

    public function testIndexUnknownProduct(): void
    {
        $this->createItem('/search-indexation', ['productId' => 99999], ['search_write'], Response::HTTP_NOT_FOUND);
    }

    public function testInvalidIndexation(): void
    {
        foreach ([0, -1] as $productId) {
            $response = $this->createItem('/search-indexation', ['productId' => $productId], ['search_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
            $this->assertValidationErrors([
                [
                    'propertyPath' => 'productId',
                    'message' => 'This value should be positive.',
                ],
            ], $response);
        }

        $response = $this->createItem('/search-indexation', ['full' => null], ['search_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            [
                'propertyPath' => 'full',
                'message' => 'This value should not be null.',
            ],
        ], $response);
    }

    /**
     * Searchable products of the default shop: enabled and visible in search, as GetIndexedProductsCount counts them.
     */
    private function countSearchableProducts(): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product_shop` ps'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'product` p ON p.id_product = ps.id_product AND p.id_shop_default = ps.id_shop'
            . ' WHERE ps.active = 1 AND ps.visibility IN (\'both\', \'search\')'
        );
    }

    /**
     * No endpoint takes a product out of the index: the indexed flag is reset in the database to give the
     * indexation something to do.
     *
     * @param int[] $productIds all the products when empty
     */
    private function unindexProducts(array $productIds = []): void
    {
        $where = empty($productIds) ? '' : 'id_product IN (' . implode(',', array_map('intval', $productIds)) . ')';
        \Db::getInstance()->update('product', ['indexed' => 0], $where);
        \Db::getInstance()->update('product_shop', ['indexed' => 0], $where);
    }

    private function assertProductIndexed(int $productId): void
    {
        $this->assertEquals(1, (int) \Db::getInstance()->getValue(
            'SELECT indexed FROM `' . _DB_PREFIX_ . 'product_shop` WHERE id_product = ' . $productId . ' AND id_shop = 1'
        ));
        $this->assertGreaterThan(0, (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'search_index` WHERE id_product = ' . $productId
        ));
    }
}
