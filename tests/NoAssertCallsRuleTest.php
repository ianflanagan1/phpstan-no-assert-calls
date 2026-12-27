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
    private const string NO_THROW = "Don't replace it with a check that throws.";

    private const string OTHERWISE_TIP = "If the value comes from this project's code, give that code a type that says it "
        . "(a parameter's `@param`, a function's `@return`, a property's `@var`), which PHPStan checks, "
        . 'and delete the `assert()`. If it comes from outside the program, check it in the factory method '
        . 'that parses it, and return a Result. ' . self::NO_THROW;

    public function test_an_assert_whose_condition_phpstan_cannot_prove_is_reported_with_both_fixes(): void
    {
        $this->analyse([__DIR__ . '/data/unproven-condition.php'], [
            [self::unproven('$this->count > 0'), 13, self::OTHERWISE_TIP],
        ]);
    }

    public function test_an_assert_whose_condition_phpstan_already_proves_is_reported_for_deletion(): void
    {
        $this->analyse([__DIR__ . '/data/proven-condition.php'], [
            ['`assert()` claims `$n > 0`, which PHPStan already proves.', 12, 'Delete the `assert()` call.'],
        ]);
    }

    public function test_an_assert_that_narrows_a_parameter_names_the_parameter_type_that_says_it(): void
    {
        $this->analyse([__DIR__ . '/data/parameter-condition.php'], [
            [self::unproven('$n > 0'), 16, self::parameterTip('n', 'int<1, max>')],
            [self::unproven('$order instanceof \\IanFlanagan\\PhpstanRules\\NoAssertCalls\\Tests\\data\\ParameterCondition\\Order'), 25, self::parameterTip('order', '\\IanFlanagan\\PhpstanRules\\NoAssertCalls\\Tests\\data\\ParameterCondition\\Order')],
            [self::unproven('$order->quantity > 0'), 32, self::OTHERWISE_TIP],
            [self::unproven('$order !== null'), 41, self::parameterTip('order', '\\IanFlanagan\\PhpstanRules\\NoAssertCalls\\Tests\\data\\ParameterCondition\\Order')],
        ]);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new NoAssertCallsRule(
            $this->createReflectionProvider(),
            self::getContainer()->getByType(ExprPrinter::class),
        );
    }

    private static function parameterTip(string $name, string $type): string
    {
        return "Give `\$$name` a type that says it, such as the PHPDoc `@param $type \$$name`, which PHPStan checks "
            . 'at every call, and delete the `assert()`. ' . self::NO_THROW;
    }

    private static function unproven(string $condition): string
    {
        return "PHPStan can't prove `$condition`, so this `assert()` claims it unchecked, "
            . 'and PHP may not run it at all (`zend.assertions=-1`).';
    }
}
