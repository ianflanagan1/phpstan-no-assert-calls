<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoAssertCalls;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Node\Printer\ExprPrinter;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\NeverType;
use PHPStan\Type\Type;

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

        $condition = $args[0]->value;
        $printed = $this->exprPrinter->printExpr($condition);

        $error = $scope->getType($condition)->isTrue()->yes()
            ? RuleErrorBuilder::message(sprintf('`assert()` claims `%s`, which PHPStan already proves.', $printed))
                ->tip('Delete the `assert()` call.')
            : RuleErrorBuilder::message(sprintf(
                "PHPStan can't prove `%s`, so this `assert()` claims it unchecked, and PHP may not run it at all (`zend.assertions=-1`).",
                $printed,
            ))
                ->tip(self::unprovenTip($condition, $scope) . ' ' . self::NO_THROW);

        return [$error->identifier('assert.call')->build()];
    }

    private static function unprovenTip(Expr $condition, Scope $scope): string
    {
        $assertedScope = $scope->filterByTruthyValue($condition);

        foreach (self::parameterNames($scope) as $name) {
            $narrowed = self::narrowedType(new Variable($name), $scope, $assertedScope);

            if ($narrowed !== null) {
                return sprintf(
                    'Give `$%1$s` a type that says it, such as the PHPDoc `@param %2$s $%1$s`, which PHPStan checks '
                    . 'at every call, and delete the `assert()`.',
                    $name,
                    $narrowed->toPhpDocNode(),
                );
            }
        }

        return "If the value comes from this project's code, give that code a type that says it "
            . "(a parameter's `@param`, a function's `@return`, a property's `@var`), which PHPStan checks, "
            . 'and delete the `assert()`. If it comes from outside the program, check it in the factory method '
            . 'that parses it, and return a Result.';
    }

    /**
     * The names of the parameters of the innermost function, method or closure the scope is in
     *
     * @return list<string>
     */
    private static function parameterNames(Scope $scope): array
    {
        $closure = $scope->getAnonymousFunctionReflection();
        $parameters = $closure !== null
            ? $closure->getParameters()
            : $scope->getFunction()?->getParameters() ?? [];

        return array_map(
            static fn (ParameterReflection $parameter): string => $parameter->getName(),
            $parameters,
        );
    }

    /**
     * The type the assert() would give $expr, where it is narrower than the type PHPStan gives it without
     */
    private static function narrowedType(Expr $expr, Scope $scope, Scope $assertedScope): ?Type
    {
        $before = $scope->getType($expr);
        $after = $assertedScope->getType($expr);

        return $after->equals($before) || $after instanceof NeverType
            ? null
            : $after;
    }
}
