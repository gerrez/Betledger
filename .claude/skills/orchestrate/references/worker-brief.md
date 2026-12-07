# Worker brief

Fill in the `<…>` parts and pass the two blocks to `mcp__ccd_session__start_session` as
`prompt` and `background`.

## prompt

> Implement roadmap task **<id>: <title>** from `docs/roadmap.md` in this repository, as
> one reviewable PR. The task text: <paste the roadmap item verbatim>.
>
> 1. Start from the latest main: `git fetch origin` and `git reset --hard origin/main`
>    before your first edit (your worktree is new; this only drops the stale base).
> 2. Follow `CLAUDE.md` in full: domain rules, isolation tests, demo seeder, OpenAPI
>    contract if you touch the API, and all checks (pint, phpstan, full test suite) before
>    you push.
> 3. Tick **only** box <id> in `docs/roadmap.md`. Do not edit other roadmap items: other
>    sessions are working on <ids of running tasks> in parallel.
> 4. Push and open the PR against `main` with `gh pr create`, using the PR template.
>    Then bind it (`mcp__ccd_pr__bind_pr` if `get_status` doesn't show it) and turn on
>    Auto-fix and auto-archive-on-close for it with `mcp__ccd_pr__set_monitor`.
> 5. Never merge the PR. When Auto-fix wakes you for CI failures, merge conflicts or
>    review comments, fix them and push.
> 6. If the task is too big for one PR, or the spec is ambiguous in a way the "simplest
>    reasonable option" rule can't settle, stop and say so instead of guessing.
>
> End every turn with one status line the orchestrator can read:
> `STATUS: PR #<n> open` · `STATUS: blocked — <reason>` · `STATUS: split needed — <proposal>`

## background

> This session is one of up to 3 workers started by an orchestrator session that is
> working through `docs/roadmap.md`. Each worker owns one roadmap task and one PR; the
> owner reviews and merges. Other workers are changing other parts of the app at the same
> time, so keep the change scoped to this task, and expect to rebase if another PR lands
> first. Running in parallel right now: <id: title, for each running task>.
