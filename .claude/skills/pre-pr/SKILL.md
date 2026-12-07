---
name: pre-pr
description: "Review a finished BetLedger branch before its pull request is opened: run /simplify, /code-review and /security-review on the branch, fix what they find, run the checks again, commit, and record the review so `gh pr create` is allowed. Use right before opening a PR, when asked to review a branch before it goes up, or when the pre-PR hook blocks `gh pr create`. Not for reviewing a PR that is already open."
---

# Pre-PR review

Every branch gets three reviews before its PR is opened. A `PreToolUse` hook
(`.claude/hooks/pre-pr-gate.sh`) blocks `gh pr create` until this skill has recorded a
review of the current commit, so run it once the work is done and committed. Work
through the steps in order.

## 1. Start from a clean, committed branch

- You are on a feature branch, not `main`, and every change is committed
  (`git status --short` prints nothing).
- Note what the branch changes: `git diff --stat origin/main...HEAD`.

**Docs-only branches** (every changed file is a `*.md` file): skip steps 2–5, write
"Docs-only change; code reviews skipped." as the review summary, and go to step 6.

## 2. `/simplify`

Run it first: it is the only review that rewrites code, and the other two should see the
final version. Keep its changes only where they make the code clearer without changing
behaviour, and never where they break a CLAUDE.md rule (integer money, decimal-string
odds, `app/Domain/`, user scoping, PHP 8.3).

## 3. `/code-review medium --fix`

It reviews the branch's diff and applies its fixes to the working tree. If it says there
is nothing to review, pass the branch name as the target
(`/code-review medium --fix <branch>`). Read each fix before keeping it; undo any you
disagree with and say why in the summary. Don't raise the level to `high`, `max` or
`ultra` unless the user asks.

## 4. `/security-review`

It reports and does not fix. Fix every finding that holds up, with a test that would
have caught it. For BetLedger, check in particular that:

- every new query goes through the user (`$user->bets()`, never `Bet::find($id)`),
- every Livewire action and API route authorizes through a policy, not only the page,
- user B can't read or change user A's records through any new entry point, and an
  isolation test proves it,
- no new mass-assignable field lets a user set `user_id` or another owner field.

A finding you decide not to fix goes in the summary with the reason.

## 5. Checks again

The reviews changed code, so run the full set from CLAUDE.md:

```bash
vendor/bin/pint --dirty --format agent
vendor/bin/phpstan analyse --memory-limit=1G
php artisan test
```

All must pass. Then commit the fixes, e.g. `Pre-PR review fixes`, with the attribution
trailer your environment gives.

## 6. Record the review

With everything committed, write the marker the hook checks:

```bash
bash .claude/hooks/pre-pr-gate.sh --record
```

It stores the reviewed commit in the worktree's git directory, never in the repo. A
commit made after this means the marker no longer matches, so run this skill again
before `gh pr create`.

## 7. Summarize in the PR

Add a **Pre-PR review** section at the end of the PR description, one line per review:

- **/simplify**: what it changed, or "no changes".
- **/code-review**: findings fixed, and findings left with the reason.
- **/security-review**: findings fixed (with the test that covers each), and findings
  left with the reason.

Then open the PR as usual (`gh pr create`).

## Rules

- Never write the marker without running steps 2–5 (or the docs-only rule in step 1).
  The hook trusts it.
- Never bypass the hook by other means (another tool, a script, the GitHub API). If the
  reviews can't run, say so and let the owner open the PR.
