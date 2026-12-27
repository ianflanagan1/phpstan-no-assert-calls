<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoAssertCalls;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Node\Printer\ExprPrinter;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports every call of assert(): PHPStan takes its condition as true from then on, and PHP may not
 * run it at all (zend.assertions=-1), so it claims a type that nothing checks.
 *
 * @implements Rule<FuncCall>
 */
final readonly class NoAssertCallsRule implements Rule
{
    private const string NO_THROW = "Don't replace it with a check that throws.";

    public function __construct(
        private ReflectionProvider $reflectionProvider,
        private ExprPrinter $exprPrinter,
    ) {
    }

    #[Override]
    public function getNodeType(): string
    {
        return FuncCall::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        if (
            !$node->name instanceof Name
            || $node->isFirstClassCallable()
            || $this->reflectionProvider->resolveFunctionName($node->name, $scope) !== 'assert'
        ) {
            return [];
        }

        $args = $node->getArgs();

        if ($args === []) {
            return [];
        }

        $condition = $this->exprPrinter->printExpr($args[0]->value);

        return [
            RuleErrorBuilder::message(sprintf(
                "PHPStan can't prove `%s`, so this `assert()` claims it unchecked, and PHP may not run it at all (`zend.assertions=-1`).",
                $condition,
            ))
                ->identifier('assert.call')
                ->tip(
                    "If the value comes from this project's code, give that code a type that says it "
                    . "(a parameter's `@param`, a function's `@return`, a property's `@var`), which PHPStan checks, "
                    . 'and delete the `assert()`. If it comes from outside the program, check it in the factory method '
                    . 'that parses it, and return a Result. ' . self::NO_THROW,
                )
                ->build(),
        ];
    }
}
