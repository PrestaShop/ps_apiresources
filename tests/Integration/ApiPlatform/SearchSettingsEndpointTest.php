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

class SearchSettingsEndpointTest extends ApiTestCase
{
    private const TABLES = ['configuration', 'configuration_lang'];

    private const UPDATED_SETTINGS = [
        'automaticIndexing' => false,
        'searchWithinWord' => true,
        'searchExactEndMatch' => true,
        'fuzzySearch' => false,
        'fuzzyMaxWords' => 6,
        'fuzzyMaxDifference' => 4,
        'maxWordLength' => 20,
        'minWordLength' => 2,
        'blacklistedWords' => [
            'en-US' => 'the|of|at',
            'fr-FR' => 'le|la|les',
        ],
        'productNameWeight' => 9,
        'referenceWeight' => 8,
        'shortDescriptionWeight' => 7,
        'descriptionWeight' => 6,
        'categoryWeight' => 5,
        'brandWeight' => 4,
        'tagsWeight' => 3,
        'attributesWeight' => 2,
        'featuresWeight' => 1,
    ];

    public static function setUpBeforeClass(): void
    {
        // GetSearchSettings and UpdateSearchSettingsCommand only exist since PrestaShop 9.3.0
        if (self::isVersionUnder('9.3.0')) {
            static::markTestSkipped('The search settings endpoints require PrestaShop 9.3.0.');

            return;
        }

        // Restored before the parent setup, which changes the configuration the API needs
        DatabaseDump::restoreTables(self::TABLES);
        parent::setUpBeforeClass();
        self::createApiClient(['search_read', 'search_write']);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        DatabaseDump::restoreTables(self::TABLES);
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'get endpoint' => ['GET', '/search-settings'];
        yield 'partial update endpoint' => ['PATCH', '/search-settings'];
    }

    public function testGetSearchSettings(): void
    {
        $settings = $this->getItem('/search-settings', ['search_read']);

        // The values depend on the installation: the test asserts the format, the update tests the values
        $this->assertEqualsCanonicalizing(array_keys(self::UPDATED_SETTINGS), array_keys($settings));
        foreach (self::UPDATED_SETTINGS as $setting => $value) {
            if ('blacklistedWords' === $setting) {
                $this->assertEqualsCanonicalizing(['en-US', 'fr-FR'], array_keys($settings[$setting]));
                array_map([$this, 'assertIsString'], $settings[$setting]);
                continue;
            }
            $this->assertSame(get_debug_type($value), get_debug_type($settings[$setting]), $setting);
        }
    }

    /**
     * @depends testGetSearchSettings
     */
    public function testUpdateSearchSettings(): void
    {
        $settings = $this->partialUpdateItem('/search-settings', self::UPDATED_SETTINGS, ['search_write']);
        $this->assertEquals(self::UPDATED_SETTINGS, $settings);
        $this->assertEquals(self::UPDATED_SETTINGS, $this->getItem('/search-settings', ['search_read']));
    }

    /**
     * @depends testUpdateSearchSettings
     */
    public function testPartialUpdateSearchSettings(): void
    {
        $expectedSettings = array_replace(self::UPDATED_SETTINGS, [
            'automaticIndexing' => true,
            'fuzzyMaxWords' => 0,
            'brandWeight' => 12,
            // Only the languages sent are updated
            'blacklistedWords' => [
                'en-US' => 'the|of|at',
                'fr-FR' => 'du|des',
            ],
        ]);

        $settings = $this->partialUpdateItem('/search-settings', [
            'automaticIndexing' => true,
            'fuzzyMaxWords' => 0,
            'brandWeight' => 12,
            'blacklistedWords' => ['fr-FR' => 'du|des'],
        ], ['search_write']);
        $this->assertEquals($expectedSettings, $settings);
        $this->assertEquals($expectedSettings, $this->getItem('/search-settings', ['search_read']));
    }

    /**
     * @depends testPartialUpdateSearchSettings
     */
    public function testInvalidSearchSettings(): void
    {
        $settingsBefore = $this->getItem('/search-settings', ['search_read']);

        $response = $this->partialUpdateItem('/search-settings', [
            'fuzzyMaxWords' => -1,
            'fuzzyMaxDifference' => -1,
            'maxWordLength' => -1,
            'minWordLength' => -1,
            'blacklistedWords' => ['en-US' => 'the|<script>'],
            'productNameWeight' => -1,
            'featuresWeight' => -3,
        ], ['search_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $positiveOrZero = 'This value should be either positive or zero.';
        $this->assertValidationErrors([
            ['propertyPath' => 'fuzzyMaxWords', 'message' => $positiveOrZero],
            ['propertyPath' => 'fuzzyMaxDifference', 'message' => $positiveOrZero],
            ['propertyPath' => 'maxWordLength', 'message' => $positiveOrZero],
            ['propertyPath' => 'minWordLength', 'message' => $positiveOrZero],
            ['propertyPath' => 'blacklistedWords[en-US]', 'message' => '"the|<script>" is invalid'],
            ['propertyPath' => 'productNameWeight', 'message' => $positiveOrZero],
            ['propertyPath' => 'featuresWeight', 'message' => $positiveOrZero],
        ], $response);

        // Nothing was saved
        $this->assertEquals($settingsBefore, $this->getItem('/search-settings', ['search_read']));
    }
}
