---
name: roadmap-task
description: "Carry one BetLedger roadmap task from picking it to an open pull request: choose the task, read its spec, mockup and review inputs, branch, build it with tests, extend the demo data, run the checks, tick the roadmap and write the PR. Use when asked to work on, do, build or pick up a roadmap item (\"do 8.1\", \"next roadmap task\", \"pick up 4.11\"), or when a cloud session starts without a named task. Not for editing the roadmap itself (adding or rewording tasks) or for a quick fix that isn't a roadmap item."
argument-hint: "[task id, e.g. 8.1]"
---

# Roadmap task

One roadmap item → one branch → one PR. `CLAUDE.md` holds the rules (integer money,
decimal-string odds, `app/Domain/`, user scoping, the API contract, migrations, PHP 8.3).
This skill is the order of work and the things that are easy to forget. Work through the
steps in order; each ends with something you can check.

## 1. Pick the task

- If the user named a task id (or passed one as the argument), that is the task.
- Otherwise read `docs/roadmap.md`. A phase's intro may give a **Suggested order**; follow
  it over the order on the page. Don't pick items from "Later, when needed",
  "Considered and left out", or tasks marked as owner or design work, unless asked.
- In a local session, say which task you picked and why before you branch. In a cloud
  session, pick it and give the reason in the PR.
- Make sure nobody else has it: `gh pr list --state open`, `git branch -a` and
  `git worktree list` should show no branch or PR for the same id.

Done when: you can name the task id and nobody else is working on it.

## 2. Read before writing code

- **The whole task text**, every sub-bullet. They are the acceptance criteria and often
  list the tests to write.
- **The phase intro.** It can add rules for every task in the phase. Phase 8: read the
  review findings the task names (F1, H1, …) in `docs/reviews/ux-review-2026-11.md`, and
  add before and after screenshots at 375, 768 and 1280 px to the PR.
- **`docs/spec.md`**: the sections the task names, and "Open questions" for anything
  about this task id. The owner's answers are recorded there ("owner, December 2026").
- **The mockup** for any screen you touch, in `docs/design/project/` (`*.dc.html`).
- **The code it builds on.** Earlier task ids find the PR that set the pattern:
  `git log --oneline --grep "(6.3)"`, then `gh pr view <n>`.
- **`.ai/rules/index.md`**, if it exists, and every rule file it maps to the paths you
  will touch.
- The framework skills for the area (`livewire-development`, `fluxui-development`,
  `tailwindcss-development`, `testing-best-practices`), and `search-docs` before
  Livewire 4, Flux or Tailwind 4 code.

Done when: you can list what the PR will change and which tests prove it.

## 3. Size it

If the task won't fit one reviewable PR (the task says "Split into…", or it needs a new
table, domain logic and a new page together), split it the way 4.10 is split into
4.10a and 4.10b. In the roadmap, replace the item with one checkbox per part, then do
the first part only. When the task starts with a "design pass", the design goes in the
first part and is written into the spec. Mention the split in the PR.

## 4. Branch

```bash
git fetch origin
git switch -c feature/<short-slug> origin/main   # docs/<slug> for docs-only work
git branch --unset-upstream                      # so a bare `git push` can't target main
```

Never commit on `main`.

**Local sessions only:** other sessions may share `C:\projects\cloud\betledger` and
switch its branch. For parallel work, use a sibling worktree (`../betledger-<id>`).
Copy `vendor/` into it (a real copy, not a junction), then run
`composer dump-autoload`, and copy `.env` and `public/build` too. With a junctioned
`vendor/`, `App\` loads from the main checkout, so the tests pass against the wrong
code.

## 5. Build

- **Calculations come first**, as plain classes in `app/Domain/` with unit tests in
  `tests/Unit/Domain/`. Livewire components and API controllers call them.
- **Livewire** components are class-based: the class in `app/Livewire/<Area>/`, the view
  in `resources/views/livewire/<area>/`, data passed from `render()`.
- **Every query goes through the user**, with `$user->bets()`-style relationships and a
  policy ability. Livewire actions authorize as well as pages: a component can be called
  with another user's id.
- **Migrations**: add new ones only, and make sure they work on SQLite and Postgres.
- **API**: a change to `routes/api.php`, a request field or a response updates
  `docs/api/openapi.yaml` in the same PR, with a version bump and a changelog line.
  Breaking changes need a new `/api/vN`.
- **Demo data**: new data the owner should be able to try goes into
  `Database\Seeders\DemoDataSeeder` (`seedDemoUser()`, and `seedOtherUser()` when the
  second user should have some too). Update `tests/Feature/DemoDataSeederTest.php`.
- A new Composer or npm package needs a one-line reason in the PR.

## 6. Tests

- A feature test for each user-facing flow, in `tests/Feature/<Area>/`.
- Unit tests for every calculation, covering rounding and each edge case the task names.
- **Isolation**: user B can't read or change user A's records through **every** new
  entry point (page, Livewire action, API route, export, bulk action). Add new policy
  abilities to `tests/Feature/Bets/BetIsolationTest.php` or
  `tests/Feature/Bankroll/BankrollIsolationTest.php`.
- Factories take dates from the test clock (`now()`, `today()`), not from Faker's
  relative dates. Faker reads the real clock and breaks `travelTo()` tests.
- Assertions must hold on both SQLite and Postgres, for example
  `$this->expectConstraintViolation()`, explicit ordering, and `LIKE` escaped with `!`.

## 7. Checks

Every one must pass:

```bash
vendor/bin/pint --dirty --format agent
vendor/bin/phpstan analyse --memory-limit=1G   # fix the cause, never ignore or baseline
php artisan test                               # the full suite; note the test count
```

Run `npm run build` if you changed CSS or JS (feature tests need `public/build`).

**When the change is visible**, try it in the app. Use the `betledger` preview from
`.claude/launch.json` (port 8765) or `composer run dev`. Run `php artisan db:seed`, sign
in as the demo user (`docs/SETUP.md`), walk through the flow at phone and desktop width,
and check the console for errors.

Postgres runs in CI. Say so in the PR unless you ran it yourself.

## 8. Docs in the same PR

- `docs/roadmap.md`: change the task's `- [ ]` to `- [x]`. Don't reword other items.
- `docs/spec.md`: update the section where the behaviour lives. Add each assumption you
  had to make to "Open questions" as `- **<Topic> (assumed in <id>).** …`, following
  the existing entries.
- `docs/api/openapi.yaml` if the API changed (step 5).

## 9. Commit and open the PR

- Commit message: `<Short title> (<id>)`, e.g. `Recently deleted bets (6.11)`. Follow-up
  commits on the same branch are fine. End with the attribution trailer your
  environment gives.
- Push the branch and run `gh pr create`. Use the commit title as the PR title, and fill
  `.github/pull_request_template.md` in the style of PRs #46 and #50:
  - **What changed**: start with "Roadmap <id>.", then one bullet per area, naming
    the classes and files.
  - **How it was tested**: the test files and what they cover (isolation included),
    the checks that passed with the suite's test count, whether Postgres ran, and
    what you tried by hand. Phase 8 tasks need the screenshots here.
  - **Assumptions & open questions**: every choice the task didn't decide. These also
    go into the spec.
  - **New dependencies**: each package with a reason, or "None".
- Don't merge the PR and don't turn on auto-merge. The owner reviews and merges.

## Easy to miss

- Ticking the roadmap box.
- Updating `DemoDataSeederTest` after changing the seeder.
- An isolation test that covers the page but not the Livewire action or the API.
- Odds going through `(float)` or money going through division before the last step.
- PHP 8.4+ functions (`array_find()`, `array_first()`, property hooks): CI runs 8.3.
- Editing a migration that is already on `main`.
