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

use PsApiResourcesTest\Rector\ApiResourceBooleanFieldsRector;
use PsApiResourcesTest\Rector\ApiResourceScalarTypesRector;
use PsApiResourcesTest\Rector\ApiResourceUriTemplateRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src/ApiPlatform/Resources',
    ])
    ->withAutoloadPaths([
        __DIR__ . '/tests/Rector',
    ])
    ->withSkip([
        ApiResourceUriTemplateRector::class => [
            // The positions belong to the category (/categories/{categoryId}/products/positions), the resource is a product one
            __DIR__ . '/src/ApiPlatform/Resources/Product/ProductPosition.php',
        ],
        // Skip standard rector rules if you only want to run custom rules
    ])
    ->withRules([
        ApiResourceUriTemplateRector::class,
        ApiResourceBooleanFieldsRector::class,
        ApiResourceScalarTypesRector::class,
    ]);
