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
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleError;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Requires every integer list (`@var int[]`) of an #[ApiResource] with a write operation to validate
 * each element with Assert\All([new Assert\Sequentially([new Assert\Type(...), new Assert\Positive()])]).
 *
 * The commands cast the ids with (int), so an unchecked "3abc" acts on entity 3. Sequentially stops at
 * the type violation: since symfony/validator 6.4.53 Positive also reports a non-numeric string, and a
 * plain list would answer both violations. Validation groups go on Sequentially, not on All: a nested
 * composite already holds the Default group, and All refuses it when its own groups differ.
 *
 * @implements Rule<Class_>
 */
final class ApiResourceIntegerListRule implements Rule
{
    private const WRITE_OPERATION_PATTERN = '/^(CQRS(Create|Update|PartialUpdate|Delete)\w*|Post|Put|Patch|Delete)$/';

    private const INTEGER_LIST_PATTERN = '/@var\s+(\?)?(int\[\]|list<int>|array<\w+,\s*int>)(\|null)?\s/';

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
        if (!$this->hasWriteOperation($node)) {
            return [];
        }

        $errors = [];
        foreach ($node->getProperties() as $property) {
            $docComment = $property->getDocComment()?->getText() ?? '';
            if (!preg_match(self::INTEGER_LIST_PATTERN, $docComment . ' ')) {
                continue;
            }

            $propertyName = $property->props[0]->name->toString();
            $all = $this->findAttribute($property->attrGroups, 'All');
            $sequentially = $all ? $this->getSequentially($all) : null;

            if (null === $sequentially || !$this->checksTypeThenSign($sequentially)) {
                $errors[] = RuleErrorBuilder::message(sprintf(
                    'Integer list $%s must validate each element with #[Assert\All([new Assert\Sequentially([new Assert\Type(\'integer\'), new Assert\Positive()])])].',
                    $propertyName
                ))
                    ->identifier('apiResource.integerListConstraint')
                    ->line($property->getStartLine())
                    ->build();

                continue;
            }

            if (null !== $this->getNamedArgument($all->args, 'groups')) {
                $errors[] = RuleErrorBuilder::message(sprintf(
                    'Integer list $%s: put the validation groups on Assert\Sequentially, not on Assert\All (All refuses the Default group of the nested composite).',
                    $propertyName
                ))
                    ->identifier('apiResource.integerListGroups')
                    ->line($property->getStartLine())
                    ->build();
            }
        }

        return $errors;
    }

    private function hasWriteOperation(Class_ $class): bool
    {
        $apiResource = $this->findAttribute($class->attrGroups, 'ApiResource');
        $operations = $apiResource ? $this->getNamedArgument($apiResource->args, 'operations')?->value : null;
        if (!$operations instanceof Array_) {
            return false;
        }

        foreach ($operations->items as $item) {
            if ($item?->value instanceof New_
                && $item->value->class instanceof Name
                && preg_match(self::WRITE_OPERATION_PATTERN, $item->value->class->getLast())
            ) {
                return true;
            }
        }

        return false;
    }

    private function getSequentially(Attribute $all): ?New_
    {
        $constraints = $this->getNamedArgument($all->args, 'constraints') ?? ($all->args[0] ?? null);
        if (!$constraints instanceof Arg || !$constraints->value instanceof Array_ || count($constraints->value->items) !== 1) {
            return null;
        }

        $nested = $constraints->value->items[0]?->value;

        return $nested instanceof New_ && $this->isNamed($nested, 'Sequentially') ? $nested : null;
    }

    private function checksTypeThenSign(New_ $sequentially): bool
    {
        $constraints = $this->getNamedArgument($sequentially->args, 'constraints') ?? ($sequentially->args[0] ?? null);
        if (!$constraints instanceof Arg || !$constraints->value instanceof Array_) {
            return false;
        }

        $typeChecked = false;
        foreach ($constraints->value->items as $item) {
            $constraint = $item?->value;
            if (!$constraint instanceof New_) {
                continue;
            }
            if ($this->isNamed($constraint, 'Type')) {
                $typeChecked = true;
            } elseif ($this->isNamed($constraint, 'Positive') || $this->isNamed($constraint, 'PositiveOrZero')) {
                return $typeChecked;
            }
        }

        return false;
    }

    /**
     * @param Node\AttributeGroup[] $attrGroups
     */
    private function findAttribute(array $attrGroups, string $shortName): ?Attribute
    {
        foreach ($attrGroups as $attrGroup) {
            foreach ($attrGroup->attrs as $attr) {
                if ($attr->name->getLast() === $shortName) {
                    return $attr;
                }
            }
        }

        return null;
    }

    private function isNamed(New_ $new, string $shortName): bool
    {
        return $new->class instanceof Name && $new->class->getLast() === $shortName;
    }

    /**
     * @param array<Arg|Node\VariadicPlaceholder> $args
     */
    private function getNamedArgument(array $args, string $name): ?Arg
    {
        foreach ($args as $arg) {
            if ($arg instanceof Arg && $arg->name?->name === $name) {
                return $arg;
            }
        }

        return null;
    }
}
