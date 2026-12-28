<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoAssertCalls;

use Override;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ClosureUse;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Name;
use PhpParser\Node\StaticVar;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeVisitorAbstract;

/**
 * Gives each call of a function named assert the names of the variables that the innermost function,
 * method or closure around it may have written before the call ends, as the attribute ATTRIBUTE. A write
 * it can't name (a variable variable, extract()) is recorded as ANY_VARIABLE. A variable passed bare to a
 * call counts as written, since the call may take it by reference.
 */
final class WrittenVariablesVisitor extends NodeVisitorAbstract
{
    public const string ATTRIBUTE = 'ianflanagan.noAssertCalls.writtenVariables';

    public const string ANY_VARIABLE = '*';

    /**
     * The names written so far in each function around the current node, innermost last
     *
     * @var list<array<string, true>>
     */
    private array $written = [];

    #[Override]
    public function beforeTraverse(array $nodes): null
    {
        $this->written = [[]];

        return null;
    }

    #[Override]
    public function enterNode(Node $node): null
    {
        foreach (self::writtenNames($node) as $name) {
            foreach (array_keys($this->written) as $depth) {
                $this->written[$depth][$name] = true;
            }
        }

        if ($node instanceof FunctionLike) {
            $this->written[] = [];
        }

        return null;
    }

    #[Override]
    public function leaveNode(Node $node): null
    {
        if ($node instanceof FunctionLike) {
            array_pop($this->written);
        }

        if (self::isCallOf($node, 'assert')) {
            $node->setAttribute(self::ATTRIBUTE, array_keys($this->written[array_key_last($this->written)] ?? []));
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function writtenNames(Node $node): array
    {
        $targets = match (true) {
            $node instanceof AssignRef => [$node->var, $node->expr],
            $node instanceof Assign, $node instanceof AssignOp, $node instanceof PreInc, $node instanceof PreDec,
            $node instanceof PostInc, $node instanceof PostDec, $node instanceof StaticVar => [$node->var],
            $node instanceof ClosureUse => $node->byRef ? [$node->var] : [],
            $node instanceof Stmt\Foreach_ => array_filter([$node->keyVar, $node->valueVar]),
            $node instanceof Stmt\Unset_, $node instanceof Stmt\Global_ => $node->vars,
            $node instanceof Stmt\Catch_ => array_filter([$node->var]),
            $node instanceof CallLike && !$node->isFirstClassCallable() && !self::isCallOf($node, 'assert')
                => array_values(array_filter(
                    array_map(static fn (Arg $arg): Expr => $arg->value, $node->getArgs()),
                    static fn (Expr $value): bool => $value instanceof Variable,
                )),
            default => [],
        };

        $names = [];
        $finder = new NodeFinder();

        foreach ($targets as $target) {
            foreach ($finder->findInstanceOf($target, Variable::class) as $variable) {
                $names[] = is_string($variable->name) ? $variable->name : self::ANY_VARIABLE;
            }
        }

        if (self::isCallOf($node, 'extract')) {
            $names[] = self::ANY_VARIABLE;
        }

        return $names;
    }

    /**
     * Whether $node calls a function named $name, in any namespace, which may be PHP's own
     */
    private static function isCallOf(Node $node, string $name): bool
    {
        return $node instanceof FuncCall
            && $node->name instanceof Name
            && strtolower($node->name->getLast()) === $name;
    }
}
