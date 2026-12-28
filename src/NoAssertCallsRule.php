<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoAssertCalls;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\Printer\ExprPrinter;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\NeverType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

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
            || strtolower($this->reflectionProvider->resolveFunctionName($node->name, $scope) ?? '') !== 'assert'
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
                ->tip($this->unprovenTip($node, $condition, $scope) . ' ' . self::NO_THROW);

        return [$error->identifier('assert.call')->build()];
    }

    private function unprovenTip(FuncCall $assert, Expr $condition, Scope $scope): string
    {
        $assertedScope = $scope->filterByTruthyValue($condition);

        foreach (self::producedValues($assert, $condition) as [$value, $call]) {
            $narrowed = self::narrowedType($value, $scope, $assertedScope);

            if ($narrowed === null || $narrowed->isTrue()->yes() || $narrowed->isFalse()->yes()) {
                continue;
            }

            $tip = $this->callTip($call, $narrowed, $scope);

            if ($tip !== null) {
                return $tip;
            }
        }

        foreach (self::unwrittenParameterNames($assert, $scope) as $name) {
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
     * Each value the condition tests that a call is known to produce, paired with that call: a variable the
     * statement just before assigned from a call, then each call inside the condition
     *
     * @return list<array{Expr, CallLike}>
     */
    private static function producedValues(FuncCall $assert, Expr $condition): array
    {
        $produced = [];
        $assignment = $assert->getAttribute(PrecedingAssignmentVisitor::ATTRIBUTE);

        if ($assignment instanceof Assign && $assignment->expr instanceof CallLike) {
            $produced[] = [$assignment->var, $assignment->expr];
        }

        $finder = new NodeFinder();

        foreach ($finder->findInstanceOf($condition, CallLike::class) as $call) {
            if ($call !== $condition) {
                $produced[] = [$call, $call];
            }
        }

        return $produced;
    }

    /**
     * The fix for a value that $call returns and the assert() narrows to $narrowed, or null where PHPStan
     * can't tell which function or method $call calls
     */
    private function callTip(CallLike $call, Type $narrowed, Scope $scope): ?string
    {
        $callee = $this->callee($call, $scope);

        if ($callee === null) {
            return null;
        }

        [$name, $kind, $isBuiltin, $fileName] = $callee;

        if (!$isBuiltin && !str_contains(str_replace('\\', '/', $fileName ?? ''), '/vendor/')) {
            return sprintf(
                'Give `%s` a return type that says it, such as the PHPDoc `@return %s`, which PHPStan checks '
                . 'against its body, and delete the `assert()`.',
                $name,
                $narrowed->toPhpDocNode(),
            );
        }

        return sprintf(
            '`%s` is %s %s, so check the value where it enters the program: in an adapter, pass it to a value '
            . "object's factory method that checks it and returns a Result, and delete the `assert()`.",
            $name,
            $isBuiltin ? "PHP's" : "a package's",
            $kind,
        );
    }

    /**
     * The name of the function or method $call calls, whether it is a function or a method, whether it is
     * built into PHP, and the file that declares it
     *
     * @return array{string, 'function'|'method', bool, ?string}|null
     */
    private function callee(CallLike $call, Scope $scope): ?array
    {
        if ($call instanceof FuncCall) {
            if (!$call->name instanceof Name || !$this->reflectionProvider->hasFunction($call->name, $scope)) {
                return null;
            }

            $function = $this->reflectionProvider->getFunction($call->name, $scope);

            return [$function->getName() . '()', 'function', $function->isBuiltin(), $function->getFileName()];
        }

        $method = match (true) {
            ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) && $call->name instanceof Identifier
                => $scope->getMethodReflection(
                    TypeCombinator::removeNull($scope->getType($call->var)),
                    $call->name->toString(),
                ),
            $call instanceof StaticCall && $call->class instanceof Name && $call->name instanceof Identifier
                => $scope->getMethodReflection($scope->resolveTypeByName($call->class), $call->name->toString()),
            default => null,
        };

        if ($method === null) {
            return null;
        }

        $class = $method->getDeclaringClass();

        return [
            $class->getName() . '::' . $method->getName() . '()',
            'method',
            $class->isBuiltin(),
            $class->getFileName(),
        ];
    }

    /**
     * The names of the parameters of the innermost function, method or closure the scope is in that it
     * can't have written by the end of the assert() call; where that isn't known, none
     *
     * @return list<string>
     */
    private static function unwrittenParameterNames(FuncCall $assert, Scope $scope): array
    {
        $written = $assert->getAttribute(WrittenVariablesVisitor::ATTRIBUTE);

        if (!is_array($written) || in_array(WrittenVariablesVisitor::ANY_VARIABLE, $written, true)) {
            return [];
        }

        return array_values(array_diff(self::parameterNames($scope), array_filter($written, is_string(...))));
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
