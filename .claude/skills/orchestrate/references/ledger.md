# Ledger

The orchestrator's notes file: `orchestrator-ledger.md` in its scratchpad directory.
Rewrite it after every reconcile, so a compacted or restarted orchestrator can carry on.
It is a record, not the source of truth: the session list, the PRs and `origin/main` win
when they disagree with it.

```markdown
# Orchestrator ledger
max: 2
## Queue (not started, in order)
- 8.6 One money format — Complex (domain money formatting) — after: none
- 8.7 Settled bets lead with profit — Simple (layout only) — after: 8.6
## Running
- 8.1 Statistics fits a phone — Moderate, Sonnet · high — slot 1, session local_abc (rm-8-1), PR #52 open
## Proposed (start was refused, card shown to the owner)
- 8.9 Statistics hierarchy — proposal task_xyz
## Done
- 8.12 Branded error pages — PR #53 merged, archived
## Needs the owner
- 8.2 — PR #54 closed without merging
```
