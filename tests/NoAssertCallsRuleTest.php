<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoAssertCalls\Tests;

use IanFlanagan\PhpstanRules\NoAssertCalls\NoAssertCallsRule;
use Override;
use PHPStan\Node\Printer\ExprPrinter;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NoAssertCallsRule>
 */
class NoAssertCallsRuleTest extends RuleTestCase
{
    public function test_an_assert_whose_condition_phpstan_cannot_prove_is_reported_with_both_fixes(): void
    {
        $this->analyse([__DIR__ . '/data/unproven-condition.php'], [
            [
                self::unproven('$this->count > 0'),
                13,
                "If the value comes from this project's code, give that code a type that says it "
                . "(a parameter's `@param`, a function's `@return`, a property's `@var`), which PHPStan checks, "
                . 'and delete the `assert()`. If it comes from outside the program, check it in the factory method '
                . 'that parses it, and return a Result. ' . self::NO_THROW,
            ],
        ]);
    }

    public function test_an_assert_whose_condition_phpstan_already_proves_is_reported_for_deletion(): void
    {
        $this->analyse([__DIR__ . '/data/proven-condition.php'], [
            ['`assert()` claims `$n > 0`, which PHPStan already proves.', 12, 'Delete the `assert()` call.'],
        ]);
    }

    private const string NO_THROW = "Don't replace it with a check that throws.";

    #[Override]
    protected function getRule(): Rule
    {
        return new NoAssertCallsRule(
            $this->createReflectionProvider(),
            self::getContainer()->getByType(ExprPrinter::class),
        );
    }

    private static function unproven(string $condition): string
    {
        return "PHPStan can't prove `$condition`, so this `assert()` claims it unchecked, "
            . 'and PHP may not run it at all (`zend.assertions=-1`).';
    }
}
