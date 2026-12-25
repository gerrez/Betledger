# One-time setup (owner)

Steps that need you, in order. Claude can't (and shouldn't be able to) do these.

## 1. Create the GitHub repo and push

From the project folder:

```bash
gh repo create betledger --private --source . --remote origin --push
```

## 2. Protect `main`

This is the real safety net. `.claude/settings.json` blocks pushing to `main`, but only
GitHub can *enforce* it.

GitHub → repo → **Settings → Rules → Rulesets → New branch ruleset**:

- Target: default branch (`main`), enforcement **Active**
- ✅ Restrict deletions
- ✅ Require a pull request before merging (0 approvals is fine when you're solo; you are
  the one clicking merge)
- ✅ Require status checks to pass → add **`checks`** (the job in `ci.yml`; it shows up
  after the first CI run)
- ✅ Block force pushes

> Rulesets on **private** repos need GitHub Pro (or Team). On GitHub Free, either upgrade,
> make the repo public, or accept that the Claude-side deny rules are the only guard.

## 3. Starter kit CI files

The starter kit shipped `.github/workflows/tests.yml` and `lint.yml`. `ci.yml` covers both
(plus static analysis), and `lint.yml` expects Flux Pro secrets you don't need. Suggested:
delete both so each PR runs one workflow. Claude left them for you to decide.

## 4. Connect Claude Code on the web

1. Go to <https://claude.ai/code> and connect GitHub.
2. Install the Claude GitHub app on **only** the `betledger` repository.
3. Create a cloud environment for the repo:
   - **Network access: Limited** (the default allowlist covers package registries such as
     Packagist and npm). Full internet isn't needed.
   - Add **`boost.laravel.com`** to the allowed domains. Laravel Boost's `search-docs`
     tool calls it for version-specific Laravel/Livewire/Flux docs. Everything else in
     Boost works offline.
   - No environment variables or secrets are needed; `.env` is generated from
     `.env.example` by `.claude/hooks/session-start.sh`.
   - If the first session reports that `php`, `composer` or `node` is missing, add an
     install step to the environment's setup script.
   - The app needs PHP's **bcmath** extension (`ext-bcmath` in `composer.json`), and
     the default cloud image doesn't ship it. Add this to the environment's setup script:
     `apt-get update && apt-get install -y php8.3-bcmath`. Without it `composer install`
     fails in the session-start hook.

## 5. First cloud session (smoke test)

Prompt: _"Do the next unchecked task in docs/roadmap.md."_

That's the harness smoke-test task. Check that the PR appears, CI is green, and the
description reports the hook ran. Then merge it yourself.

## Day-to-day loop

1. Start a cloud session: "Do the next unchecked task in docs/roadmap.md" (or a specific one).
2. Review the PR on GitHub. Request changes in the session or with PR comments.
3. Merge when CI is green and you're happy.

## Keeping Laravel Boost current

Every month or so, or after upgrading Laravel/Livewire/Flux, run:

```bash
composer update laravel/boost
```

```bash
php artisan boost:update
```

Then commit the changes to `CLAUDE.md` and `.claude/skills/`. Boost only targets Claude Code
(`boost.json` → `agents`). Keep it that way unless you start using another AI editor.

## Production: run the scheduler

Two daily jobs only run if the server runs Laravel's scheduler: deleting bets for good 30
days after they were deleted, and updating exchange rates from the European Central Bank.
On your own server, add this cron entry (with the app's folder); on Laravel Cloud, turn on
the scheduler for the environment:

```bash
* * * * * cd /path/to/betledger && php artisan schedule:run >> /dev/null 2>&1
```

The server needs to reach `www.ecb.europa.eu` over HTTPS. To update the rates by hand:

```bash
php artisan rates:update
```

Automatic updates are on for every account in another currency than your base currency, so
the first run replaces the rates you typed. To keep one, untick **Update rate
automatically** on the account (Accounts → Edit) before the first run.

## Running locally

```bash
composer run dev
```

Then open <http://localhost:8000> and sign in. The app has no registration page;
create an account with (it asks for the password)

```bash
php artisan user:create you@example.com "Your Name" --timezone=Europe/Copenhagen --currency=DKK
```

(without a terminal, e.g. in a host's command runner, it generates a password and
prints it once). `--timezone` defaults to UTC and `--currency` to EUR; either way, on the
first sign-in Home asks the user to confirm both before they add a bookmaker.

or load the demo accounts:

```bash
php artisan db:seed
```

This creates `demo@example.com` (bookmakers and lists to try things with),
`other@example.com` (a second user whose data the demo user must never see) and
`new@example.com` (an empty account, to see the setup card a new user gets on Home), all
with the password `password`. Running it again resets these accounts to the demo data;
other accounts are left alone. It does nothing in production.
