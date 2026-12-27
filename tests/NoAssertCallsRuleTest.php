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

    public function test_an_assert_on_what_a_call_returns_names_the_return_type_or_the_boundary_that_says_it(): void
    {
        $counter = 'IanFlanagan\\PhpstanRules\\NoAssertCalls\\Tests\\data\\CallCondition\\Counter';

        $this->analyse([__DIR__ . '/data/call-condition.php'], [
            [self::unproven('$next > 0'), 37, self::returnTip("$counter::next()", 'int<1, max>')],
            [self::unproven('$counter->next() > 0'), 42, self::returnTip("$counter::next()", 'int<1, max>')],
            [self::unproven('$start > 0'), 48, self::returnTip("$counter::start()", 'int<1, max>')],
            [self::unproven('nextId() > 0'), 53, self::returnTip('IanFlanagan\\PhpstanRules\\NoAssertCalls\\Tests\\data\\CallCondition\\nextId()', 'int<1, max>')],
            [self::unproven('is_array($data)'), 59, self::outsideTip("`json_decode()` is PHP's function")],
            [self::unproven('is_string($response)'), 65, self::outsideTip("`Acme\\Client::fetch()` is a package's method")],
            [self::unproven('$next > 0'), 72, self::OTHERWISE_TIP],
            [self::unproven('$counter->isReady()'), 77, self::OTHERWISE_TIP],
            [self::unproven('$next > 0'), 87, self::OTHERWISE_TIP],
            [self::unproven('$next > 0'), 94, self::OTHERWISE_TIP],
        ]);
    }

    public function test_an_assert_on_a_parameter_the_function_may_have_written_before_it_falls_through_to_the_other_fixes(): void
    {
        $this->analyse([__DIR__ . '/data/written-parameter.php'], [
            [self::unproven('$n > 0'), 11, self::OTHERWISE_TIP],
            [self::unproven('$n > 0'), 18, self::OTHERWISE_TIP],
            [self::unproven('$n > 0'), 24, self::OTHERWISE_TIP],
            [self::unproven('$n > 0'), 31, self::OTHERWISE_TIP],
            [self::unproven('$items !== []'), 37, self::OTHERWISE_TIP],
            [self::unproven('$n > 0'), 46, self::OTHERWISE_TIP],
            [self::unproven('$n > 0'), 57, self::OTHERWISE_TIP],
            [self::unproven('$n > 0'), 63, self::OTHERWISE_TIP],
            [self::unproven('$n > 0'), 72, self::OTHERWISE_TIP],
            [self::unproven('$n > 0'), 78, self::OTHERWISE_TIP],
            [self::unproven('($n -= 1) > 0'), 83, self::OTHERWISE_TIP],
            [self::unproven('$n > 0'), 88, self::parameterTip('n', 'int<1, max>')],
            [self::unproven('$n > 0'), 100, self::OTHERWISE_TIP],
            [self::unproven('$n > 0'), 106, self::OTHERWISE_TIP],
        ]);
    }

    public function test_phps_assert_is_reported_however_its_name_is_written(): void
    {
        $this->analyse([__DIR__ . '/data/spellings.php'], [
            [self::unproven('$this->count > 0'), 13, self::OTHERWISE_TIP],
            [self::unproven('$this->count > 1'), 14, self::OTHERWISE_TIP],
        ]);
    }

    public function test_a_function_or_method_of_this_project_named_assert_and_a_first_class_callable_of_phps_are_allowed(): void
    {
        $this->analyse([__DIR__ . '/data/other-asserts.php'], []);
    }

    #[Override]
    public static function getAdditionalConfigFiles(): array
    {
        return [...parent::getAdditionalConfigFiles(), __DIR__ . '/../rules.neon'];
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

    private static function returnTip(string $callee, string $type): string
    {
        return "Give `$callee` a return type that says it, such as the PHPDoc `@return $type`, which PHPStan checks "
            . 'against its body, and delete the `assert()`. ' . self::NO_THROW;
    }

    private static function outsideTip(string $callee): string
    {
        return "$callee, so check the value where it enters the program: in an adapter, pass it to a value object's "
            . 'factory method that checks it and returns a Result, and delete the `assert()`. ' . self::NO_THROW;
    }

    private static function unproven(string $condition): string
    {
        return "PHPStan can't prove `$condition`, so this `assert()` claims it unchecked, "
            . 'and PHP may not run it at all (`zend.assertions=-1`).';
    }
}
