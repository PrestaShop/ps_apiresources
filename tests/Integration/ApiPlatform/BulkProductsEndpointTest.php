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
use Tests\Resources\Resetter\ProductResetter;

class BulkProductsEndpointTest extends ApiTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        ProductResetter::resetProducts();
        self::createApiClient(['product_read', 'product_write']);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        ProductResetter::resetProducts();
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'bulk update status endpoint' => ['PATCH', '/products/bulk-update-status'];
        yield 'bulk duplicate endpoint' => ['POST', '/products/bulk-duplicate'];
        yield 'bulk delete endpoint' => ['DELETE', '/products/bulk-delete'];
    }

    public function testBulkUpdateStatus(): array
    {
        $productIds = [
            $this->createProduct('bulk product one', 'produit groupe un'),
            $this->createProduct('bulk product two', 'produit groupe deux'),
        ];
        $products = [];
        foreach ($productIds as $productId) {
            $products[$productId] = $this->getItem('/products/' . $productId, ['product_read']);
            $this->assertFalse($products[$productId]['enabled']);
        }

        foreach ([true, false, true] as $enabled) {
            $this->assertNull($this->partialUpdateItem('/products/bulk-update-status', [
                'productIds' => $productIds,
                'enabled' => $enabled,
            ], ['product_write'], Response::HTTP_NO_CONTENT));
            foreach ($productIds as $productId) {
                $this->assertEquals(
                    array_replace($products[$productId], ['enabled' => $enabled]),
                    $this->getItem('/products/' . $productId, ['product_read'])
                );
            }
        }

        return $productIds;
    }

    /**
     * @depends testBulkUpdateStatus
     */
    public function testBulkUpdateStatusWithErrors(array $productIds): void
    {
        $products = [];
        foreach ($productIds as $productId) {
            $products[$productId] = $this->getItem('/products/' . $productId, ['product_read']);
        }

        // An unknown product doesn't stop the others, the failure is reported once all the products are processed
        $this->partialUpdateItem('/products/bulk-update-status', [
            'productIds' => [$productIds[0], 999999],
            'enabled' => false,
        ], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertEquals(
            array_replace($products[$productIds[0]], ['enabled' => false]),
            $this->getItem('/products/' . $productIds[0], ['product_read'])
        );
        $this->assertEquals($products[$productIds[1]], $this->getItem('/products/' . $productIds[1], ['product_read']));

        $response = $this->partialUpdateItem('/products/bulk-update-status', ['productIds' => $productIds], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'enabled', 'message' => 'This value should not be null.'],
        ], $response);
        $this->assertBulkIdsValidation('PATCH', '/products/bulk-update-status', ['enabled' => true]);
    }

    /**
     * @depends testBulkUpdateStatus
     */
    public function testBulkDuplicate(array $productIds): void
    {
        $productsNumber = $this->countItems('/products', ['product_read']);
        $sources = [];
        foreach ($productIds as $productId) {
            $sources[$productId] = $this->getItem('/products/' . $productId, ['product_read']);
        }

        $this->assertNull($this->createItem('/products/bulk-duplicate', [
            'productIds' => $productIds,
        ], ['product_write'], Response::HTTP_NO_CONTENT));
        $this->assertEquals($productsNumber + 2, $this->countItems('/products', ['product_read']));

        // Each copy is a disabled copy of its source, named after it, like POST /products/{productId}/duplicate
        $copyIds = [];
        foreach ($sources as $sourceId => $source) {
            $copyName = 'copy of ' . $source['names']['en-US'];
            $copies = $this->listCopies($copyName);
            $this->assertCount(1, $copies['items']);
            $copyId = $copies['items'][0]['productId'];
            $this->assertNotContains($copyId, $productIds);
            $this->assertEquals($this->expectedCopies($copyName, [$copyId]), $copies);
            $this->assertCopyOf($source, $copyId);
            $copyIds[$sourceId] = $copyId;
        }

        // An unknown product doesn't stop the others, the failure is reported once all the products are processed
        $this->createItem('/products/bulk-duplicate', [
            'productIds' => [$productIds[0], 999999],
        ], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertEquals($productsNumber + 3, $this->countItems('/products', ['product_read']));
        $copyName = 'copy of ' . $sources[$productIds[0]]['names']['en-US'];
        $copies = $this->listCopies($copyName);
        $this->assertCount(2, $copies['items']);
        $newCopyId = $copies['items'][1]['productId'];
        $this->assertEquals($this->expectedCopies($copyName, [$copyIds[$productIds[0]], $newCopyId]), $copies);
        $this->assertCopyOf($sources[$productIds[0]], $newCopyId);

        $this->assertBulkIdsValidation('POST', '/products/bulk-duplicate');
        $this->assertEquals($productsNumber + 3, $this->countItems('/products', ['product_read']));
    }

    /**
     * @depends testBulkUpdateStatus
     */
    public function testBulkDelete(array $productIds): void
    {
        $productsNumber = $this->countItems('/products', ['product_read']);
        $this->assertBulkIdsValidation('DELETE', '/products/bulk-delete');

        $this->assertNull($this->bulkDeleteItems('/products/bulk-delete', [
            'productIds' => $productIds,
        ], ['product_write']));
        $this->assertEquals($productsNumber - 2, $this->countItems('/products', ['product_read']));
        foreach ($productIds as $productId) {
            $this->getItem('/products/' . $productId, ['product_read'], Response::HTTP_NOT_FOUND);
        }

        // An unknown product answers 404 and stops the deletion there: the core bulk handler only collects the product
        // exceptions, not the shop association failure of an unknown product
        $deletedProductId = $this->createProduct('bulk product three', 'produit groupe trois');
        $keptProductId = $this->createProduct('bulk product four', 'produit groupe quatre');
        $keptProduct = $this->getItem('/products/' . $keptProductId, ['product_read']);
        $this->bulkDeleteItems('/products/bulk-delete', [
            'productIds' => [$deletedProductId, 999999, $keptProductId],
        ], ['product_write'], Response::HTTP_NOT_FOUND);
        $this->getItem('/products/' . $deletedProductId, ['product_read'], Response::HTTP_NOT_FOUND);
        $this->assertEquals($keptProduct, $this->getItem('/products/' . $keptProductId, ['product_read']));
    }

    /**
     * The products named $copyName, the oldest first
     */
    private function listCopies(string $copyName): array
    {
        return $this->listItems('/products?orderBy=productId&sortOrder=asc', ['product_read'], ['name' => $copyName]);
    }

    /**
     * The list of the copies named $copyName: new products are disabled, without price nor stock, in the default
     * category of the shop
     *
     * @param int[] $copyIds
     */
    private function expectedCopies(string $copyName, array $copyIds): array
    {
        $expected = [
            'totalItems' => count($copyIds),
            'orderBy' => 'productId',
            'sortOrder' => 'asc',
            'limit' => 20,
            'offset' => 0,
            'filters' => ['name' => $copyName],
            'items' => array_map(static fn (int $copyId): array => [
                'productId' => $copyId,
                'name' => $copyName,
                'quantity' => 0,
                'priceTaxExcluded' => 0.0,
                'priceTaxIncluded' => 0.0,
                'category' => 'Home',
                'enabled' => false,
            ], $copyIds),
        ];
        if (self::isVersionUnder('9.2.2')) {
            // The first page has a null offset the serializer drops, PrestaShop 9.2.2 returns 0
            unset($expected['offset']);
        }

        return $expected;
    }

    /**
     * The copy is its source, disabled, with names and link rewrites prefixed with "copy of" in each language: the
     * translation of the other languages depends on the installed language packs
     */
    private function assertCopyOf(array $source, int $copyId): void
    {
        $copy = $this->getItem('/products/' . $copyId, ['product_read']);
        $this->assertSame('copy of ' . $source['names']['en-US'], $copy['names']['en-US']);
        $this->assertSame('copy-of-' . $source['linkRewrites']['en-US'], $copy['linkRewrites']['en-US']);
        $this->assertStringContainsString($source['names']['fr-FR'], $copy['names']['fr-FR']);
        $this->assertStringContainsString($source['linkRewrites']['fr-FR'], $copy['linkRewrites']['fr-FR']);
        $this->assertEquals(array_replace($source, [
            'productId' => $copyId,
            'enabled' => false,
            'names' => $copy['names'],
            'linkRewrites' => $copy['linkRewrites'],
        ]), $copy);
    }

    private function assertBulkIdsValidation(string $method, string $uri, array $extraData = []): void
    {
        $response = $this->requestApi($method, $uri, null, ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY, [
            'body' => json_encode((object) $extraData),
            'headers' => ['Content-Type' => 'application/json'],
        ]);
        $this->assertValidationErrors([
            ['propertyPath' => 'productIds', 'message' => 'This value should not be blank.'],
        ], $response);
        $response = $this->requestApi($method, $uri, ['productIds' => []] + $extraData, ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'productIds', 'message' => 'This value should not be blank.'],
        ], $response);
        $response = $this->requestApi($method, $uri, ['productIds' => ['3abc', 0]] + $extraData, ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'productIds[0]', 'message' => 'This value should be of type integer.'],
            ['propertyPath' => 'productIds[1]', 'message' => 'This value should be positive.'],
        ], $response);
    }

    private function createProduct(string $englishName, string $frenchName): int
    {
        $product = $this->createItem('/products', [
            'type' => ProductType::TYPE_STANDARD,
            'names' => [
                'en-US' => $englishName,
                'fr-FR' => $frenchName,
            ],
        ], ['product_write']);
        $this->assertArrayHasKey('productId', $product);
        $this->assertEquals($product, $this->getItem('/products/' . $product['productId'], ['product_read']));

        return $product['productId'];
    }
}
