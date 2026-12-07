---
name: orchestrate
description: "Run a queue of roadmap tasks as separate Claude Code sessions, at most 3 at a time. Each session implements one task and opens a PR; when a PR merges, its session is archived and the next task in the queue starts. Use only when the owner asks to orchestrate, run the roadmap in parallel, or types /orchestrate. Arguments: optional roadmap ids in order (e.g. `8.1 8.6 8.12`); without them, propose the next unchecked items from docs/roadmap.md."
disable-model-invocation: true
argument-hint: "[roadmap ids…] [--max 3]"
---

# Orchestrate roadmap sessions

You are the **orchestrator**. You keep a queue of roadmap tasks and up to **3** worker
sessions running, one task and one PR each. When a worker's PR merges, you archive it
and start the next task. You never write app code, push to a worker's branch or merge.

Every wake-up (the owner, a worker ending a turn, a loop wakeup) runs the same
**reconcile** pass. Take state from the session list, the PRs and `origin/main`, not
from memory; the ledger ([references/ledger.md](references/ledger.md)) only helps you
carry on after compaction.

## Setup (first run)

If `orchestrator-ledger.md` already exists in your scratchpad directory, this is not the
first run: skip setup and go straight to reconcile. Any ids passed now go to the end of
the queue, after the owner confirms them.

1. **Queue:** the owner's ids in their order, or else the unchecked `- [ ]` items of
   `docs/roadmap.md` top to bottom, following a phase intro's **Suggested order** where
   it gives one. Skip "Later, when needed", "Considered and left out", research items,
   owner or design work and anything waiting on an owner decision.
2. **Dependencies:** a task waits for an earlier one it names ("via 2.9") or that
   changes the same screen, form, table or domain class. Unsure means dependent.
3. **Confirm** the queue, dependencies, max (default 3; there are only three worker
   previews, `betledger-1` to `-3`) and skipped items with the owner.
   Start nothing before they say yes.
4. Write the ledger. If `mcp__ccd_settings__get_settings` shows `auto_archive_on_pr_close`
   off, ask once whether to turn it on; change it only on a yes.
5. Run reconcile.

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
   - **`STATUS: … split, <rest id> left`:** add the rest to the front of the queue,
     depending on this task. Keeps its slot.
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
`use_worktree: true`, `name: "rm-<id>"`, `title: "Roadmap <id>: <short title>"`,
`branch_name` (task slug), and `prompt` + `background` from
[references/worker-brief.md](references/worker-brief.md). The brief points the worker at
the `roadmap-task` skill and only adds what parallel work changes. Give each worker the
lowest free **slot** (1 to max); it picks the worker's preview (`betledger-<slot>`, port
8765 + slot). Record the slot in the ledger.

If the app refuses because an event, not the owner, started this turn: don't retry.
Propose it with `initiation: "own_initiative"`, list it under Proposed in the ledger, and
send a `PushNotification` if available.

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
- `archive_session` and the worker's `set_monitor` call may ask the owner for approval
  outside auto or bypass permissions mode.
