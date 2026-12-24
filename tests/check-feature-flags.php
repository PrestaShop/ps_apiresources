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

// Usage: php tests/check-feature-flags.php <path or URL of the feature_flag.xml of the core develop branch>

use PsApiResourcesTest\PHPStan\FeatureFlagRegistry;

require_once __DIR__ . '/PHPStan/FeatureFlagRegistry.php';

$xml = isset($argv[1]) ? file_get_contents($argv[1]) : false;
if (false === $xml) {
    fwrite(STDERR, 'Usage: php tests/check-feature-flags.php <path or URL of feature_flag.xml>' . PHP_EOL);
    exit(2);
}

$result = FeatureFlagRegistry::compareWithCore($xml);
foreach ($result['notices'] as $notice) {
    echo '::notice::' . $notice . PHP_EOL;
}
foreach ($result['errors'] as $error) {
    echo '::error file=tests/PHPStan/FeatureFlagRegistry.php::' . $error . PHP_EOL;
}
echo sprintf('%d error(s), %d notice(s)', count($result['errors']), count($result['notices'])) . PHP_EOL;

exit([] === $result['errors'] ? 0 : 1);
