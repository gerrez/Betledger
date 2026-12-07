#!/usr/bin/env bash
# Pre-PR gate.
#
# As a PreToolUse hook (Bash and PowerShell), reads the tool call as JSON on stdin and
# blocks `gh pr create` until the pre-pr skill (.claude/skills/pre-pr) has reviewed the
# commit the PR would be opened from. Every other command passes straight through.
#
# `pre-pr-gate.sh --record`, run by the skill once its reviews are done and committed,
# marks the current commit as reviewed. The marker lives in the worktree's git directory,
# so it is never committed and each worktree has its own.
set -uo pipefail

marker_name="pre-pr-reviewed"

if [ "${1:-}" = "--record" ]; then
  head=$(git rev-parse HEAD) || exit 1
  branch=$(git rev-parse --abbrev-ref HEAD)
  if [ "$branch" = "main" ]; then
    echo "pre-pr: on main; reviews are recorded on feature branches only." >&2
    exit 1
  fi
  if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    echo "pre-pr: uncommitted changes; commit them before recording the review." >&2
    exit 1
  fi
  marker=$(git rev-parse --path-format=absolute --git-path "$marker_name") || exit 1
  printf '%s\n' "$head" >"$marker"
  echo "pre-pr: recorded review of $branch at ${head:0:7}."
  exit 0
fi

input=$(cat)

# Fast path: most tool calls have nothing to do with pull requests.
case "$input" in
  *"gh pr create"* | *"gh pr new"*) ;;
  *) exit 0 ;;
esac

# Work out which directory the PR would be created from: the session's cwd, or the
# directory a leading `cd <dir> &&` (or `;`) moves to. Prints nothing when the command
# does not actually run `gh pr create`, e.g. a commit message that mentions it.
target_dir=$(printf '%s' "$input" | php -r '
    $call = json_decode(stream_get_contents(STDIN), true);
    $command = (string) ($call["tool_input"]["command"] ?? "");
    $cwd = (string) ($call["cwd"] ?? getcwd());
    if (! preg_match("/(^|[;&|(\\n])\\s*gh\\s+pr\\s+(create|new)\\b/", $command)) {
        exit(0);
    }
    if (preg_match("/^\\s*cd\\s+(?:\"([^\"]+)\"|\x27([^\x27]+)\x27|(\\S+))\\s*(?:&&|;)/", $command, $m)) {
        $dir = $m[1] !== "" ? $m[1] : ($m[2] !== "" ? $m[2] : $m[3]);
        $isAbsolute = preg_match("#^([A-Za-z]:[\\\\/]|/|~)#", $dir) === 1;
        $cwd = $isAbsolute ? $dir : $cwd."/".$dir;
    }
    echo $cwd;
')

[ -n "$target_dir" ] || exit 0

# Only gate repositories that ship this gate (and so the pre-pr skill).
toplevel=$(git -C "$target_dir" rev-parse --show-toplevel 2>/dev/null) || exit 0
[ -f "$toplevel/.claude/hooks/pre-pr-gate.sh" ] || exit 0

head=$(git -C "$target_dir" rev-parse HEAD 2>/dev/null) || exit 0
marker=$(git -C "$target_dir" rev-parse --path-format=absolute --git-path "$marker_name")

if [ -f "$marker" ] && [ "$(tr -d '[:space:]' <"$marker")" = "$head" ]; then
  exit 0
fi

{
  echo "Blocked: commit ${head:0:7} has not been through the pre-PR review."
  echo "Run the pre-pr skill (/pre-pr): it runs /simplify, /code-review and"
  echo "/security-review, fixes what they find, re-runs the checks and records the review."
  echo "Commits made after a review need a new one. Then run gh pr create again."
} >&2
exit 2
