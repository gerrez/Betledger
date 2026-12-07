# BetLedger

A betting ledger web app. Users manually record the bets they place, settle them when
the event is decided, and see statistics (profit/loss, ROI, strike rate, etc.) based on
the results.

It starts with a single real user, but it is **multi-user from day one**: every piece of
user data belongs to a user, and no user may ever see or change another user's data.

- Product spec: `docs/spec.md`
- Work backlog: `docs/roadmap.md`
- Owner's one-time setup notes: `docs/SETUP.md`

## Stack

- Laravel 12, PHP 8.3+ (Composer platform is pinned to 8.3 — keep it that way so CI and
  cloud sessions, which run PHP 8.3, can install the lock file)
- Livewire 4 with **class-based components**: the PHP class in `app/Livewire/<Area>/`
  and its template in `resources/views/livewire/<area>/` (e.g. `App\Livewire\Bookmakers\Index`
  + `livewire/bookmakers/index.blade.php`), routed with `Route::get('…', Index::class)`.
  No PHP logic in Blade files: no Volt, no single- or multi-file components
  (`config/livewire.php` makes `php artisan make:livewire` generate this format). Pass
  data to the view from `render()`.
- Flux UI (free edition only — no Flux Pro components), Tailwind CSS 4, Vite
- SQLite for local dev and tests (tests use an in-memory database, see `phpunit.xml`);
  production runs Postgres, so CI runs the test suite on both (the `tests-postgres` job
  sets `DB_CONNECTION=pgsql`). Write queries and test assertions that hold on both,
  e.g. `$this->expectConstraintViolation()` rather than matching a driver's error text
- PHPUnit (class-based tests, not Pest), Laravel Pint, Larastan (PHPStan level 6)
- Auth comes from the Livewire starter kit (login, register, password reset, email
  verification, profile settings). Build on it; don't replace it.

Non-obvious: Livewire 4 defaults to a `layouts::app` page layout, but the starter kit's
layout lives at `resources/views/components/layouts/app.blade.php`. `config/livewire.php`
sets `component_layout` to `components.layouts.app` to bridge that. Don't revert it.

## Commands

```bash
composer install && npm ci          # dependencies
php artisan migrate                  # apply migrations to database/database.sqlite
php artisan db:seed                  # (re)create the demo accounts, see docs/SETUP.md
php artisan test                     # full test suite
vendor/bin/pint --dirty --format agent   # format changed files (CI runs `pint --test`)
vendor/bin/phpstan analyse --memory-limit=1G
npm run build                        # build assets (feature tests need public/build)
composer run dev                     # local dev server + queue + logs + vite
composer run check                   # pint --test, phpstan, full test suite (what CI checks)
php artisan boost:update             # refresh the Boost section below + .claude/skills
```

## Before you call a task done

All of these must pass. CI runs the same checks and a PR can't merge without them.

1. `vendor/bin/pint --dirty --format agent` (formats; CI then verifies with `--test`)
2. `vendor/bin/phpstan analyse --memory-limit=1G` — fix the cause; never add
   `@phpstan-ignore`, baseline entries or casts just to silence it
3. `php artisan test` — run narrow tests while iterating, but the **full suite** before
   you finish
4. New behaviour has tests: a feature test per user-facing flow, unit tests for
   calculations (settlement, P/L, statistics)
5. Before `gh pr create`, run the `pre-pr` skill (`/pre-pr`): it runs `/simplify`,
   `/code-review` and `/security-review` on the branch, fixes what they find and runs
   the checks again. A hook (`.claude/hooks/pre-pr-gate.sh`) blocks `gh pr create`
   until the current commit has been through it.

## Domain rules (non-negotiable)

- **Money is never a float.** Store amounts as integers in minor units (cents/øre) with a
  currency code; do arithmetic on integers. Odds are stored as decimal strings/`decimal`
  columns, never PHP floats. Round only at the final step and test the rounding.
- **Settlement and statistics logic lives in plain PHP classes under `app/Domain/`**
  (an approved base folder), not in Livewire components or Blade, so it can be unit-tested.
- **Every query on user data is scoped to the authenticated user.** Use policies for
  authorization and a relationship (`$user->bets()`) rather than global lookups. Every
  feature that exposes user data gets a test proving user B cannot read or modify user A's
  records.
- Settling a bet must be reversible (re-settle/un-settle) — users make mistakes.

## Working style (especially cloud sessions)

- One roadmap task per session. Pick the next unchecked item in `docs/roadmap.md` unless
  told otherwise. If a task is too big for one reviewable PR, split it and say so. The
  `roadmap-task` skill (`.claude/skills/roadmap-task/`) walks through a task step by step.
- Work on a feature branch, never on `main`. Finish with a PR that describes what changed,
  how it was tested, and anything you were unsure about.
- Tick off the task in `docs/roadmap.md` in the same PR.
- The API (`routes/api.php`) has consumers that only see `docs/api/openapi.yaml`. Any
  change to an API route, request field or response changes that file in the same PR,
  with a version bump and changelog line; breaking changes need a new `/api/vN`.
  `OpenApiContractTest` fails when code and contract disagree.
- If the spec is ambiguous, choose the simplest reasonable option, write the assumption
  in the PR description, and add it to the "Open questions" section of `docs/spec.md`.
  Don't silently invent product behaviour.
- Migrations: add new migrations; never edit a migration that has been merged to `main`.
- When a task adds user data the owner should be able to try (bets, settled results, …),
  extend `Database\Seeders\DemoDataSeeder` so `php artisan db:seed` shows it.
- Keep dependencies lean. Adding a Composer/npm package needs a one-line justification in
  the PR description.
- Don't modify CI workflows, `.claude/` settings or `phpstan.neon` (e.g. lowering the
  level) unless the task is explicitly about that.
- Files use LF line endings (enforced by `.gitattributes`); the owner develops on Windows,
  cloud sessions run on Linux.

## Laravel Boost

Laravel Boost (dev dependency) provides the `laravel-boost` MCP server (`.mcp.json`), the
skills in `.claude/skills/`, and the generated guidelines below. Use `search-docs` before
writing Livewire 4, Flux or Tailwind 4 code — training data skews to older versions.
`database-query` is read-only; Tinker needs the owner's approval.

Everything after the `===` line below is generated by `php artisan boost:update`; never
hand-edit it, and never write Boost's tag name literally in this file (the generator
matches it and would overwrite the text in between). **Where the generated guidelines
conflict with this file, this file wins:**

- They say the app runs on PHP 8.5 (detected from the owner's machine). The target is
  **PHP 8.3**: don't use 8.4-only features (property hooks, asymmetric visibility like
  `private(set)`, `array_find()`/`array_any()`/`array_all()`, `mb_trim()`,
  `new Foo()->bar()` without wrapping parentheses, `#[\Deprecated]`) or 8.5-only ones
  (pipe operator `|>`, `clone()` with properties, `array_first()`/`array_last()`, etc.).
- "Don't change dependencies / create base folders without approval": in a cloud session,
  a dependency justified in the PR description counts as asking; merging is the
  approval. `app/Domain/` is already approved.
- "Only create documentation files if requested": updating `docs/roadmap.md` and
  `docs/spec.md` as described above is required, not optional.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== laravel/v12 rules ===

# Laravel 12

- CRITICAL: ALWAYS use `search-docs` tool for version-specific Laravel documentation and updated code examples.
- This project uses the streamlined Laravel 11+ structure: register middleware, exceptions, and routing in `bootstrap/app.php` and service providers in `bootstrap/providers.php`. There is no `app/Http/Kernel.php` or `app/Console/Kernel.php`, and commands in `app/Console/Commands/` auto-register.

## Database

- When modifying a column, the migration must include all of the attributes that were previously defined on the column. Otherwise, they will be dropped and lost.

- Laravel 12 allows limiting eagerly loaded records natively, without external packages: `$query->latest()->limit(10);`.

### Models

- Casts can and likely should be set in a `casts()` method on a model rather than the `$casts` property. Follow existing conventions from other models.

=== livewire/core rules ===

# Livewire

- Livewire allows you to build dynamic, reactive interfaces in PHP without writing JavaScript.
- You can use Alpine.js for client-side interactions instead of JavaScript frameworks.
- Keep state server-side so the UI reflects it. Validate and authorize in actions as you would in HTTP requests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
