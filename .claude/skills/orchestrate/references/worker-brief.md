# Worker brief

Fill in the `<…>` parts and pass the two blocks to `mcp__ccd_session__start_session` as
`prompt` and `background`. The `roadmap-task` skill carries the order of work; this brief
only adds what running in parallel changes.

## prompt

> Use the `roadmap-task` skill for roadmap task **<id>: <title>**. The task is already
> chosen for you: in step 1, skip picking, but still check nobody else has it. These
> points override the skill:
>
> 1. **Worktree (step 4).** Your session already has its own worktree: work in it and
>    don't create `../betledger-<id>`. Still do step 4's setup here: a real copy of
>    `vendor/` from `C:\projects\cloud\betledger` (not a junction), `composer dump-autoload`,
>    and copies of `.env` and `public/build`. In the copied `.env`, add
>    `SESSION_COOKIE=betledger_slot_<slot>_session`: the browser is shared and cookies
>    ignore the port, so without it the workers sign each other out. Your database is
>    this worktree's own `database/database.sqlite` (run `php artisan migrate` and
>    `php artisan db:seed` before using the app). Then branch from `origin/main` as step 4 says.
> 2. **Preview (step 7).** Use the `betledger-<slot>` preview (port <8765 + slot>), not
>    `betledger`: other workers use the other ports.
> 3. **Roadmap (step 8).** Tick only box <id>. Other sessions are working on
>    <ids of running tasks> in parallel and tick their own.
> 4. **Splitting (step 3).** Allowed. Do the first part only and say so in your status
>    line, so the orchestrator can queue the rest.
> 5. **After `gh pr create`:** bind the PR (`mcp__ccd_pr__bind_pr` if `get_status` doesn't
>    show it) and turn on Auto-fix and auto-archive-on-close with `mcp__ccd_pr__set_monitor`.
>    When Auto-fix wakes you for CI failures, merge conflicts or review comments, fix them
>    and push. Never merge.
> 6. If the spec leaves a product decision that the "simplest reasonable option" rule
>    can't settle, stop and say so instead of guessing.
> 7. **Model.** The orchestrator rated this task **<tier>** and started you on <model> at
>    <effort> effort. If it turns out clearly harder than that (domain calculations,
>    migrations, API or isolation work the rating missed), stop before building and ask
>    for a stronger model rather than pushing through.
>
> End every turn with one status line the orchestrator can read:
> `STATUS: PR #<n> open` · `STATUS: PR #<n> open — split, <rest id> left` ·
> `STATUS: needs a stronger model — <reason>` · `STATUS: blocked — <reason>`

## background

> This session is one of up to <max> workers started by an orchestrator session that is
> working through `docs/roadmap.md`. Each worker owns one roadmap task and one PR; the
> owner reviews and merges. Other workers are changing other parts of the app at the same
> time, so keep the change scoped to this task, and expect to rebase if another PR lands
> first. Running in parallel right now: <id: title, for each running task>.
