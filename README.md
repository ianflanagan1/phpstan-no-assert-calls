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

```php
final class Basket
{
    private int $count = 0;

    public function check(): void
    {
        assert($this->count > 0);   // reported
    }
}
```

> PHPStan can't prove `$this->count > 0`, so this `assert()` claims it unchecked, and PHP may not run it at all (`zend.assertions=-1`).

Identifier: `assert.call`.

## Development

The tools come from [devbox](https://www.jetify.com/devbox) and the tasks from [Task](https://taskfile.dev):

```sh
devbox run -- task setup   # once after cloning: install the Composer dependencies and turn on the git pre-commit hook
devbox run -- task check   # Pint, PHPStan and PHPUnit, failing on any problem
```

Before each commit the hook runs `task pre-commit`, which formats with Pint, then runs PHPStan and PHPUnit. Stage everything first (`git add -A`): the hook refuses a commit that leaves changes unstaged or files untracked.

To run parallel Claude Code sessions, each in its own worktree, start each with `task agent:start` from the repository root. That needs the agent-worktrees repository checked out at `~/projects/go/agent-worktrees`; the other tasks work without it.

The test in `tests/` is built on PHPStan's `RuleTestCase`, with fixture files in `tests/data/`. The fixtures break the rule on purpose, so PHPStan and Pint skip them.

## License

MIT
