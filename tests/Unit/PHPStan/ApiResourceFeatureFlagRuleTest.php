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

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PsApiResourcesTest\PHPStan\ApiResourceFeatureFlagRule;

/**
 * @extends RuleTestCase<ApiResourceFeatureFlagRule>
 */
final class ApiResourceFeatureFlagRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new ApiResourceFeatureFlagRule();
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/phpstan-test.neon'];
    }

    public function testOperationsBehindAFeatureFlagAreReported(): void
    {
        $beta = 'behind the "%s" feature flag, still beta: declare experimentalOperation: true.';
        $country = 'behind the "country" feature flag, contract stable since 9.2.0: declare \'minVersion\' => \'9.2.0\' (or later) as a literal.';

        $this->analyse([__DIR__ . '/Fixture/feature_flags.php'], [
            ['API operation CQRSDelete /discounts/{discountId} uses DeleteDiscountCommand, ' . sprintf($beta, 'discount'), 49],
            ['API operation PaginatedList /discounts uses prestashop.core.grid.data.factory.discount, ' . sprintf($beta, 'discount'), 53],
            // The query decides, the contract of the delete command is older
            ['API operation CQRSDelete /countries/{countryId} uses GetCountryForEditing, ' . $country, 63],
            ['API operation CQRSGet /carriers/available uses GetAvailableCarriers, ' . sprintf($beta, 'improved_shipment'), 72],
        ]);
    }

    public function testClassWithoutApiResourceIsIgnored(): void
    {
        $this->analyse([__DIR__ . '/Fixture/skip_no_attribute.php'], []);
    }
}
