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

namespace PsApiResourcesTest\Unit\PHPStan;

use PHPUnit\Framework\TestCase;
use PsApiResourcesTest\PHPStan\FeatureFlagRegistry;

final class FeatureFlagRegistryTest extends TestCase
{
    public function testRegistryIdenticalToTheCore(): void
    {
        $this->assertSame(['errors' => [], 'notices' => []], FeatureFlagRegistry::compareWithCore($this->buildXml()));
    }

    public function testDifferencesWithTheCoreAreReported(): void
    {
        $result = FeatureFlagRegistry::compareWithCore($this->buildXml(['discount' => 'stable', 'country' => 'beta', 'brand_new' => 'beta', 'tag' => null]));

        $this->assertCount(3, $result['errors']);
        $errors = implode("\n", $result['errors']);
        $this->assertStringContainsString('"discount" is now stable', $errors);
        $this->assertStringContainsString('"country" is beta in the core', $errors);
        $this->assertStringContainsString('"brand_new" (beta) is missing', $errors);
        $this->assertCount(1, $result['notices']);
        $this->assertStringContainsString('"tag" was removed', $result['notices'][0]);
    }

    public function testXmlWithoutFlagIsAnError(): void
    {
        $this->assertCount(1, FeatureFlagRegistry::compareWithCore('<entity_feature_flag><entities/></entity_feature_flag>')['errors']);
    }

    /**
     * @param array<string, string|null> $overrides stability by flag, null to remove the flag
     */
    private function buildXml(array $overrides = []): string
    {
        $flags = array_map(
            fn (array $definition) => FeatureFlagRegistry::BETA === $definition['stability'] ? 'beta' : 'stable',
            FeatureFlagRegistry::FLAGS
        );
        $xml = '';
        foreach (array_filter(array_replace($flags, $overrides)) as $name => $stability) {
            $xml .= sprintf('<feature_flag name="%s" stability="%s"/>', $name, $stability);
        }

        return '<entity_feature_flag><entities>' . $xml . '</entities></entity_feature_flag>';
    }
}
