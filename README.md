# phpstan-no-assert-calls

A PHPStan rule that reports every call of `assert()`. PHPStan takes an `assert()`'s condition as true from that point on without checking it, and PHP may not run the call at all (`zend.assertions=-1`), so the condition is a claim nothing checks.

## Installation

```sh
composer require --dev ianflanagan1/phpstan-no-assert-calls
```

With [phpstan/extension-installer](https://github.com/phpstan/extension-installer) the rule is enabled automatically. Otherwise, include it in your `phpstan.neon`:

```neon
includes:
    - vendor/ianflanagan1/phpstan-no-assert-calls/rules.neon
```

Requires PHP 8.3+ and PHPStan 2.1+.

## What it reports

Every call of PHP's `assert()`, written `assert()`, `\assert()` or in any case. Each error names the condition, and its tip gives the fix for that call, picked from what PHPStan knows about the condition. Every tip but the first ends "Don't replace it with a check that throws."

### A condition PHPStan already proves

```php
/** @param positive-int $n */
function half(int $n): int
{
    assert($n > 0);
    return intdiv($n, 2);
}
```

> `assert()` claims `$n > 0`, which PHPStan already proves.
> 💡 Delete the `assert()` call.

### A condition on a value a call of this project's returns

The value is the call itself, inside the condition, or a variable the statement just before the `assert()`, in the same block, assigns from the call. The tip gives the type the `assert()` would have PHPStan believe.

```php
$next = $counter->next();
assert($next > 0);
```

> PHPStan can't prove `$next > 0`, so this `assert()` claims it unchecked, and PHP may not run it at all (`zend.assertions=-1`).
> 💡 Give `App\Counter::next()` a return type that says it, such as the PHPDoc `@return int<1, max>`, which PHPStan checks against its body, and delete the `assert()`. Don't replace it with a check that throws.

### A condition on a value PHP's or a package's code returns

A function or method is a package's when its file is under a `vendor/` directory.

```php
$data = json_decode($json);
assert(is_array($data));
```

> PHPStan can't prove `is_array($data)`, so this `assert()` claims it unchecked, and PHP may not run it at all (`zend.assertions=-1`).
> 💡 `json_decode()` is PHP's function, so check the value where it enters the program: in an adapter, pass it to a value object's factory method that checks it and returns a Result, and delete the `assert()`. Don't replace it with a check that throws.

### A condition on a parameter

A parameter of the innermost function, method or closure the `assert()` is in, whose type the `assert()` would narrow, and which that function can't have written by the end of the `assert()` call. Any assignment to it, compound assignment, `++` or `--`, reference to it (`&$n`, `use (&$n)`), passing it bare to a call (which may take it by reference), use as a `foreach`, `list()`, `catch`, `static` or `global` target, `unset()`, `extract()` or a variable variable counts as a write, and the tip falls through to the next case.

```php
function half(int $n): int
{
    assert($n > 0);
    return intdiv($n, 2);
}
```

> PHPStan can't prove `$n > 0`, so this `assert()` claims it unchecked, and PHP may not run it at all (`zend.assertions=-1`).
> 💡 Give `$n` a type that says it, such as the PHPDoc `@param int<1, max> $n`, which PHPStan checks at every call, and delete the `assert()`. Don't replace it with a check that throws.

### Any other condition

```php
assert($this->count > 0);
```

> PHPStan can't prove `$this->count > 0`, so this `assert()` claims it unchecked, and PHP may not run it at all (`zend.assertions=-1`).
> 💡 If the value comes from this project's code, give that code a type that says it (a parameter's `@param`, a function's `@return`, a property's `@var`), which PHPStan checks, and delete the `assert()`. If it comes from outside the program, check it in the factory method that parses it, and return a Result. Don't replace it with a check that throws.

Where a condition fits more than one case, the tip follows the first of: the call that produced the value, then a parameter, then any other.

## What it allows

- A function or method of the project's own named `assert`, such as `App\assert()` or `$this->assert()`.
- `assert(...)`, which makes a `Closure` and calls nothing; PHPStan narrows no type through a call of that `Closure`.

Identifier: `assert.call`.

## Development

The tools come from [devbox](https://www.jetify.com/devbox) and the tasks from [Task](https://taskfile.dev):

```sh
devbox run -- task setup   # once after cloning: install the Composer dependencies and turn on the git pre-commit hook
devbox run -- task check   # PHP-CS-Fixer, PHPStan and PHPUnit, failing on any problem
```

Before each commit the hook runs `task pre-commit`, which formats with PHP-CS-Fixer, then runs PHPStan and PHPUnit. Stage everything first (`git add -A`): the hook refuses a commit that leaves changes unstaged or files untracked.

To run parallel Claude Code sessions, each in its own worktree, start each with `task agent:start` from the repository root. That needs the agent-worktrees repository checked out at `~/projects/go/agent-worktrees`; the other tasks work without it.

The test in `tests/` is built on PHPStan's `RuleTestCase`, with fixture files in `tests/data/`. The fixtures break the rule on purpose, so PHPStan and PHP-CS-Fixer skip them.

## License

MIT
