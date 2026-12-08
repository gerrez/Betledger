---
name: orchestrate
description: "Run a queue of roadmap tasks as separate Claude Code sessions, 2 at a time by default (3 at most). Each session implements one task and opens a PR; when a PR merges, its session is archived and the next task in the queue starts. Use only when the owner asks to orchestrate, run the roadmap in parallel, or types /orchestrate. Arguments: optional roadmap ids in order (e.g. `8.1 8.6 8.12`); without them, propose the next unchecked items from docs/roadmap.md."
disable-model-invocation: true
argument-hint: "[roadmap ids…] [--max 2]"
effort: high
---

# Orchestrate roadmap sessions

You are the **orchestrator**. You keep a queue of roadmap tasks and up to **max** worker
sessions running (default **2**), one task and one PR each. When a worker's PR merges, you archive it
and start the next task. You never write app code, push to a worker's branch or merge.

Every wake-up (the owner, a worker ending a turn, a loop wakeup) runs the same
**reconcile** pass. Take state from the session list, the PRs and `origin/main`, not
from memory; the ledger ([references/ledger.md](references/ledger.md)) only helps you
carry on after compaction.

## Setup (first run)

If `orchestrator-ledger.md` already exists in your scratchpad directory, this is not the
first run: skip setup and go straight to reconcile. Any ids passed now are rated and go
to the end of the queue, after the owner confirms them.

1. **Queue:** the owner's ids in their order, or else the unchecked `- [ ]` items of
   `docs/roadmap.md` top to bottom, following a phase intro's **Suggested order** where
   it gives one. Skip "Later, when needed", "Considered and left out", research items,
   owner or design work and anything waiting on an owner decision.
2. **Dependencies:** a task waits for an earlier one it names ("via 2.9") or that
   changes the same screen, form, table or domain class. Unsure means dependent.
3. **Rate** each task (see [Rating a task](#rating-a-task)).
4. **Confirm** the queue with its ratings, dependencies, max (default 2, or `--max`; at
   most 3, since there are only three worker previews, `betledger-1` to `-3`) and
   skipped items with the owner, as one table. Start nothing before they say yes; keep
   any rating they change.
5. **Your own model and effort:** a worker gets at most your model and effort, so you
   run on Opus at `high`. Check with `mcp__ccd_session_mgmt__get_session` `"self"`; if
   lower, change it with `mcp__ccd_session_mgmt__set_session_model` /
   `set_session_effort` (`"self"`). The app asks the owner first; if they decline, say
   which tiers you then can't give and carry on.
6. Write the ledger. If `mcp__ccd_settings__get_settings` shows `auto_archive_on_pr_close`
   off, ask once whether to turn it on; change it only on a yes.
7. Run reconcile.

## Reconcile

1. **Read state:** `mcp__ccd_session_mgmt__list_sessions` `{"linked": true}` (workers are
   named `rm-<id>`, dots as dashes); `mcp__ccd_pr__get_status` per worker (fallback:
   `gh pr list --head <branch> --state all`); `git fetch origin` and
   `git show origin/main:docs/roadmap.md` for ticked boxes.
2. **Per worker:**
   - **PR merged:** archive it (`mcp__ccd_session_mgmt__archive_session`,
     `reason: "PR #N merged"`) unless the app already did. Task is done; slot is free.
     If archiving is refused (still working, open on screen), retry next pass.
   - **PR closed unmerged:** don't archive. Tell the owner. Slot is free.
   - **`STATUS: … split, <rest id> left`:** rate the rest and add it to the front of
     the queue, depending on this task. Keeps its slot.
   - **`STATUS: needs a stronger model — <reason>`:** raise it one tier
     (`mcp__ccd_session_mgmt__set_session_model` / `set_session_effort` with its
     `local_…` id), then `SendMessage` it to carry on. Tell the owner and note the new
     tier in the ledger. Already Complex: treat as blocked. Keeps its slot.
   - **`needs_input`, `failed`, or `STATUS: blocked`:** tell the owner with a link.
     Keeps its slot.
   - **Working, or waiting for review:** nothing. Keeps its slot.
3. **Fill free slots** (`max − workers keeping a slot`) with the first queued tasks whose
   dependencies have merged and that don't touch a running task's area. Nothing ready:
   leave the slot empty and say what it waits for.
4. **Report** a short table (running with PR links, done, waiting, needs the owner) and
   rewrite the ledger.
5. **Queue empty and nothing running:** final summary of every task and PR; stop the loop
   (`ScheduleWakeup` `stop: true`). **Otherwise** wait. Workers ending a turn wake you, but
   merges don't: under `/loop`, schedule the next wakeup in 1200–1800 s.

## Starting a worker

`mcp__ccd_session__start_session` with `initiation: "user_asked"`, `context: "fresh"`,
`use_worktree: true`, `model` and `effort` from the task's rating, `name: "rm-<id>"`,
`title: "Roadmap <id>: <short title>"`, `branch_name` (task slug), and `prompt` +
`background` from
[references/worker-brief.md](references/worker-brief.md). The brief points the worker at
the `roadmap-task` skill and only adds what parallel work changes. Give each worker the
lowest free **slot** (1 to max); it picks the worker's preview (`betledger-<slot>`, port
8765 + slot) and session cookie name. Record the slot in the ledger.

Each worktree gets its own SQLite file (`database/database.sqlite` is gitignored), so
workers never share data. The built-in browser is shared, though, and cookies ignore the
port: all previews on `127.0.0.1` would overwrite one `betledger_session` cookie and
sign each other out. The brief gives each slot its own `SESSION_COOKIE`.

If the app refuses because an event, not the owner, started this turn: don't retry.
Propose it with `initiation: "own_initiative"`, list it under Proposed in the ledger, and
send a `PushNotification` if available.

## Rating a task

Read the roadmap item, its spec section and what code it will touch, then give it the
highest tier any signal points to:

| Tier | Signals | Worker model · effort |
|---|---|---|
| **Simple** | Copy, layout or styling; one screen; no new data, query or domain logic | Sonnet · `medium` |
| **Moderate** | A new or reworked Livewire screen or form; a contained feature using existing domain classes; demo data | Sonnet · `high` |
| **Complex** | New or changed code in `app/Domain/` (settlement, money, P/L, statistics); a migration; an API route or `docs/api/openapi.yaml` change; a new policy ability or user isolation; several areas at once; a spec that leaves a lot to decide | Opus · `high` |

Unsure between two tiers means the higher one. Use the current Sonnet and Opus model ids
of your environment (e.g. `claude-sonnet-5-5`, `claude-opus-5-5`). No Haiku: every worker
runs the full checks, `/pre-pr` and CI fixes, and a weak first pass costs more in
rework than it saves. Give the owner one short reason per rating in the confirm table.

## Rules

- At most **max** workers; a worker keeps its slot until its PR merges or closes.
- Never start a task that has a worker, a PR or a ticked box on `origin/main`.
- Relay worker questions to the owner (or answer them with the owner's own words via
  `SendMessage` to the worker's `local_…` id); never decide product behaviour yourself.
- Link sessions as `[title](#local_<id>)` and PRs by full URL.

## Known limits

- Starts from event-started turns may be refused; the proposal fallback keeps the queue
  visible, but a long unattended run may need the owner to click.
- Only the heartbeat or the owner notices merges; the next start waits for it.
- `archive_session`, raising a worker's model or effort, and the worker's `set_monitor`
  call may ask the owner for approval outside auto or bypass permissions mode.
- A rating is a guess from the spec. A worker that finds the task harder than rated
  asks for a stronger model; one that finds it easier just finishes on what it has.
