<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoAssertCalls;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Stmt;
use PhpParser\NodeVisitorAbstract;

/**
 * Gives a function call that is a whole statement, such as assert(…);, the assignment in the statement just
 * before it in the same list, as the attribute ATTRIBUTE, so a rule can tell where a variable it tests came
 * from when nothing else can run between the two.
 */
final class PrecedingAssignmentVisitor extends NodeVisitorAbstract
{
    public const string ATTRIBUTE = 'ianflanagan.noAssertCalls.precedingAssignment';

    /**
     * The last statement left at each depth of the current path, while the next node at that depth is its
     * next sibling
     *
     * @var array<int, Stmt>
     */
    private array $previous = [];

    private int $depth = 0;

    #[Override]
    public function beforeTraverse(array $nodes): null
    {
        $this->previous = [];
        $this->depth = 0;

        return null;
    }

    #[Override]
    public function enterNode(Node $node): null
    {
        $previous = $this->previous[$this->depth] ?? null;

        if (
            $node instanceof Stmt\Expression
            && $node->expr instanceof FuncCall
            && $previous instanceof Stmt\Expression
            && $previous->expr instanceof Assign
        ) {
            $node->expr->setAttribute(self::ATTRIBUTE, $previous->expr);
        }

        $this->depth++;
        unset($this->previous[$this->depth]);

        return null;
    }

    #[Override]
    public function leaveNode(Node $node): null
    {
        $this->depth--;

        if ($node instanceof Stmt) {
            $this->previous[$this->depth] = $node;
        } else {
            unset($this->previous[$this->depth]);
        }

        return null;
    }
}
