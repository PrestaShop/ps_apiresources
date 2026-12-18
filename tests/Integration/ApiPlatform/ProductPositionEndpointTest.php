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
use Symfony\Component\HttpFoundation\Response;
use Tests\Resources\DatabaseDump;
use Tests\Resources\Resetter\ProductResetter;

class ProductPositionEndpointTest extends ApiTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::resetTables();
        self::createApiClient(['product_read', 'product_write', 'category_read', 'category_write']);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        self::resetTables();
    }

    protected static function resetTables(): void
    {
        ProductResetter::resetProducts();
        DatabaseDump::restoreTables([
            'category',
            'category_lang',
            'category_group',
            'category_shop',
        ]);
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'update product positions endpoint' => ['PATCH', '/categories/2/products/positions'];
    }

    public function testUpdatePositions(): void
    {
        $category = $this->createItem('/categories', [
            'names' => [
                'en-US' => 'Sorted products',
                'fr-FR' => 'Produits tries',
            ],
            'linkRewrites' => [
                'en-US' => 'sorted-products',
                'fr-FR' => 'produits-tries',
            ],
            'isActive' => true,
            'parentCategoryId' => 2,
            'shopIds' => [1],
        ], ['category_write']);
        $this->assertArrayHasKey('categoryId', $category);
        $categoryId = $category['categoryId'];
        $this->assertEquals($category, $this->getItem('/categories/' . $categoryId, ['category_read']));

        // The products are added at the end of the category
        $productIds = [];
        foreach (['first', 'second', 'third'] as $name) {
            $product = $this->createItem('/products', [
                'type' => ProductType::TYPE_STANDARD,
                'names' => [
                    'en-US' => $name . ' sorted product',
                    'fr-FR' => $name . ' produit trie',
                ],
            ], ['product_write']);
            $this->assertArrayHasKey('productId', $product);
            $this->assertEquals($product, $this->getItem('/products/' . $product['productId'], ['product_read']));
            $productIds[$name] = $product['productId'];
            $this->updateItem('/products/' . $product['productId'] . '/categories', [
                'categoryIds' => [$categoryId],
                'defaultCategoryId' => $categoryId,
            ], ['product_write'], Response::HTTP_NO_CONTENT);
        }
        $this->assertPositions($categoryId, $productIds, ['first', 'second', 'third']);

        // The third product moves to the first position, the others are shifted
        $this->assertNull($this->partialUpdateItem('/categories/' . $categoryId . '/products/positions', [
            'positions' => [
                ['productId' => $productIds['third'], 'newPosition' => 1],
            ],
        ], ['product_write'], Response::HTTP_NO_CONTENT));
        $this->assertPositions($categoryId, $productIds, ['third', 'first', 'second']);

        // Several products at once
        $this->assertNull($this->partialUpdateItem('/categories/' . $categoryId . '/products/positions', [
            'positions' => [
                ['productId' => $productIds['first'], 'newPosition' => 3],
                ['productId' => $productIds['second'], 'newPosition' => 1],
            ],
        ], ['product_write'], Response::HTTP_NO_CONTENT));
        $this->assertPositions($categoryId, $productIds, ['second', 'third', 'first']);

        // A product that is not in the category is refused, nothing changes
        $this->partialUpdateItem('/categories/' . $categoryId . '/products/positions', [
            'positions' => [
                ['productId' => 1, 'newPosition' => 1],
            ],
        ], ['product_write'], Response::HTTP_BAD_REQUEST);
        $this->assertPositions($categoryId, $productIds, ['second', 'third', 'first']);

        // The list and its entries are validated before the core builds the position update
        $response = $this->partialUpdateItem('/categories/' . $categoryId . '/products/positions', [
            'positions' => [],
        ], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'positions', 'message' => 'This value should not be blank.'],
        ], $response);
        $response = $this->partialUpdateItem('/categories/' . $categoryId . '/products/positions', [
            'positions' => [
                ['productId' => $productIds['first']],
                ['newPosition' => 1],
            ],
        ], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'positions[0][newPosition]', 'message' => 'This field is missing.'],
            ['propertyPath' => 'positions[1][productId]', 'message' => 'This field is missing.'],
        ], $response);
        $this->assertPositions($categoryId, $productIds, ['second', 'third', 'first']);
    }

    /**
     * Compares the whole list of the products of the category, in the order of their position, with the expected
     * order of the fixtures: new products are disabled, without price nor stock, the category is their default one.
     *
     * @param array<string, int> $productIds
     * @param string[] $orderedNames
     */
    private function assertPositions(int $categoryId, array $productIds, array $orderedNames): void
    {
        $expected = [
            'totalItems' => count($orderedNames),
            'orderBy' => 'position',
            'sortOrder' => 'asc',
            'limit' => 20,
            'offset' => 0,
            'filters' => ['id_category' => $categoryId],
            'items' => array_map(static fn (string $name): array => [
                'productId' => $productIds[$name],
                'name' => $name . ' sorted product',
                'quantity' => 0,
                'priceTaxExcluded' => 0.0,
                'priceTaxIncluded' => 0.0,
                'category' => 'Sorted products',
                'enabled' => false,
            ], $orderedNames),
        ];
        if (self::isVersionUnder('9.2.2')) {
            // The first page has a null offset the serializer drops, PrestaShop 9.2.2 returns 0
            unset($expected['offset']);
        }

        $this->assertEquals(
            $expected,
            $this->listItems('/products?orderBy=position&sortOrder=asc', ['product_read'], ['id_category' => $categoryId])
        );
    }
}
