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
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleError;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Requires every identifier of an operation URI ({productId}, {customerGroupId}, ...) to carry
 * the requirement '\d+', set on the operation or on its #[ApiResource].
 *
 * Without it the placeholder matches any string, which is cast to an integer: /x/1abc reaches
 * entity 1, /x/abc or /x/0 reaches the id value object and answers 500, and the constrained
 * operations of the same URI answer 405 instead of 404 (.ai/CONTEXT.md, URI conventions).
 *
 * @implements Rule<Class_>
 */
final class ApiResourceIdRequirementRule implements Rule
{
    private const ID_PLACEHOLDER = '/\{([a-zA-Z]+Id)\}/';

    private const ID_REQUIREMENT = '\d+';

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
        foreach ($this->getApiResources($node) as $apiResource) {
            $resourceRequirements = $this->getRequirements($this->getNamedArgument($apiResource->args, 'requirements'));
            if (null === $resourceRequirements) {
                // Not a literal array, cannot be checked statically
                continue;
            }

            foreach ($this->getOperations($apiResource) as $operation) {
                $uriTemplate = $this->getNamedArgument($operation->args, 'uriTemplate')?->value;
                if (!$uriTemplate instanceof String_ || !preg_match_all(self::ID_PLACEHOLDER, $uriTemplate->value, $matches)) {
                    continue;
                }

                $operationRequirements = $this->getRequirements($this->getNamedArgument($operation->args, 'requirements'));
                if (null === $operationRequirements) {
                    continue;
                }
                $requirements = array_merge($resourceRequirements, $operationRequirements);

                foreach (array_unique($matches[1]) as $placeholder) {
                    if (($requirements[$placeholder] ?? null) === self::ID_REQUIREMENT) {
                        continue;
                    }

                    $operationName = $operation->class instanceof Name ? $operation->class->getLast() : 'Operation';
                    $errors[] = RuleErrorBuilder::message(sprintf(
                        'API operation %s %s: identifier {%s} must carry requirements: [\'%s\' => \'\d+\'].',
                        $operationName,
                        $uriTemplate->value,
                        $placeholder,
                        $placeholder
                    ))
                        ->identifier('apiResource.idRequirement')
                        ->line($operation->getStartLine())
                        ->build();
                }
            }
        }

        return $errors;
    }

    /**
     * @return list<Attribute>
     */
    private function getApiResources(Class_ $class): array
    {
        $apiResources = [];
        foreach ($class->attrGroups as $attrGroup) {
            foreach ($attrGroup->attrs as $attr) {
                if ($attr->name->getLast() === 'ApiResource') {
                    $apiResources[] = $attr;
                }
            }
        }

        return $apiResources;
    }

    /**
     * @return list<New_>
     */
    private function getOperations(Attribute $apiResource): array
    {
        $operations = $this->getNamedArgument($apiResource->args, 'operations')?->value;
        if (!$operations instanceof Array_) {
            return [];
        }

        $news = [];
        foreach ($operations->items as $item) {
            if ($item?->value instanceof New_) {
                $news[] = $item->value;
            }
        }

        return $news;
    }

    /**
     * Requirements of a literal array, an empty array when the argument is absent, null when
     * they cannot be read statically.
     *
     * @return array<string, string>|null
     */
    private function getRequirements(?Arg $requirements): ?array
    {
        if (null === $requirements) {
            return [];
        }
        if (!$requirements->value instanceof Array_) {
            return null;
        }

        $values = [];
        foreach ($requirements->value->items as $item) {
            if ($item?->key instanceof String_ && $item->value instanceof String_) {
                $values[$item->key->value] = $item->value->value;
            }
        }

        return $values;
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
