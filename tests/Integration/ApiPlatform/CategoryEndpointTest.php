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

use PrestaShop\PrestaShop\Core\Domain\Category\ValueObject\RedirectType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\Resources\DatabaseDump;

class CategoryEndpointTest extends ApiTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::resetTables();
        // Pre-create API client with needed scopes
        self::createApiClient(['category_read', 'category_write']);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        self::resetTables();
    }

    protected static function resetTables(): void
    {
        DatabaseDump::restoreTables([
            'category',
            'category_lang',
            'category_group',
            'category_shop',
            'category_product',
        ]);
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'get categories tree endpoint' => ['GET', '/categories/trees'];

        yield 'get endpoint' => [
            'GET',
            '/categories/3',
        ];

        yield 'create endpoint' => [
            'POST',
            '/categories',
        ];

        yield 'patch endpoint' => [
            'PATCH',
            '/categories/10',
        ];

        yield 'bulk toggle endpoint' => [
            'PUT',
            '/categories/bulk-update-status',
        ];

        yield 'delete endpoint' => [
            'DELETE',
            '/categories/10/associate_and_disable',
        ];

        yield 'update status endpoint' => [
            'PATCH',
            '/categories/3/status',
        ];

        yield 'get status endpoint' => [
            'GET',
            '/categories/3/status',
        ];

        yield 'delete thumbnail endpoint' => [
            'DELETE',
            '/categories/3/thumbnail',
        ];

        yield 'delete cover endpoint' => [
            'DELETE',
            '/categories/4/thumbnail',
        ];

        yield 'bulk delete endpoint' => [
            'DELETE',
            '/categories/bulk-delete/associate_and_disable',
        ];

        yield 'update position endpoint' => [
            'PUT',
            '/categories/update-positions',
        ];
    }

    public function testAddCategory(): int
    {
        $postData = [
            'names' => [
                'en-US' => 'Category EN',
                'fr-FR' => 'Catégorie FR',
            ],
            'linkRewrites' => [
                'en-US' => 'category-en',
                'fr-FR' => 'categorie-fr',
            ],
            'isActive' => true,
            'parentCategoryId' => 2,
            'shopIds' => [1],
        ];

        $category = $this->createItem('/categories', $postData, ['category_write']);
        $categoryId = $category['categoryId'];

        $this->assertArrayHasKey('categoryId', $category);

        $this->assertSame($postData['names'], $category['names']);
        $this->assertSame($postData['linkRewrites'], $category['linkRewrites']);
        $this->assertSame($postData['parentCategoryId'], $category['parentCategoryId']);

        return $categoryId;
    }

    /**
     * @depends testAddCategory
     */
    public function testGetCategory(int $categoryId): int
    {
        $category = $this->getItem('/categories/' . $categoryId, ['category_read']);

        $this->assertSame(
            $category['names'],
            [
                'en-US' => 'Category EN',
                'fr-FR' => 'Catégorie FR',
            ]
        );

        $this->assertSame(
            $category['linkRewrites'],
            [
                'en-US' => 'category-en',
                'fr-FR' => 'categorie-fr',
            ]
        );

        $this->assertSame(2, $category['parentCategoryId']);

        return $categoryId;
    }

    /**
     * @depends testGetCategory
     */
    public function testListCategories(int $categoryId): int
    {
        $paginated = $this->listItems('/categories?orderBy=categoryId&sortOrder=desc', ['category_read']);

        $this->assertGreaterThanOrEqual(10, $paginated['totalItems']);

        // First item should be our test category
        $first = $paginated['items'][0];

        $this->assertArrayHasKey('categoryId', $first);
        $this->assertArrayHasKey('name', $first);
        $this->assertArrayHasKey('enabled', $first);
        $this->assertEquals($categoryId, $first['categoryId']);

        return $categoryId;
    }

    /**
     * @depends testListCategories
     */
    public function testDeleteCategory(int $categoryId): void
    {
        // Delete the item
        $this->deleteItem(
            '/categories/' . $categoryId . '/associate_and_disable',
            ['category_write']
        );

        // Fetching the item returns a 404 indicatjng it no longer exists
        $this->getItem('/categories/' . $categoryId, ['category_read'], Response::HTTP_NOT_FOUND);
    }

    public function testUpdateCategoryStatus(): void
    {
        // Disable the category and assert the change is effective
        $this->requestApi(
            Request::METHOD_PATCH,
            '/categories/3/status',
            ['enabled' => false],
            ['category_write'],
            Response::HTTP_OK
        );

        $category = $this->getItem('/categories/3', ['category_read']);

        $this->assertFalse($category['enabled']);

        // Re-enable the category to avoid leaving side effects for other tests
        $this->requestApi(
            Request::METHOD_PATCH,
            '/categories/3/status',
            ['enabled' => true],
            ['category_write'],
            Response::HTTP_OK
        );

        $category = $this->getItem('/categories/3', ['category_read']);
        $this->assertTrue($category['enabled']);
    }

    public function testGetCategoryStatus(): void
    {
        // Force a known status, then read it back through the dedicated status endpoint
        $this->requestApi(
            Request::METHOD_PATCH,
            '/categories/3/status',
            ['enabled' => false],
            ['category_write'],
            Response::HTTP_OK
        );

        $this->assertEquals(['categoryId' => 3, 'enabled' => false], $this->getItem('/categories/3/status', ['category_read']));

        // Re-enable and assert the status endpoint reflects the change
        $this->requestApi(
            Request::METHOD_PATCH,
            '/categories/3/status',
            ['enabled' => true],
            ['category_write'],
            Response::HTTP_OK
        );

        $this->assertEquals(['categoryId' => 3, 'enabled' => true], $this->getItem('/categories/3/status', ['category_read']));
    }

    public function testDeleteCategoryThumbnail(): void
    {
        // This test checks the happy path of the "delete thumbnail" endpoint.
        // We use a predefined category (ID 3) that is known
        // to have a cover image, so the DELETE request must succeed and return 204 (No Content).
        $this->requestApi(
            Request::METHOD_DELETE,
            '/categories/3/thumbnail',
            [],
            ['category_write'],
            Response::HTTP_NO_CONTENT
        );
    }

    public function testDeleteCategoryCover(): void
    {
        // This test checks the happy path of the "delete cover" endpoint.
        // We use a predefined category (ID 4) that is known
        // to have a cover image, so the DELETE request must succeed and return 204 (No Content).
        $this->requestApi(
            Request::METHOD_DELETE,
            '/categories/4/cover',
            [],
            ['category_write'],
            Response::HTTP_NO_CONTENT
        );
    }

    public function testBulkUpdateStatus(): array
    {
        $bulkCategories = $this->createTemporaryCategories();

        // Perform bulk disable on the selected categories
        $this->updateItem('/categories/bulk-update-status', [
            'categoryIds' => $bulkCategories,
            'enabled' => false,
        ], ['category_write'], Response::HTTP_NO_CONTENT);

        // Assert that the selected categories have been successfully disabled
        foreach ($bulkCategories as $categoryId) {
            $category = $this->getItem('/categories/' . $categoryId, ['category_read']);
            $this->assertEquals(false, $category['enabled']);
        }

        // Return IDs so they can be reused by testBulkDelete
        return $bulkCategories;
    }

    /**
     * @depends testBulkUpdateStatus
     */
    public function testBulkDelete(array $bulkCategories): void
    {
        // Bulk delete with deleteMode
        $this->bulkDeleteItems('/categories/bulk-delete/associate_and_disable', [
            'categoryIds' => $bulkCategories,
        ], ['category_write']);

        foreach ($bulkCategories as $categoryId) {
            $this->getItem('/categories/' . $categoryId, ['category_read'], Response::HTTP_NOT_FOUND);
        }
    }

    /**
     * GetCategoryForEditing does not expose a position, so the only read side of a reorder is
     * the categories tree: Category::getNestedCategories() orders siblings by
     * category_shop.position, which is exactly what this endpoint rewrites. The source PR
     * asserted on a "position" field of GET /categories/{id} that the query never returns.
     *
     * @return int[] the ids of the children of the given category, in tree order
     */
    private function getSiblingOrder(int $parentCategoryId): array
    {
        foreach ($this->flattenTree($this->getItem('/categories/trees', ['category_read'])) as $node) {
            if ((int) $node['categoryId'] === $parentCategoryId) {
                return array_map(static fn (array $child): int => (int) $child['categoryId'], $node['children'] ?? []);
            }
        }

        $this->fail(sprintf('Category %d is not part of the categories tree.', $parentCategoryId));
    }

    /**
     * @param array<int, array<string, mixed>> $tree
     *
     * @return array<int, array<string, mixed>>
     */
    private function flattenTree(array $tree): array
    {
        $nodes = [];
        foreach ($tree as $node) {
            $nodes[] = $node;
            if (!empty($node['children'])) {
                $nodes = array_merge($nodes, $this->flattenTree($node['children']));
            }
        }

        return $nodes;
    }

    public function testUpdateCategoryPosition(): void
    {
        // Two fresh siblings under Home (parent 2), created in order, then reordered by
        // sending the position tokens the other way round.
        [$catA, $catB] = $this->createTemporaryCategories();

        $before = $this->getSiblingOrder(2);
        $indexA = array_search($catA, $before, true);
        $indexB = array_search($catB, $before, true);
        $this->assertNotFalse($indexA);
        $this->assertNotFalse($indexB);
        $this->assertLessThan($indexB, $indexA);

        $this->updateItem('/categories/update-positions', [
            'categoryId' => $catA,
            'parentCategoryId' => 2,
            'way' => 1,
            'positions' => [
                $indexA => 'tr_2_' . $catB,
                $indexB => 'tr_2_' . $catA,
            ],
            'foundFirst' => true,
        ], ['category_write'], Response::HTTP_NO_CONTENT);

        $after = $this->getSiblingOrder(2);
        $this->assertGreaterThan(array_search($catB, $after, true), array_search($catA, $after, true));

        // Clean up so the sibling count doesn't drift for later tests.
        $this->deleteItem('/categories/' . $catA . '/associate_and_disable', ['category_write']);
        $this->deleteItem('/categories/' . $catB . '/associate_and_disable', ['category_write']);
    }

    /**
     * Create two temporary categories for bulk operation tests.
     *
     * @return int[] The IDs of the created categories
     */
    private function createTemporaryCategories(): array
    {
        $cat1 = $this->createItem('/categories', [
            'names' => ['en-US' => 'TempCat 1'],
            'linkRewrites' => [
                'en-US' => 'temp-cat-2',
                'fr-FR' => 'temp-cat-2',
            ],
            'isActive' => true,
            'parentCategoryId' => 2,
            'shopIds' => [1],
        ], ['category_write']);

        $cat2 = $this->createItem('/categories', [
            'names' => ['en-US' => 'TempCat 2'],
            'linkRewrites' => [
                'en-US' => 'temp-cat-2',
                'fr-FR' => 'temp-cat-2',
            ],
            'isActive' => true,
            'parentCategoryId' => 2,
            'shopIds' => [1],
        ], ['category_write']);

        return [$cat1['categoryId'], $cat2['categoryId']];
    }

    public function testRedirectOption(): void
    {
        // The type and the target are written and read as the same sub object
        $redirectOption = ['redirectType' => RedirectType::TYPE_PERMANENT, 'redirectTargetId' => 2];
        $category = $this->createItem('/categories', [
            'names' => [
                'en-US' => 'Category with a redirection',
                'fr-FR' => 'Catégorie avec une redirection',
            ],
            'linkRewrites' => [
                'en-US' => 'category-with-a-redirection',
                'fr-FR' => 'categorie-avec-une-redirection',
            ],
            'isActive' => true,
            'parentCategoryId' => 2,
            'redirectOption' => $redirectOption,
        ], ['category_write']);
        $categoryId = $category['categoryId'];
        $this->assertSame($redirectOption, $category['redirectOption']);
        $this->assertSame($redirectOption, $this->getItem('/categories/' . $categoryId, ['category_read'])['redirectOption']);

        // The 404 type ignores the target, read as 0
        $updatedCategory = $this->partialUpdateItem('/categories/' . $categoryId, ['redirectOption' => ['redirectType' => RedirectType::TYPE_NOT_FOUND, 'redirectTargetId' => 2]], ['category_write']);
        $this->assertSame(['redirectType' => RedirectType::TYPE_NOT_FOUND, 'redirectTargetId' => 0], $updatedCategory['redirectOption']);

        // The sub object read is a valid write
        $readCategory = $this->getItem('/categories/' . $categoryId, ['category_read']);
        $updatedCategory = $this->partialUpdateItem('/categories/' . $categoryId, ['redirectOption' => $readCategory['redirectOption']], ['category_write']);
        $this->assertSame($readCategory['redirectOption'], $updatedCategory['redirectOption']);

        // The type is required with the target, and must be a known one
        $violations = $this->partialUpdateItem('/categories/' . $categoryId, ['redirectOption' => ['redirectTargetId' => 2]], ['category_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'redirectOption.redirectType', 'message' => 'This value should not be null.'],
        ], $violations);
        $violations = $this->partialUpdateItem('/categories/' . $categoryId, ['redirectOption' => ['redirectType' => 'invalid-redirect']], ['category_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'redirectOption.redirectType', 'message' => 'The value you selected is not a valid choice.'],
        ], $violations);

        // The target category must exist, and the 410 type takes no target
        $this->partialUpdateItem('/categories/' . $categoryId, ['redirectOption' => ['redirectType' => RedirectType::TYPE_PERMANENT, 'redirectTargetId' => 999999]], ['category_write'], Response::HTTP_NOT_FOUND);
        $this->partialUpdateItem('/categories/' . $categoryId, ['redirectOption' => ['redirectType' => RedirectType::TYPE_GONE, 'redirectTargetId' => 2]], ['category_write'], Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->deleteItem('/categories/' . $categoryId . '/associate_and_disable', ['category_write']);
    }

    public function testInvalidIntegerLists(): void
    {
        $this->assertIntegerListRejected(Request::METHOD_DELETE, '/categories/bulk-delete/associate_and_disable', 'categoryIds', ['category_write']);
        $this->assertIntegerListRejected(Request::METHOD_PUT, '/categories/bulk-update-status', 'categoryIds', ['category_write']);
        $this->assertIntegerListRejected(Request::METHOD_POST, '/categories', 'shopIds', ['category_write']);
    }

    /**
     * The tree is the read side of the whole category hierarchy, so it is asserted against a
     * category this suite created rather than against whatever the fixtures ship: the
     * standalone test could only check that the first row had the expected keys.
     */
    public function testGetCategoriesTree(): void
    {
        $categoryId = $this->createItem('/categories', [
            'names' => ['en-US' => 'Tree probe EN', 'fr-FR' => 'Tree probe FR'],
            'linkRewrites' => ['en-US' => 'tree-probe-en', 'fr-FR' => 'tree-probe-fr'],
            'isActive' => true,
            'parentCategoryId' => 2,
            'shopIds' => [1],
        ], ['category_write'])['categoryId'];

        $node = static fn (int $id, string $name, array $children = []): array => [
            'categoryId' => $id,
            'enabled' => true,
            'name' => $name,
            'displayName' => $name,
            'children' => $children,
        ];

        // The whole tree, so a field lost or left unmapped at any depth fails the test
        $this->assertEquals(
            [
                $node(2, 'Home', [
                    $node(3, 'Clothes', [
                        $node(4, 'Men'),
                        $node(5, 'Women'),
                    ]),
                    $node(6, 'Accessories', [
                        $node(7, 'Stationery'),
                        $node(8, 'Home Accessories'),
                    ]),
                    $node(9, 'Art'),
                    $node($categoryId, 'Tree probe EN'),
                ]),
            ],
            $this->getItem('/categories/trees', ['category_read'])
        );

        $this->deleteItem('/categories/' . $categoryId . '/associate_and_disable', ['category_write']);
    }
}
