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

class CmsPageCategoryEndpointTest extends ApiTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::resetTables();
        self::createApiClient(['cms_page_category_read', 'cms_page_category_write', 'cms_page_read', 'cms_page_write']);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        self::resetTables();
    }

    protected static function resetTables(): void
    {
        DatabaseDump::restoreTables([
            'cms_category',
            'cms_category_lang',
            'cms_category_shop',
            'cms',
            'cms_lang',
            'cms_shop',
        ]);
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'get endpoint' => [
            'GET',
            '/cms-pages/categories/1',
        ];

        yield 'create endpoint' => [
            'POST',
            '/cms-pages/categories',
        ];

        yield 'patch endpoint' => [
            'PATCH',
            '/cms-pages/categories/1',
        ];

        yield 'list endpoint' => [
            'GET',
            '/cms-pages/categories',
        ];

        yield 'toggle status endpoint' => ['PUT', '/cms-pages/categories/1/toggle-status'];
        yield 'delete endpoint' => ['DELETE', '/cms-pages/categories/1'];
        yield 'bulk enable endpoint' => ['PATCH', '/cms-pages/categories/bulk-enable'];
        yield 'bulk disable endpoint' => ['PATCH', '/cms-pages/categories/bulk-disable'];
        yield 'bulk delete endpoint' => ['DELETE', '/cms-pages/categories/bulk-delete'];
    }

    private function getCreateData(): array
    {
        return [
            'names' => [
                'en-US' => 'Category EN',
                'fr-FR' => 'Category FR',
            ],
            'linkRewrites' => [
                'en-US' => 'category-en',
                'fr-FR' => 'category-fr',
            ],
            'parentId' => 1,
            'displayed' => true,
            'descriptions' => [
                'en-US' => 'Description EN',
                'fr-FR' => 'Description FR',
            ],
            'metaTitles' => [
                'en-US' => 'Meta title EN',
                'fr-FR' => 'Meta title FR',
            ],
            'metaDescriptions' => [
                'en-US' => 'Meta description EN',
                'fr-FR' => 'Meta description FR',
            ],
            'shopIds' => [1],
        ];
    }

    private function getPartialUpdateData(): array
    {
        return [
            'names' => [
                'en-US' => 'Updated category EN',
                'fr-FR' => 'Updated category FR',
            ],
            'linkRewrites' => [
                'en-US' => 'updated-category-en',
                'fr-FR' => 'updated-category-fr',
            ],
            'metaTitles' => [
                'en-US' => 'Updated meta title EN',
                'fr-FR' => 'Updated meta title FR',
            ],
            'metaDescriptions' => [
                'en-US' => 'Updated meta description EN',
                'fr-FR' => 'Updated meta description FR',
            ],
            'displayed' => false,
        ];
    }

    /**
     * The payload the API returns for a category created with getCreateData()
     */
    private function expectedCmsPageCategory(int $cmsPageCategoryId, array $overrides = []): array
    {
        return array_replace(['cmsPageCategoryId' => $cmsPageCategoryId], $this->getCreateData(), $overrides);
    }

    public function testAddCmsPageCategory(): int
    {
        $cmsPageCategory = $this->createItem('/cms-pages/categories', $this->getCreateData(), ['cms_page_category_write']);
        $this->assertIsInt($cmsPageCategory['cmsPageCategoryId']);
        $cmsPageCategoryId = $cmsPageCategory['cmsPageCategoryId'];
        $this->assertEquals($this->expectedCmsPageCategory($cmsPageCategoryId), $cmsPageCategory);

        return $cmsPageCategoryId;
    }

    /**
     * @depends testAddCmsPageCategory
     */
    public function testGetCmsPageCategory(int $cmsPageCategoryId): int
    {
        $cmsPageCategory = $this->getItem('/cms-pages/categories/' . $cmsPageCategoryId, ['cms_page_category_read']);
        $this->assertEquals($this->expectedCmsPageCategory($cmsPageCategoryId), $cmsPageCategory);

        return $cmsPageCategoryId;
    }

    /**
     * @depends testGetCmsPageCategory
     */
    public function testPartialUpdateCmsPageCategory(int $cmsPageCategoryId): int
    {
        $patchData = $this->getPartialUpdateData();

        // The fields and languages not sent are untouched
        $updatedCmsPageCategory = $this->partialUpdateItem('/cms-pages/categories/' . $cmsPageCategoryId, $patchData, ['cms_page_category_write']);
        $this->assertEquals($this->expectedCmsPageCategory($cmsPageCategoryId, $patchData), $updatedCmsPageCategory);

        // We check that when we GET the item it is updated as expected
        $cmsPageCategory = $this->getItem('/cms-pages/categories/' . $cmsPageCategoryId, ['cms_page_category_read']);
        $this->assertEquals($this->expectedCmsPageCategory($cmsPageCategoryId, $patchData), $cmsPageCategory);

        return $cmsPageCategoryId;
    }

    /**
     * @depends testPartialUpdateCmsPageCategory
     */
    public function testToggleStatusCmsPageCategory(int $cmsPageCategoryId): int
    {
        // Status is currently false (set by the partial update), toggling it should enable it back.
        // The toggle replays the query of the GET, so it answers with the entity it flipped.
        $expectedCmsPageCategory = $this->expectedCmsPageCategory($cmsPageCategoryId, ['displayed' => true] + $this->getPartialUpdateData());
        $toggled = $this->updateItem('/cms-pages/categories/' . $cmsPageCategoryId . '/toggle-status', [], ['cms_page_category_write']);
        $this->assertEquals($expectedCmsPageCategory, $toggled);

        $cmsPageCategory = $this->getItem('/cms-pages/categories/' . $cmsPageCategoryId, ['cms_page_category_read']);
        $this->assertEquals($expectedCmsPageCategory, $cmsPageCategory);

        return $cmsPageCategoryId;
    }

    /**
     * @depends testToggleStatusCmsPageCategory
     */
    public function testListCmsPageCategories(int $cmsPageCategoryId): int
    {
        $paginatedCmsPageCategories = $this->listItems('/cms-pages/categories?orderBy=cmsPageCategoryId&sortOrder=desc', ['cms_page_category_read']);
        $this->assertGreaterThanOrEqual(1, $paginatedCmsPageCategories['totalItems']);
        $this->assertEquals('cmsPageCategoryId', $paginatedCmsPageCategories['orderBy']);

        $firstCmsPageCategory = $paginatedCmsPageCategories['items'][0];
        $this->assertEquals(
            [
                'cmsPageCategoryId' => $cmsPageCategoryId,
                'name' => 'Updated category EN',
                'description' => 'Description EN',
                'parentId' => 1,
                'displayed' => true,
                'position' => 0,
            ],
            $firstCmsPageCategory
        );

        return $cmsPageCategoryId;
    }

    /**
     * @depends testListCmsPageCategories
     */
    public function testDeleteCmsPageCategory(int $cmsPageCategoryId): void
    {
        $return = $this->deleteItem('/cms-pages/categories/' . $cmsPageCategoryId, ['cms_page_category_write']);
        // This endpoint returns an empty response and a 204 HTTP code
        $this->assertNull($return);

        // Getting the item should result in a 404 now
        $this->getItem('/cms-pages/categories/' . $cmsPageCategoryId, ['cms_page_category_read'], Response::HTTP_NOT_FOUND);
    }

    /**
     * @depends testDeleteCmsPageCategory
     */
    public function testBulkUpdateStatusCmsPageCategories(): void
    {
        $bulkIds = $this->createSeveral(['Bulk status A', 'Bulk status B']);

        // Disable both
        $this->partialUpdateItem('/cms-pages/categories/bulk-disable', [
            'cmsPageCategoryIds' => $bulkIds,
        ], ['cms_page_category_write'], Response::HTTP_NO_CONTENT);
        foreach ($bulkIds as $id) {
            $this->assertFalse($this->getItem('/cms-pages/categories/' . $id, ['cms_page_category_read'])['displayed']);
        }

        // Enable both back
        $this->partialUpdateItem('/cms-pages/categories/bulk-enable', [
            'cmsPageCategoryIds' => $bulkIds,
        ], ['cms_page_category_write'], Response::HTTP_NO_CONTENT);
        foreach ($bulkIds as $id) {
            $this->assertTrue($this->getItem('/cms-pages/categories/' . $id, ['cms_page_category_read'])['displayed']);
        }
    }

    /**
     * @depends testBulkUpdateStatusCmsPageCategories
     */
    public function testBulkDeleteCmsPageCategories(): void
    {
        $bulkIds = $this->createSeveral(['Bulk delete A', 'Bulk delete B']);
        [$childId, $cmsPageId] = $this->createChildCategoryWithPage($bulkIds[0], 'bulk-delete-child');

        $this->bulkDeleteItems('/cms-pages/categories/bulk-delete', [
            'cmsPageCategoryIds' => $bulkIds,
        ], ['cms_page_category_write']);

        foreach ($bulkIds as $id) {
            $this->getItem('/cms-pages/categories/' . $id, ['cms_page_category_read'], Response::HTTP_NOT_FOUND);
        }
        // Each category is deleted with its subcategories and their pages
        $this->getItem('/cms-pages/categories/' . $childId, ['cms_page_category_read'], Response::HTTP_NOT_FOUND);
        $this->getItem('/cms-pages/' . $cmsPageId, ['cms_page_read'], Response::HTTP_NOT_FOUND);
    }

    public function testBulkActionsWithInvalidCmsPageCategoryId(): void
    {
        // The constraints of cmsPageCategoryIds reject the invalid ids before the command is built
        $invalidIds = [
            [[0], 'cmsPageCategoryIds[0]', 'This value should be positive.'],
            [['3abc'], 'cmsPageCategoryIds[0]', 'This value should be of type integer.'],
            [[], 'cmsPageCategoryIds', 'This value should not be blank.'],
            [[1, 1], 'cmsPageCategoryIds', 'This collection should contain only unique elements.'],
        ];
        foreach ($invalidIds as [$ids, $propertyPath, $message]) {
            $expectedErrors = [['propertyPath' => $propertyPath, 'message' => $message]];
            $this->assertValidationErrors($expectedErrors, $this->bulkDeleteItems('/cms-pages/categories/bulk-delete', [
                'cmsPageCategoryIds' => $ids,
            ], ['cms_page_category_write'], Response::HTTP_UNPROCESSABLE_ENTITY));

            foreach (['bulk-enable', 'bulk-disable'] as $action) {
                $this->assertValidationErrors($expectedErrors, $this->partialUpdateItem('/cms-pages/categories/' . $action, [
                    'cmsPageCategoryIds' => $ids,
                ], ['cms_page_category_write'], Response::HTTP_UNPROCESSABLE_ENTITY));
            }
        }
    }

    public function testBulkActionsWithUnknownCmsPageCategory(): void
    {
        // The handlers stop at the first unknown category: the categories listed before it are already changed
        [$firstId, $lastId] = $this->createSeveral(['Bulk unknown A', 'Bulk unknown B']);

        $this->partialUpdateItem('/cms-pages/categories/bulk-disable', [
            'cmsPageCategoryIds' => [$firstId, 999999, $lastId],
        ], ['cms_page_category_write'], Response::HTTP_NOT_FOUND);
        $this->assertFalse($this->getItem('/cms-pages/categories/' . $firstId, ['cms_page_category_read'])['displayed']);
        $this->assertTrue($this->getItem('/cms-pages/categories/' . $lastId, ['cms_page_category_read'])['displayed']);

        $this->updateItem('/cms-pages/categories/' . $lastId . '/toggle-status', [], ['cms_page_category_write']);
        $this->partialUpdateItem('/cms-pages/categories/bulk-enable', [
            'cmsPageCategoryIds' => [$firstId, 999999, $lastId],
        ], ['cms_page_category_write'], Response::HTTP_NOT_FOUND);
        $this->assertTrue($this->getItem('/cms-pages/categories/' . $firstId, ['cms_page_category_read'])['displayed']);
        $this->assertFalse($this->getItem('/cms-pages/categories/' . $lastId, ['cms_page_category_read'])['displayed']);

        $this->bulkDeleteItems('/cms-pages/categories/bulk-delete', [
            'cmsPageCategoryIds' => [$firstId, 999999, $lastId],
        ], ['cms_page_category_write'], Response::HTTP_NOT_FOUND);
        $this->getItem('/cms-pages/categories/' . $firstId, ['cms_page_category_read'], Response::HTTP_NOT_FOUND);
        $this->getItem('/cms-pages/categories/' . $lastId, ['cms_page_category_read']);
    }

    public function testInvalidCmsPageCategory(): void
    {
        $invalidData = $this->getCreateData();
        $invalidData['names'] = [
            'fr-FR' => 'Nom FR uniquement',
        ];
        $invalidData['linkRewrites'] = [
            'fr-FR' => 'nom-fr-uniquement',
        ];

        $validationErrorsResponse = $this->createItem('/cms-pages/categories', $invalidData, ['cms_page_category_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertIsArray($validationErrorsResponse);

        $this->assertValidationErrors([
            [
                'propertyPath' => 'names',
                'message' => 'The field names is required at least in your default language.',
            ],
            [
                'propertyPath' => 'linkRewrites',
                'message' => 'The field linkRewrites is required at least in your default language.',
            ],
        ], $validationErrorsResponse);
    }

    public function testCmsPageCategoryWithInvalidLocalizedValues(): void
    {
        $invalidData = $this->getCreateData();
        $invalidData['names']['en-US'] = 'Name with {invalid} characters';
        $invalidData['linkRewrites']['en-US'] = 'not a link rewrite';
        $invalidData['descriptions']['en-US'] = '<script>alert(1)</script>';
        $invalidData['metaTitles']['en-US'] = str_repeat('a', 256);
        $invalidData['metaDescriptions']['en-US'] = 'Description with {invalid} characters';

        $validationErrorsResponse = $this->createItem('/cms-pages/categories', $invalidData, ['cms_page_category_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'names[en-US]', 'message' => '"Name with {invalid} characters" is invalid'],
            ['propertyPath' => 'linkRewrites[en-US]', 'message' => '"not a link rewrite" is invalid.'],
            ['propertyPath' => 'descriptions[en-US]', 'message' => '"<script>alert(1)</script>" is invalid.'],
            ['propertyPath' => 'metaTitles[en-US]', 'message' => 'This value is too long. It should have 255 characters or less.'],
            ['propertyPath' => 'metaDescriptions[en-US]', 'message' => '"Description with {invalid} characters" is invalid'],
        ], $validationErrorsResponse);
    }

    public function testCmsPageCategoryWithNonBooleanDisplayed(): void
    {
        [$cmsPageCategoryId] = $this->createSeveral(['Non boolean category']);
        $expectedCmsPageCategory = $this->expectedCmsPageCategory($cmsPageCategoryId, [
            'names' => ['en-US' => 'Non boolean category', 'fr-FR' => 'Non boolean category'],
            'linkRewrites' => ['en-US' => 'bulk-0-en', 'fr-FR' => 'bulk-0-fr'],
        ]);

        // The compatibility setter refuses what it would otherwise cast, like the flags of the CMS page
        foreach (['yes', 'false', 2] as $value) {
            $data = $this->getCreateData();
            $data['displayed'] = $value;
            $this->createItem('/cms-pages/categories', $data, ['cms_page_category_write'], Response::HTTP_BAD_REQUEST);
            $this->partialUpdateItem('/cms-pages/categories/' . $cmsPageCategoryId, ['displayed' => $value], ['cms_page_category_write'], Response::HTTP_BAD_REQUEST);
        }

        $this->assertEquals($expectedCmsPageCategory, $this->getItem('/cms-pages/categories/' . $cmsPageCategoryId, ['cms_page_category_read']));
    }

    public function testInvalidCmsPageCategoryParent(): void
    {
        $data = $this->getCreateData();
        unset($data['parentId']);
        $this->assertValidationErrors([
            ['propertyPath' => 'parentId', 'message' => 'This value should not be null.'],
        ], $this->createItem('/cms-pages/categories', $data, ['cms_page_category_write'], Response::HTTP_UNPROCESSABLE_ENTITY));

        $data['parentId'] = 0;
        $this->assertValidationErrors([
            ['propertyPath' => 'parentId', 'message' => 'This value should be positive.'],
        ], $this->createItem('/cms-pages/categories', $data, ['cms_page_category_write'], Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    public function testInvalidPartialUpdateCmsPageCategory(): void
    {
        [$cmsPageCategoryId] = $this->createSeveral(['Invalid update category']);

        // The Update group validates the PATCH: the default language cannot be emptied, the parent and the shops
        // are checked like on the creation
        $validationErrorsResponse = $this->partialUpdateItem('/cms-pages/categories/' . $cmsPageCategoryId, [
            'names' => ['en-US' => ''],
            'parentId' => 0,
            'shopIds' => ['3abc'],
        ], ['cms_page_category_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'names', 'message' => 'The field names is required at least in your default language.'],
            ['propertyPath' => 'parentId', 'message' => 'This value should be positive.'],
            ['propertyPath' => 'shopIds[0]', 'message' => 'This value should be of type integer.'],
        ], $validationErrorsResponse);

        // An empty shop list is refused, the handler would ignore it
        $this->assertValidationErrors([
            ['propertyPath' => 'shopIds', 'message' => 'This value should not be blank.'],
        ], $this->partialUpdateItem('/cms-pages/categories/' . $cmsPageCategoryId, ['shopIds' => []], ['cms_page_category_write'], Response::HTTP_UNPROCESSABLE_ENTITY));

        // Nothing was changed
        $this->assertSame(
            ['en-US' => 'Invalid update category', 'fr-FR' => 'Invalid update category'],
            $this->getItem('/cms-pages/categories/' . $cmsPageCategoryId, ['cms_page_category_read'])['names']
        );
    }

    public function testInvalidCmsPageCategoryIds(): void
    {
        // CmsPageCategoryId rejects 0 with the base exception (422), an unknown category answers 404
        foreach ([999999 => Response::HTTP_NOT_FOUND, 0 => Response::HTTP_UNPROCESSABLE_ENTITY] as $categoryId => $status) {
            $this->getItem('/cms-pages/categories/' . $categoryId, ['cms_page_category_read'], $status);
            $this->partialUpdateItem('/cms-pages/categories/' . $categoryId, ['displayed' => true], ['cms_page_category_write'], $status);
            $this->updateItem('/cms-pages/categories/' . $categoryId . '/toggle-status', [], ['cms_page_category_write'], $status);
            $this->deleteItem('/cms-pages/categories/' . $categoryId, ['cms_page_category_write'], $status);
        }
    }

    public function testAddCmsPageCategoryWithUnknownParent(): void
    {
        $data = $this->getCreateData();
        $data['parentId'] = 999999;

        if (self::isVersionUnder('9.2.2')) {
            // The core checks the parent from PrestaShop 9.2.2, older versions store the unknown parent
            $this->assertSame(999999, $this->createItem('/cms-pages/categories', $data, ['cms_page_category_write'])['parentId']);

            return;
        }

        $this->createItem('/cms-pages/categories', $data, ['cms_page_category_write'], Response::HTTP_NOT_FOUND);
    }

    public function testAddCmsPageCategoryWithDefaultValues(): void
    {
        $data = [
            'names' => ['en-US' => 'Default category EN'],
            'linkRewrites' => ['en-US' => 'default-category-en'],
            'parentId' => 1,
            'shopIds' => [1],
        ];

        if (self::isVersionUnder('9.2.0')) {
            // The defaults are applied from PrestaShop 9.2.0, the fields are required before
            $validationErrorsResponse = $this->createItem('/cms-pages/categories', $data, ['cms_page_category_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
            $this->assertValidationErrors([
                ['propertyPath' => 'displayed', 'message' => 'This value should not be null.'],
                ['propertyPath' => 'descriptions', 'message' => 'This value should not be null.'],
            ], $validationErrorsResponse);

            return;
        }

        $cmsPageCategory = $this->createItem('/cms-pages/categories', $data, ['cms_page_category_write']);
        $empty = ['en-US' => '', 'fr-FR' => ''];
        $expectedCmsPageCategory = [
            'cmsPageCategoryId' => $cmsPageCategory['cmsPageCategoryId'],
            // The missing languages of the required fields take the value of the default language
            'names' => ['en-US' => 'Default category EN', 'fr-FR' => 'Default category EN'],
            'linkRewrites' => ['en-US' => 'default-category-en', 'fr-FR' => 'default-category-en'],
            'parentId' => 1,
            'displayed' => true,
            'descriptions' => $empty,
            'metaTitles' => $empty,
            'metaDescriptions' => $empty,
            'shopIds' => [1],
        ];
        $this->assertEquals($expectedCmsPageCategory, $cmsPageCategory);
        $this->assertEquals($expectedCmsPageCategory, $this->getItem('/cms-pages/categories/' . $cmsPageCategory['cmsPageCategoryId'], ['cms_page_category_read']));
    }

    public function testPartialUpdateOneLanguage(): void
    {
        [$cmsPageCategoryId] = $this->createSeveral(['One language category']);

        $cmsPageCategory = $this->partialUpdateItem('/cms-pages/categories/' . $cmsPageCategoryId, [
            'descriptions' => ['en-US' => 'Patched EN'],
        ], ['cms_page_category_write']);
        // The languages not sent keep their value; older cores replace every language and empty the missing one
        $frenchDescription = self::isVersionAtLeast('9.2.3') ? 'Description FR' : '';
        // The fields not sent keep their languages
        $expectedCmsPageCategory = $this->expectedCmsPageCategory($cmsPageCategoryId, [
            'names' => ['en-US' => 'One language category', 'fr-FR' => 'One language category'],
            'linkRewrites' => ['en-US' => 'bulk-0-en', 'fr-FR' => 'bulk-0-fr'],
            'descriptions' => ['en-US' => 'Patched EN', 'fr-FR' => $frenchDescription],
        ]);
        $this->assertEquals($expectedCmsPageCategory, $cmsPageCategory);
        $this->assertEquals($expectedCmsPageCategory, $this->getItem('/cms-pages/categories/' . $cmsPageCategoryId, ['cms_page_category_read']));
    }

    public function testPartialUpdateCmsPageCategoryWithUnknownParent(): void
    {
        [$cmsPageCategoryId] = $this->createSeveral(['Unknown parent category']);

        // From PrestaShop 9.2.2 the handler checks the parent (404), older versions refuse to move a category under a
        // parent CMSCategory::checkBeforeMove() cannot walk up to the root (CmsPageCategoryConstraintException, 422)
        $this->partialUpdateItem(
            '/cms-pages/categories/' . $cmsPageCategoryId,
            ['parentId' => 999999],
            ['cms_page_category_write'],
            self::isVersionUnder('9.2.2') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_NOT_FOUND
        );
        $this->assertEquals(
            $this->expectedCmsPageCategory($cmsPageCategoryId, [
                'names' => ['en-US' => 'Unknown parent category', 'fr-FR' => 'Unknown parent category'],
                'linkRewrites' => ['en-US' => 'bulk-0-en', 'fr-FR' => 'bulk-0-fr'],
            ]),
            $this->getItem('/cms-pages/categories/' . $cmsPageCategoryId, ['cms_page_category_read'])
        );
    }

    public function testListCmsPageCategoriesWithFiltersAndOrder(): void
    {
        [$parentId] = $this->createSeveral(['Listed parent']);
        $childIds = [];
        foreach (['Listed child B', 'Listed child A'] as $index => $name) {
            $data = $this->getCreateData();
            $data['parentId'] = $parentId;
            $data['names'] = ['en-US' => $name, 'fr-FR' => $name];
            $data['linkRewrites'] = ['en-US' => 'listed-child-' . $index . '-en', 'fr-FR' => 'listed-child-' . $index . '-fr'];
            $childIds[] = $this->createItem('/cms-pages/categories', $data, ['cms_page_category_write'])['cmsPageCategoryId'];
        }
        [$childB, $childA] = $childIds;
        $expectedItems = [
            $childA => ['cmsPageCategoryId' => $childA, 'name' => 'Listed child A', 'description' => 'Description EN', 'parentId' => $parentId, 'displayed' => true, 'position' => 1],
            $childB => ['cmsPageCategoryId' => $childB, 'name' => 'Listed child B', 'description' => 'Description EN', 'parentId' => $parentId, 'displayed' => true, 'position' => 0],
        ];

        // parentId filters but cannot be used in orderBy: the core grid sorts on its filter name
        $filters = [
            'parentId' => $parentId,
            'name' => 'Listed child',
        ];
        foreach (['asc' => [$childA, $childB], 'desc' => [$childB, $childA]] as $sortOrder => $expectedIds) {
            $list = $this->listItems('/cms-pages/categories?orderBy=name&sortOrder=' . $sortOrder, ['cms_page_category_read'], $filters);
            $this->assertEquals($this->expectedList($filters, array_map(fn (int $id) => $expectedItems[$id], $expectedIds), 'name', $sortOrder), $list);
        }

        $this->assertEquals(0, $this->countItems('/cms-pages/categories', ['cms_page_category_read'], ['parentId' => $childA]));
    }

    public function testDeleteCmsPageCategoryDeletesItsSubcategories(): void
    {
        [$parentId] = $this->createSeveral(['Cascade parent']);
        [$childId, $cmsPageId] = $this->createChildCategoryWithPage($parentId, 'cascade');

        // The pages of the deleted subcategories are deleted too
        $this->deleteItem('/cms-pages/categories/' . $parentId, ['cms_page_category_write']);
        $this->getItem('/cms-pages/categories/' . $parentId, ['cms_page_category_read'], Response::HTTP_NOT_FOUND);
        $this->getItem('/cms-pages/categories/' . $childId, ['cms_page_category_read'], Response::HTTP_NOT_FOUND);
        $this->getItem('/cms-pages/' . $cmsPageId, ['cms_page_read'], Response::HTTP_NOT_FOUND);
    }

    public function testGetRootCmsPageCategory(): void
    {
        // The list returns a null parent on every version, while the grid gives 0
        $filters = ['cmsPageCategoryId' => 1];
        $this->assertEquals($this->expectedList($filters, [
            ['cmsPageCategoryId' => 1, 'name' => 'Home', 'description' => '', 'parentId' => null, 'displayed' => true, 'position' => 0],
        ]), $this->listItems('/cms-pages/categories', ['cms_page_category_read'], $filters));

        // The core builds the root category without parent from PrestaShop 9.2.2 (PrestaShop/PrestaShop#43269)
        if (self::isVersionUnder('9.2.2')) {
            $this->getItem('/cms-pages/categories/1', ['cms_page_category_read'], Response::HTTP_UNPROCESSABLE_ENTITY);

            return;
        }

        // The fixture of the root category has no fr-FR row: the language is added by the test after the install
        $emptyTexts = ['en-US' => ''];
        $this->assertSame([
            'cmsPageCategoryId' => 1,
            'names' => ['en-US' => 'Home'],
            'linkRewrites' => ['en-US' => 'home'],
            'parentId' => null,
            'displayed' => true,
            'descriptions' => $emptyTexts,
            'metaTitles' => $emptyTexts,
            'metaDescriptions' => $emptyTexts,
            'shopIds' => [1],
        ], $this->getItem('/cms-pages/categories/1', ['cms_page_category_read']));
    }

    public function testUpdateRootCmsPageCategory(): void
    {
        // Every language is sent: the fixture of the root category has no fr-FR row, the language is added by the
        // test after the install
        $patchData = [
            'names' => ['en-US' => 'Home', 'fr-FR' => 'Accueil'],
            'linkRewrites' => ['en-US' => 'home', 'fr-FR' => 'accueil'],
            'descriptions' => ['en-US' => 'Root description', 'fr-FR' => 'Description racine'],
            'metaTitles' => ['en-US' => 'Root meta title', 'fr-FR' => 'Titre meta racine'],
            'metaDescriptions' => ['en-US' => 'Root meta description', 'fr-FR' => 'Description meta racine'],
        ];
        $expectedRoot = array_merge([
            'cmsPageCategoryId' => 1,
            'names' => [],
            'linkRewrites' => [],
            'parentId' => null,
            'displayed' => true,
        ], $patchData, ['shopIds' => [1]]);

        if (self::isVersionUnder('9.2.2')) {
            // The root category cannot be read back before PrestaShop 9.2.2 (PrestaShop/PrestaShop#43269): its update
            // and its toggle are applied but answer 422, the list shows their effect
            $filters = ['cmsPageCategoryId' => 1];
            $expectedListItem = ['cmsPageCategoryId' => 1, 'name' => 'Home', 'description' => 'Root description', 'parentId' => null, 'displayed' => true, 'position' => 0];

            $this->partialUpdateItem('/cms-pages/categories/1', $patchData, ['cms_page_category_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
            $this->assertEquals($this->expectedList($filters, [$expectedListItem]), $this->listItems('/cms-pages/categories', ['cms_page_category_read'], $filters));

            $this->updateItem('/cms-pages/categories/1/toggle-status', [], ['cms_page_category_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
            $expectedListItem['displayed'] = false;
            $this->assertEquals($this->expectedList($filters, [$expectedListItem]), $this->listItems('/cms-pages/categories', ['cms_page_category_read'], $filters));
        } else {
            $this->assertSame($expectedRoot, $this->partialUpdateItem('/cms-pages/categories/1', $patchData, ['cms_page_category_write']));
            $this->assertSame($expectedRoot, $this->getItem('/cms-pages/categories/1', ['cms_page_category_read']));

            $expectedRoot['displayed'] = false;
            $this->assertSame($expectedRoot, $this->updateItem('/cms-pages/categories/1/toggle-status', [], ['cms_page_category_write']));
            $this->assertSame($expectedRoot, $this->getItem('/cms-pages/categories/1', ['cms_page_category_read']));
        }

        DatabaseDump::restoreTables(['cms_category', 'cms_category_lang', 'cms_category_shop']);
    }

    public function testMoveCmsPageCategoryAndPage(): void
    {
        [$categoryId, $targetId] = $this->createSeveral(['Moved category', 'Target category']);

        $moved = $this->partialUpdateItem('/cms-pages/categories/' . $categoryId, ['parentId' => $targetId], ['cms_page_category_write']);
        $expected = $this->expectedCmsPageCategory($categoryId, [
            'names' => ['en-US' => 'Moved category', 'fr-FR' => 'Moved category'],
            'linkRewrites' => ['en-US' => 'bulk-0-en', 'fr-FR' => 'bulk-0-fr'],
            'parentId' => $targetId,
        ]);
        $this->assertEquals($expected, $moved);
        $this->assertEquals($expected, $this->getItem('/cms-pages/categories/' . $categoryId, ['cms_page_category_read']));

        $emptyTexts = ['en-US' => '', 'fr-FR' => ''];
        $pageData = [
            'cmsPageCategoryId' => $categoryId,
            'titles' => ['en-US' => 'Moved page', 'fr-FR' => 'Moved page'],
            'linkRewrites' => ['en-US' => 'moved-page-en', 'fr-FR' => 'moved-page-fr'],
            'metaTitles' => $emptyTexts,
            'metaDescriptions' => $emptyTexts,
            'contents' => $emptyTexts,
            'indexedForSearch' => true,
            'displayed' => true,
            'shopIds' => [1],
        ];
        $cmsPageId = $this->createItem('/cms-pages', $pageData, ['cms_page_write'])['cmsPageId'];
        $expectedPage = array_replace(['cmsPageId' => $cmsPageId], $pageData, ['cmsPageCategoryId' => $targetId]);
        $this->assertEquals(
            $expectedPage,
            $this->partialUpdateItem('/cms-pages/' . $cmsPageId, ['cmsPageCategoryId' => $targetId], ['cms_page_write'])
        );
        $this->assertEquals($expectedPage, $this->getItem('/cms-pages/' . $cmsPageId, ['cms_page_read']));
    }

    /**
     * The whole envelope of a list filtered down to the fixtures of the test
     */
    private function expectedList(array $filters, array $items, string $orderBy = 'position', string $sortOrder = 'asc'): array
    {
        return [
            'totalItems' => count($items),
            'orderBy' => $orderBy,
            'sortOrder' => $sortOrder,
            'limit' => 50,
            // The first page has a null offset before PrestaShop 9.2.2, kept by the skip_null_values of the list
            'offset' => self::isVersionUnder('9.2.2') ? null : 0,
            'filters' => $filters,
            'items' => $items,
        ];
    }

    public function testDeleteRootCmsPageCategory(): void
    {
        // The root category cannot be deleted: CannotDeleteCmsPageCategoryException extends the base exception
        $this->deleteItem('/cms-pages/categories/1', ['cms_page_category_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testAddCmsPageCategoryInContextShops(): void
    {
        $this->markTestSkippedByMinVersion('9.2.0');

        $data = $this->getCreateData();
        unset($data['shopIds']);
        $data['linkRewrites'] = ['en-US' => 'context-shops-en', 'fr-FR' => 'context-shops-fr'];

        $cmsPageCategory = $this->createItem('/cms-pages/categories', $data, ['cms_page_category_write']);
        $expectedCmsPageCategory = $this->expectedCmsPageCategory($cmsPageCategory['cmsPageCategoryId'], [
            'linkRewrites' => $data['linkRewrites'],
            'shopIds' => [1],
        ]);
        $this->assertEquals($expectedCmsPageCategory, $cmsPageCategory);
        $this->assertEquals($expectedCmsPageCategory, $this->getItem('/cms-pages/categories/' . $cmsPageCategory['cmsPageCategoryId'], ['cms_page_category_read']));
    }

    public function testInvalidCmsPageCategoryShopIds(): void
    {
        $data = $this->getCreateData();
        $data['shopIds'] = ['3abc'];

        $validationErrorsResponse = $this->createItem('/cms-pages/categories', $data, ['cms_page_category_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            [
                'propertyPath' => 'shopIds[0]',
                'message' => 'This value should be of type integer.',
            ],
        ], $validationErrorsResponse);
    }

    /**
     * @return int[] the ids of the child category and of its page
     */
    private function createChildCategoryWithPage(int $parentId, string $linkRewrite): array
    {
        $data = $this->getCreateData();
        $data['parentId'] = $parentId;
        $data['linkRewrites'] = ['en-US' => $linkRewrite . '-child-en', 'fr-FR' => $linkRewrite . '-child-fr'];
        $childId = $this->createItem('/cms-pages/categories', $data, ['cms_page_category_write'])['cmsPageCategoryId'];
        $cmsPageId = $this->createItem('/cms-pages', [
            'cmsPageCategoryId' => $childId,
            'titles' => ['en-US' => 'Child page', 'fr-FR' => 'Child page'],
            'linkRewrites' => ['en-US' => $linkRewrite . '-page-en', 'fr-FR' => $linkRewrite . '-page-fr'],
            'metaTitles' => ['en-US' => '', 'fr-FR' => ''],
            'metaDescriptions' => ['en-US' => '', 'fr-FR' => ''],
            'contents' => ['en-US' => '', 'fr-FR' => ''],
            'indexedForSearch' => true,
            'displayed' => true,
            'shopIds' => [1],
        ], ['cms_page_write'])['cmsPageId'];

        return [$childId, $cmsPageId];
    }

    /**
     * @param string[] $names
     *
     * @return int[]
     */
    private function createSeveral(array $names): array
    {
        $ids = [];
        foreach ($names as $index => $name) {
            $data = $this->getCreateData();
            $data['names'] = [
                'en-US' => $name,
                'fr-FR' => $name,
            ];
            $data['linkRewrites'] = [
                'en-US' => 'bulk-' . $index . '-en',
                'fr-FR' => 'bulk-' . $index . '-fr',
            ];
            $created = $this->createItem('/cms-pages/categories', $data, ['cms_page_category_write']);
            $ids[] = $created['cmsPageCategoryId'];
        }

        return $ids;
    }
}
