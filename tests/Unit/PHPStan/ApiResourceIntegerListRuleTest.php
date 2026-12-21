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
use PsApiResourcesTest\PHPStan\ApiResourceIntegerListRule;

/**
 * @extends RuleTestCase<ApiResourceIntegerListRule>
 */
final class ApiResourceIntegerListRuleTest extends RuleTestCase
{
    private const CONSTRAINT_MESSAGE = 'Integer list $%s must validate each element with #[Assert\All([new Assert\Sequentially([new Assert\Type(\'integer\'), ...])])].';
    private const SIGN_MESSAGE = 'Id list $%s must check the sign of each element after its type: new Assert\Positive() (or PositiveOrZero when the core gives 0 a meaning) in Assert\Sequentially.';

    protected function getRule(): Rule
    {
        return new ApiResourceIntegerListRule();
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/phpstan-test.neon'];
    }

    public function testIntegerListsOfWritableResources(): void
    {
        $this->analyse(
            [__DIR__ . '/Fixture/integer_lists.php'],
            [
                [sprintf(self::CONSTRAINT_MESSAGE, 'uncheckedIds'), 60],
                [sprintf(self::CONSTRAINT_MESSAGE, 'plainAllIds'), 66],
                [sprintf(self::CONSTRAINT_MESSAGE, 'untypedIds'), 72],
                [
                    'Integer list $groupedAllIds: put the validation groups on Assert\Sequentially, not on Assert\All (All refuses the Default group of the nested composite).',
                    78,
                ],
                [sprintf(self::CONSTRAINT_MESSAGE, 'stringTypedIds'), 84],
                [sprintf(self::SIGN_MESSAGE, 'unsignedIds'), 90],
                [sprintf(self::SIGN_MESSAGE, 'signBeforeTypeIds'), 96],
                [sprintf(self::CONSTRAINT_MESSAGE, 'uncheckedDeltas'), 116],
            ]
        );
    }

    public function testClassWithoutApiResourceIsIgnored(): void
    {
        $this->analyse([__DIR__ . '/Fixture/skip_no_attribute.php'], []);
    }
}
