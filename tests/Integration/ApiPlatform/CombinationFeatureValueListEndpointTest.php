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
    /**
     * Each value: its feature, then its text, different in each language
     */
    private const FIXTURE_VALUES = [
        'wood' => ['material', ['en-US' => 'Wood', 'fr-FR' => 'Bois']],
        'steel' => ['material', ['en-US' => 'Steel', 'fr-FR' => 'Acier']],
        'matte' => ['finish', ['en-US' => 'Matte', 'fr-FR' => 'Mat']],
    ];

    public static function setUpBeforeClass(): void
    {
        if (self::isVersionUnder('9.3.0')) {
            static::markTestSkipped('The combination feature values endpoints require PrestaShop 9.3.0');

            return;
        }

        parent::setUpBeforeClass();
        ProductResetter::resetProducts();
        self::createApiClient([
            'attribute_group_write',
            'attribute_write',
            'feature_value_read',
            'feature_value_write',
            'feature_write',
            'product_read',
            'product_write',
        ]);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        ProductResetter::resetProducts();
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
     * @return array<string, int>
     */
    public function testListFeatureValuesOfNewCombination(): array
    {
        $ids = [
            'material' => $this->createItem('/features', [
                'names' => ['en-US' => 'Material', 'fr-FR' => 'Matiere'],
                'shopIds' => [1],
            ], ['feature_write'])['featureId'],
            'finish' => $this->createItem('/features', [
                'names' => ['en-US' => 'Finish', 'fr-FR' => 'Finition'],
                'shopIds' => [1],
            ], ['feature_write'])['featureId'],
        ];
        foreach (self::FIXTURE_VALUES as $key => [$feature, $values]) {
            $ids[$key] = $this->createItem('/features/values', [
                'featureId' => $ids[$feature],
                'values' => $values,
            ], ['feature_value_write'])['featureValueId'];
        }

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
        $ids['productId'] = $product['productId'];
        $ids['combinationId'] = $generatedCombinations['newCombinationIds'][0];

        $this->assertSame([], $this->getItem(sprintf('/products/combinations/%d/feature-values', $ids['combinationId']), ['product_read']));

        // The query doesn't check the combination
        $this->assertSame([], $this->getItem('/products/combinations/999999/feature-values', ['product_read']));
        $this->getItem('/products/combinations/0/feature-values', ['product_read'], Response::HTTP_UNPROCESSABLE_ENTITY);

        return $ids;
    }

    /**
     * @depends testListFeatureValuesOfNewCombination
     *
     * @param array<string, int> $ids
     *
     * @return array<string, int>
     */
    public function testSetFeatureValues(array $ids): array
    {
        // The product has its own feature values, which the combination ones don't change
        $productFeatureValues = $this->updateItem(sprintf('/products/%d/feature-values', $ids['productId']), [
            'featureValues' => [
                ['featureId' => $ids['material'], 'featureValueId' => $ids['steel']],
            ],
        ], ['product_write']);

        $url = sprintf('/products/combinations/%d/feature-values', $ids['combinationId']);
        $featureValues = $this->updateItem($url, [
            'featureValues' => [
                ['featureId' => $ids['material'], 'featureValueId' => $ids['wood']],
                ['featureId' => $ids['finish'], 'featureValueId' => $ids['matte']],
            ],
        ], ['product_write']);
        // The locales of a value come in no guaranteed order
        $expected = [
            $this->expectedFeatureValue($ids, 'wood'),
            $this->expectedFeatureValue($ids, 'matte'),
        ];
        $this->assertEquals($expected, $featureValues);
        $this->assertEquals($expected, $this->getItem($url, ['product_read']));

        // Every value left out is removed
        $featureValues = $this->updateItem($url, [
            'featureValues' => [
                ['featureId' => $ids['finish'], 'featureValueId' => $ids['matte']],
            ],
        ], ['product_write']);
        $expected = [
            $this->expectedFeatureValue($ids, 'matte'),
        ];
        $this->assertEquals($expected, $featureValues);
        $this->assertEquals($expected, $this->getItem($url, ['product_read']));

        $this->assertEquals($productFeatureValues, $this->getItem(sprintf('/products/%d/feature-values', $ids['productId']), ['product_read']));

        return $ids;
    }

    /**
     * @depends testSetFeatureValues
     *
     * @param array<string, int> $ids
     */
    public function testSetInvalidFeatureValues(array $ids): void
    {
        $url = sprintf('/products/combinations/%d/feature-values', $ids['combinationId']);
        $expected = $this->getItem($url, ['product_read']);

        // An unknown id of the body answers 404
        $this->updateItem($url, ['featureValues' => [['featureId' => $ids['material'], 'featureValueId' => 99999]]], ['product_write'], Response::HTTP_NOT_FOUND);
        $this->updateItem($url, ['featureValues' => [['featureId' => 99999, 'featureValueId' => $ids['wood']]]], ['product_write'], Response::HTTP_NOT_FOUND);
        // A value of another feature, or the same value twice, answers 422
        $this->updateItem($url, ['featureValues' => [['featureId' => $ids['finish'], 'featureValueId' => $ids['wood']]]], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->updateItem($url, ['featureValues' => [
            ['featureId' => $ids['material'], 'featureValueId' => $ids['wood']],
            ['featureId' => $ids['material'], 'featureValueId' => $ids['wood']],
        ]], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);

        // The list and its items are validated before the command is built
        $response = $this->updateItem($url, ['featureValues' => []], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'featureValues', 'message' => 'This value should not be blank.'],
        ], $response);
        $response = $this->updateItem($url, ['featureValues' => [['featureId' => 0], ['featureId' => $ids['material'], 'featureValueId' => -3]]], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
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
        $this->updateItem($url, ['featureValues' => [['featureId' => 'abc', 'featureValueId' => $ids['wood']]]], ['product_write'], Response::HTTP_BAD_REQUEST);

        // The command would write custom values into the shared text of the value
        $woodValue = $this->getItem(sprintf('/features/values/%d', $ids['wood']), ['feature_value_read']);
        $response = $this->updateItem($url, ['featureValues' => [
            ['featureId' => $ids['material'], 'featureValueId' => $ids['wood'], 'custom_values' => [1 => 'Overwritten']],
        ]], ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'featureValues[0].custom_values', 'message' => 'This value should be null.'],
        ], $response);
        $this->assertEquals($woodValue, $this->getItem(sprintf('/features/values/%d', $ids['wood']), ['feature_value_read']));

        // Nothing changed
        $this->assertEquals($expected, $this->getItem($url, ['product_read']));
    }

    /**
     * @depends testSetFeatureValues
     *
     * @param array<string, int> $ids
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

    /**
     * @depends testListFeatureValuesOfNewCombination
     *
     * @param array<string, int> $ids
     */
    public function testWriteFeatureValuesOfUnknownCombination(array $ids): void
    {
        $body = ['featureValues' => [['featureId' => $ids['material'], 'featureValueId' => $ids['wood']]]];
        $this->updateItem('/products/combinations/0/feature-values', $body, ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->deleteItem('/products/combinations/0/feature-values', ['product_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        // Unlike the GET, the commands check the combination
        $this->updateItem('/products/combinations/999999/feature-values', $body, ['product_write'], Response::HTTP_NOT_FOUND);
        $this->deleteItem('/products/combinations/999999/feature-values', ['product_write'], Response::HTTP_NOT_FOUND);
    }

    /**
     * @param array<string, int> $ids
     */
    private function expectedFeatureValue(array $ids, string $valueKey): array
    {
        [$feature, $values] = self::FIXTURE_VALUES[$valueKey];

        return [
            'combinationId' => $ids['combinationId'],
            'featureId' => $ids[$feature],
            'featureValueId' => $ids[$valueKey],
            'custom' => false,
            'values' => $values,
        ];
    }
}
