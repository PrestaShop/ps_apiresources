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

class CombinationFeatureValueListEndpointTest extends ApiTestCase
{
    public static function setUpBeforeClass(): void
    {
        if (self::isVersionUnder('9.3.0')) {
            static::markTestSkipped('The combination feature values endpoints require PrestaShop 9.3.0');

            return;
        }

        // The fixture features: a feature deleted by an earlier test class takes its values with it. Restored before
        // the parent installs fr-FR, which copies the values in it
        self::resetTables();
        parent::setUpBeforeClass();
        ProductResetter::resetProducts();
        self::createApiClient(['attribute_group_write', 'attribute_write', 'product_read', 'product_write']);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        ProductResetter::resetProducts();
        self::resetTables();
    }

    protected static function resetTables(): void
    {
        DatabaseDump::restoreTables([
            'attribute',
            'attribute_group',
            'attribute_group_lang',
            'attribute_group_shop',
            'attribute_lang',
            'attribute_shop',
            'feature',
            'feature_lang',
            'feature_shop',
            'feature_value',
            'feature_value_lang',
        ]);
    }

    public static function getProtectedEndpoints(): iterable
    {
        // Yielded unconditionally: the providers are resolved before setUpBeforeClass skips the class on older cores
        yield 'list combination feature values endpoint' => ['GET', '/products/combinations/1/feature-values'];
        yield 'set combination feature values endpoint' => ['PUT', '/products/combinations/1/feature-values'];
        yield 'remove all combination feature values endpoint' => ['DELETE', '/products/combinations/1/feature-values'];
    }

    /**
     * @return array{productId: int, combinationId: int}
     */
    public function testListFeatureValuesOfNewCombination(): array
    {
        $attributeGroup = $this->createItem('/attributes/groups', [
            'names' => ['en-US' => 'Flavor', 'fr-FR' => 'Parfum'],
            'publicNames' => ['en-US' => 'Flavor', 'fr-FR' => 'Parfum'],
            'type' => 'select',
            'shopIds' => [1],
        ], ['attribute_group_write']);
        $attribute = $this->createItem('/attributes/attributes', [
            'names' => ['en-US' => 'Vanilla', 'fr-FR' => 'Vanille'],
            'attributeGroupId' => $attributeGroup['attributeGroupId'],
            'color' => '',
            'shopIds' => [1],
        ], ['attribute_write']);
        $product = $this->createItem('/products', [
            'type' => ProductType::TYPE_COMBINATIONS,
            'names' => ['en-US' => 'product with combination features', 'fr-FR' => 'produit avec caracteristiques de declinaison'],
        ], ['product_write']);
        $generatedCombinations = $this->createItem(sprintf('/products/%d/generate-combinations', $product['productId']), [
            'groupedAttributes' => [
                [
                    'attributeGroupId' => $attributeGroup['attributeGroupId'],
                    'attributeIds' => [$attribute['attributeId']],
                ],
            ],
        ], ['product_write']);
        $combinationId = $generatedCombinations['newCombinationIds'][0];

        $this->assertSame([], $this->getItem(sprintf('/products/combinations/%d/feature-values', $combinationId), ['product_read']));

        // The query doesn't check the combination
        $this->assertSame([], $this->getItem('/products/combinations/999999/feature-values', ['product_read']));
        $this->getItem('/products/combinations/0/feature-values', ['product_read'], Response::HTTP_UNPROCESSABLE_ENTITY);

        return ['productId' => $product['productId'], 'combinationId' => $combinationId];
    }

    /**
     * @depends testListFeatureValuesOfNewCombination
     *
     * @param array{productId: int, combinationId: int} $ids
     *
     * @return array{productId: int, combinationId: int}
     */
    public function testSetFeatureValues(array $ids): array
    {
        // The product has its own feature values, which the combination ones don't change
        $productFeatureValues = $this->updateItem(sprintf('/products/%d/feature-values', $ids['productId']), [
            'featureValues' => [
                ['featureId' => 1, 'featureValueId' => 4],
            ],
        ], ['product_write']);

        $url = sprintf('/products/combinations/%d/feature-values', $ids['combinationId']);
        $featureValues = $this->updateItem($url, [
            'featureValues' => [
                ['featureId' => 1, 'featureValueId' => 3],
                ['featureId' => 2, 'featureValueId' => 8],
            ],
        ], ['product_write']);
        // The locales of a value come in no guaranteed order
        $expected = [
            $this->expectedFeatureValue($ids['combinationId'], 1, 3, 'Ceramic'),
            $this->expectedFeatureValue($ids['combinationId'], 2, 8, 'Short sleeves'),
        ];
        $this->assertEquals($expected, $featureValues);
        $this->assertEquals($expected, $this->getItem($url, ['product_read']));

        // Every value left out is removed
        $featureValues = $this->updateItem($url, [
            'featureValues' => [
                ['featureId' => 2, 'featureValueId' => 8],
            ],
        ], ['product_write']);
        $expected = [
            $this->expectedFeatureValue($ids['combinationId'], 2, 8, 'Short sleeves'),
        ];
        $this->assertEquals($expected, $featureValues);
        $this->assertEquals($expected, $this->getItem($url, ['product_read']));

        $this->assertEquals($productFeatureValues, $this->getItem(sprintf('/products/%d/feature-values', $ids['productId']), ['product_read']));

        return $ids;
    }

    /**
     * @depends testSetFeatureValues
     *
     * @param array{productId: int, combinationId: int} $ids
     */
    public function testSetInvalidFeatureValues(array $ids): void
    {
        $url = sprintf('/products/combinations/%d/feature-values', $ids['combinationId']);
        $expected = $this->getItem($url, ['product_read']);

        // An unknown id of the body answers 404
        $this->updateItem($url, ['featureValues' => [['featureId' => 1, 'featureValueId' => 99999]]], ['product_write'], Response::HTTP_NOT_FOUND);
        $this->updateItem($url, ['featureValues' => [['featureId' => 99999, 'featureValueId' => 3]]], ['product_write'], Response::HTTP_NOT_FOUND);
        // A value of another feature, or the same value twice, answers 422
        $this->updateItem($url, ['featureValues' => [['featureId' => 2, 'featureValueId' => 3]]], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->updateItem($url, ['featureValues' => [
            ['featureId' => 1, 'featureValueId' => 3],
            ['featureId' => 1, 'featureValueId' => 3],
        ]], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);

        // The list and its items are validated before the command is built
        $response = $this->updateItem($url, ['featureValues' => []], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'featureValues', 'message' => 'This value should not be blank.'],
        ], $response);
        $response = $this->updateItem($url, ['featureValues' => [['featureId' => 0], ['featureId' => 1, 'featureValueId' => -3]]], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'featureValues[0].featureId', 'message' => 'This value should be positive.'],
            ['propertyPath' => 'featureValues[0].featureValueId', 'message' => 'This value should not be null.'],
            ['propertyPath' => 'featureValues[1].featureValueId', 'message' => 'This value should be positive.'],
        ], $response);
        // A missing list and an explicit null give the same violation
        foreach ([[], ['featureValues' => null]] as $body) {
            $response = $this->requestApi('PUT', $url, null, ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY, ['body' => json_encode((object) $body), 'headers' => ['Content-Type' => 'application/json']]);
            $this->assertValidationErrors([
                ['propertyPath' => 'featureValues', 'message' => 'This value should not be blank.'],
            ], $response);
        }
        // A wrong type is refused by the serializer
        $this->updateItem($url, ['featureValues' => [['featureId' => 'abc', 'featureValueId' => 3]]], ['product_write'], Response::HTTP_BAD_REQUEST);

        // Nothing changed
        $this->assertEquals($expected, $this->getItem($url, ['product_read']));
    }

    /**
     * @depends testSetFeatureValues
     *
     * @param array{productId: int, combinationId: int} $ids
     */
    public function testRemoveAllFeatureValues(array $ids): void
    {
        $productFeatureValues = $this->getItem(sprintf('/products/%d/feature-values', $ids['productId']), ['product_read']);
        $url = sprintf('/products/combinations/%d/feature-values', $ids['combinationId']);

        $this->assertSame([], $this->deleteItem($url, ['product_write'], Response::HTTP_OK));
        $this->assertSame([], $this->getItem($url, ['product_read']));

        // The feature values of the product are kept
        $this->assertEquals($productFeatureValues, $this->getItem(sprintf('/products/%d/feature-values', $ids['productId']), ['product_read']));
    }

    public function testWriteFeatureValuesOfUnknownCombination(): void
    {
        $this->updateItem('/products/combinations/0/feature-values', ['featureValues' => [['featureId' => 1, 'featureValueId' => 3]]], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->deleteItem('/products/combinations/0/feature-values', ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        // Unlike the GET, the commands check the combination
        $this->updateItem('/products/combinations/999999/feature-values', ['featureValues' => [['featureId' => 1, 'featureValueId' => 3]]], ['product_write'], Response::HTTP_NOT_FOUND);
        $this->deleteItem('/products/combinations/999999/feature-values', ['product_write'], Response::HTTP_NOT_FOUND);
    }

    private function expectedFeatureValue(int $combinationId, int $featureId, int $featureValueId, string $value): array
    {
        return [
            'combinationId' => $combinationId,
            'featureId' => $featureId,
            'featureValueId' => $featureValueId,
            'custom' => false,
            'values' => ['en-US' => $value, 'fr-FR' => $value],
        ];
    }
}
