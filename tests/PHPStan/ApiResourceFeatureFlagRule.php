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

namespace PsApiResourcesTest\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleError;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Requires the operations that rely on the CQRS classes or the grid of a page behind a feature flag to be experimental
 * while the flag is beta, then to declare the version that made it stable as minVersion (see FeatureFlagRegistry).
 *
 * @implements Rule<Class_>
 */
final class ApiResourceFeatureFlagRule implements Rule
{
    public function getNodeType(): string
    {
        return Class_::class;
    }

    /**
     * @param Class_ $node
     *
     * @return list<RuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $errors = [];
        foreach ($this->getOperations($node) as $operation) {
            foreach ($this->getFlags($operation) as $flag => [$source, $stability]) {
                if (FeatureFlagRegistry::BETA === $stability) {
                    if ($this->isExperimental($operation)) {
                        continue;
                    }
                    $identifier = 'apiResource.missingExperimental';
                    $expected = sprintf('the "%s" feature flag, still beta: declare experimentalOperation: true.', $flag);
                } elseif (version_compare($stability, FeatureFlagRegistry::OLDEST_SUPPORTED_CORE, '<=')) {
                    continue;
                } else {
                    $minVersion = $this->getOption($operation, 'minVersion');
                    if ($minVersion instanceof String_ && version_compare($minVersion->value, $stability, '>=')) {
                        continue;
                    }
                    $identifier = 'apiResource.missingMinVersion';
                    $expected = sprintf('the "%s" feature flag, contract stable since %s: declare \'minVersion\' => \'%s\' (or later) as a literal.', $flag, $stability, $stability);
                }

                $uriTemplate = $this->getNamedArgument($operation, 'uriTemplate');
                $errors[] = RuleErrorBuilder::message(sprintf(
                    'API operation %s%s uses %s, behind %s',
                    $operation->class instanceof Name ? $operation->class->getLast() : 'Operation',
                    $uriTemplate instanceof String_ ? ' ' . $uriTemplate->value : '',
                    $source,
                    $expected
                ))
                    ->identifier($identifier)
                    ->line($operation->getStartLine())
                    ->build();
            }
        }

        return $errors;
    }

    /**
     * @return array<string, array{string, string}> the class or grid behind each flag and its stability, indexed by flag
     */
    private function getFlags(New_ $operation): array
    {
        $flags = [];
        foreach (['CQRSCommand', 'CQRSQuery'] as $option) {
            $class = $this->getOption($operation, $option);
            if ($class instanceof ClassConstFetch && $class->class instanceof Name) {
                $flag = FeatureFlagRegistry::getFlagOfClass($class->class->toString());
                if (null !== $flag) {
                    $stability = FeatureFlagRegistry::getStability($flag, $class->class->toString());
                    // The most recent contract of the operation decides
                    if (!isset($flags[$flag]) || version_compare($stability, $flags[$flag][1], '>')) {
                        $flags[$flag] = [$class->class->getLast(), $stability];
                    }
                }
            }
        }

        $grid = $this->getOption($operation, 'gridDataFactory');
        $gridName = match (true) {
            $grid instanceof String_ => $grid->value,
            $grid instanceof ClassConstFetch && $grid->class instanceof Name => $grid->class->toString(),
            default => null,
        };
        if (null !== $gridName && null !== $flag = FeatureFlagRegistry::getFlagOfGrid($gridName)) {
            $flags[$flag] ??= [$gridName, FeatureFlagRegistry::getStability($flag, $gridName)];
        }

        return $flags;
    }

    private function isExperimental(New_ $operation): bool
    {
        $experimental = $this->getOption($operation, 'experimentalOperation');

        return $experimental instanceof ConstFetch && 'true' === $experimental->name->toLowerString();
    }

    /**
     * @return list<New_>
     */
    private function getOperations(Class_ $class): array
    {
        $operations = [];
        foreach ($class->attrGroups as $attrGroup) {
            foreach ($attrGroup->attrs as $attr) {
                if ($attr->name->getLast() !== 'ApiResource') {
                    continue;
                }

                foreach ($attr->args as $arg) {
                    if ($arg->name?->name !== 'operations' || !$arg->value instanceof Array_) {
                        continue;
                    }

                    foreach ($arg->value->items as $item) {
                        if ($item?->value instanceof New_) {
                            $operations[] = $item->value;
                        }
                    }
                }
            }
        }

        return $operations;
    }

    /**
     * An option is a named argument of the operation or one of its extraProperties.
     */
    private function getOption(New_ $operation, string $name): ?Expr
    {
        $argument = $this->getNamedArgument($operation, $name);
        if (null !== $argument) {
            return $argument;
        }

        $extraProperties = $this->getNamedArgument($operation, 'extraProperties');
        if ($extraProperties instanceof Array_) {
            foreach ($extraProperties->items as $item) {
                if ($item?->key instanceof String_ && $item->key->value === $name) {
                    return $item->value;
                }
            }
        }

        return null;
    }

    private function getNamedArgument(New_ $operation, string $name): ?Expr
    {
        foreach ($operation->args as $arg) {
            if ($arg instanceof Arg && $arg->name?->name === $name) {
                return $arg->value;
            }
        }

        return null;
    }
}
