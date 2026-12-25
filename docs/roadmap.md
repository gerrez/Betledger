# Roadmap

Each unchecked item is meant to be **one cloud session → one PR**. Work top to bottom
unless the owner says otherwise: later tasks build on earlier ones. Tick the box in the
same PR that completes the task.

Every task: follow `CLAUDE.md` (checks, isolation tests, money rules), the relevant
sections of `docs/spec.md`, and the named mockup in `docs/design/project/`.

## Phase 0 — Harness

- [x] Laravel + Livewire starter kit (auth, profile settings)
- [x] Larastan, Pint, CI workflow, PR template
- [x] `CLAUDE.md`, `.claude/settings.json`, cloud session-start hook
- [x] **Harness smoke test (first cloud session).** Add a `check` script to
      `composer.json` that runs `pint --test`, `phpstan analyse --memory-limit=1G` and
      `php artisan test` in sequence, and mention `composer run check` in `CLAUDE.md`'s
      Commands section. In the PR description, report whether the session-start hook ran
      cleanly (and how long it took). Proves the cloud setup, permissions and CI work end
      to end.

## Phase 1 — Design (with the owner, not a cloud task) ✅

- [x] Resolve the open scope decisions (see `docs/spec.md`)
- [x] Data model (tables, columns, money/odds types)
- [x] Screen designs: bet entry, bet list, settlement, statistics dashboard
- [x] Break the build into Phase 2 tasks below

## Phase 2 — Build v1

### Foundation

- [x] **2.1 App shell and theme.** Load Geist; add the spec's colour tokens (light and
      dark) to the Tailwind 4 theme; app layout with the bottom tab bar on phones and the
      sidebar on desktop (Home, Bets, New bet, Stats, Settings), replacing the starter
      kit's nav. Placeholder pages for routes that don't exist yet. Feature tests: every
      app route requires auth. Mockups: `Main`, `Statistics` (sidebar).
- [x] **2.2 Settlement calculator (domain only, no DB).** In `app/Domain/`: odds and
      money handling with bcmath (add `ext-bcmath` to `composer.json`), selection factors,
      bet factor, cash vs free-bet payout/profit, round half up once, and the "when is a
      bet settled" rule (any `lost`, or all decided). Unit tests for every worked example
      in the spec plus edge cases (free bet void, half results in accumulators).
- [x] **2.3 Base currency and bookmakers.** `users.base_currency` + `bookmakers` table,
      model, policy, factory. Settings: choose base currency. Bookmakers page: list,
      create, edit (name, currency, exchange rate; rate fixed at 1 when currency = base),
      deactivate. Isolation tests.
- [x] **2.4 Lists.** `sports`, `competitions`, `teams`, `markets`, `tipsters`, `tags`
      tables, models, policies, factories. A "Lists" page to rename entries and delete
      unused ones. Isolation tests (including: a competition/team can't belong to another
      user's sport).
- [x] **2.5 Bets schema.** `bets`, `selections`, `bet_tag`, `selection_team` migrations,
      models, relationships, casts (integer money, string odds), policies, factories with
      states (single, accumulator, free, settled). Enforce "base currency can't change
      once the user has bets". No UI.

### Recording bets

- [x] **2.6 New bet form: singles.** Per `NewBet` mockup: essentials first, "More details"
      folded; inline creation of list entries by typing a new name; currency and rate
      copied from the bookmaker; live payout/profit preview via the 2.2 calculator;
      validation (odds > 1, stake > 0). Tests include: can't attach another user's
      bookmaker, team, tag, etc.
- [x] **2.7 Accumulators and editing.** Single/Accumulator switch, add/remove selections,
      total odds; the same form edits an existing bet (open bets fully; settled bets
      re-settle via 2.9 rules).
- [x] **2.8 Bets list.** Per `Bets` mockup: Open / Settled / All tabs, bookmaker and sport
      filters, sorting, pagination, single and accumulator cards. No settling yet.

### Settling

- [x] **2.9 Settle service.** Domain action that applies selection results to a bet:
      status, payout, profit, settled_at; un-settle and re-settle; manual payout override
      (`payout_is_manual`), discarded when any result changes. Unit and feature tests.
- [x] **2.10 Inline settling.** Result buttons on pending selections in the bets list,
      result banner with Undo (per `Bets` mockup).
- [x] **2.11 Bet detail page.** Per `BetDetail` mockup: result, profit in bet and base
      currency, CLV, result buttons, clear result, manual payout override with warning,
      facts, delete with confirmation.

### Statistics

- [x] **2.12 Statistics service (domain).** Filters; totals (turnover, profit, ROI,
      strike rate, average odds, CLV, open stake); conversion to base currency with each
      bet's own rate; breakdowns (accumulators under every value); odds bands; cumulative
      profit series by day/week/month. Tested against a fixed fixture set with
      hand-checked expected numbers.
- [x] **2.13 Statistics page.** Per `Statistics` mockup: date ranges, filter chips, free
      bets toggle, KPI tiles, breakdown table with dimension tabs (and the
      accumulator note), odds-range bars, CLV panel. No chart yet.
- [x] **2.14 Profit-over-time chart.** Add the cumulative profit chart to the statistics
      page (pick a small chart library and justify it in the PR, or plain SVG).
- [x] **2.15 Home overview.** Per `Main` mockup: month selector, month profit card with
      sparkline, KPI tiles, open bets preview linking to the bets list.

### Polish

- [x] **2.16 Dark mode and phone pass.** Dark theme across all pages; check 44 px touch
      targets, `inputmode="decimal"` on odds/stake, focus states and labels; fix anything
      the earlier tasks missed.

## Phase 3 — v1.1 fixes and polish

From the owner's review of v1.

- [x] **3.1 Postgres in CI.** Production runs Postgres, but CI only tests SQLite (2.8
      shipped a sort that broke on Postgres and was only caught by hand). Add a Postgres
      job to the CI workflow next to the SQLite one (this task is explicitly allowed to
      change CI). Make the database-constraint tests in `BetIsolationTest` and
      `BetSchemaTest` assert that the row is rejected (e.g. `QueryException`) instead of
      matching SQLite's "FOREIGN KEY constraint failed" text. Update `CLAUDE.md`'s Stack
      section to say tests run on both.
- [x] **3.2 Confirm dialogs and dropdowns.** Replace every `wire:confirm` (browser
      `confirm()` popup) with one shared confirmation modal in the app's style: title,
      message, cancel, and a confirm button (danger style for deletes). Replace the native
      `<select>`s (`filter-select` component, bet form, Bookmakers, base currency) with
      one custom dropdown component built with Alpine and the theme tokens: keyboard
      navigation, focus states, 44 px targets on phones, dark mode. Flux free edition
      only (no Flux Pro, no new package without justification). Feature tests still pass;
      add tests where confirm behaviour changes.
- [x] **3.3 Bet form: 24-hour time and "More details".** The "Placed" and "Starts"
      fields are `datetime-local`, which shows AM/PM in English (US) browsers and can't
      be forced to 24-hour. Replace them with a date input plus a 24-hour time input
      (`HH:MM`, 00–23), stored as before. "More details" currently opens extra fields
      inside each selection further up the form as well as a section below the button;
      make the fields open where the user clicked (e.g. a per-selection toggle for
      selection details and the bet-level details directly below its own toggle).
      Feature tests for the time parsing and validation.
- [x] **3.4 Settle from the edit form.** On the edit page, each selection gets the same
      result buttons as the bet detail page (won, lost, void, half-won, half-lost, and
      clear), replacing the read-only result label. Saving applies results through the
      2.9 settle service, so un-settle/re-settle and the manual-payout rules behave
      exactly as on the detail page. Tests: results saved from the form, clearing a
      result un-settles, isolation.
- [x] **3.5 Page widths and welcome page.** Home (`overview`) and the Bets list are
      capped at `max-w-2xl`, while Statistics uses the full width. On desktop, make Home
      use the same width as Statistics with a layout that fills it (e.g. KPI tiles in
      one row, open bets beside the profit card); keep the phone layout. Decide whether
      the Bets list should widen too and note it in the PR. Redirect the public `/` page
      (still Laravel's welcome page) to the dashboard, or to login for guests.

## Phase 4 — Features

From "Later" in `docs/spec.md`, in priority order, plus features the owner asked for
(4.9 onwards). Each needs a short design pass (spec section, data model) in its first
PR; split into schema/domain and UI PRs when it is too big for one review.

- [x] **4.1a Sportmarket import: parser and mapping (domain).** Per "Import from
      Sportmarket" in `docs/spec.md`: read the orders CSV by header names, group rows by
      `Order Id`, drop failed fills, and map each order to bet data (stake, averaged
      odds, list names, pick, tags, notes) plus its result and reported payout, or to a
      skip/error with its reason. Add the `bets.external_ref` column. No UI. Unit tests
      against `tests/Fixtures/sportmarket/orders.csv`, one per case listed in the spec
      (won, lost, half results, push, status void, failed and all-failed orders, several
      fills with different results, cents-off P&L, `fb_ht`/`fb_et`, each market code).
- [x] **4.1b Sportmarket import: page.** An Import page linked from Settings: choose the
      bookmaker, upload the CSV, preview every order (bet to create, skipped with the
      reason, or error), then confirm; nothing is saved before confirming. Saving goes
      through the existing record and settle services in one transaction. Feature tests:
      upload and confirm the fixture, re-importing it creates nothing, a file with
      another currency is rejected, and isolation (list entries and `external_ref`
      duplicates are per user).
- [x] **4.2 CSV export.** Download all of the user's bets (one row per selection, with
      the bet's fields repeated) from Settings. Money in major units with the currency
      code, odds as entered. Isolation test. Link the download from the delete-account
      dialog too ("Download your bets first"): it is the only backup a user has.
- [x] **4.3 Bankroll.** Deposits and withdrawals per bookmaker, and balances (deposits −
      withdrawals + settled profit − open cash stakes). Shown per bookmaker and in total.
      Per "Bankroll" in `docs/spec.md`: `bankroll_transactions`, `App\Domain\Bankroll`
      (reusing the statistics totals), the Bankroll page, and the bookmaker currency lock.
- [x] **4.4a Cash out (full).** Cash out an open bet for the amount the bookmaker paid,
      recorded as its own settlement outcome (`bets.cash_out_amount`) so statistics and
      the bankroll stay correct; the amount can be changed and the cash out undone. Per
      "Cash out" in `docs/spec.md`: on the bet detail page, the bets list, the edit
      form, and in the export and import (column `cash_out_amount`).
- [x] **4.4b Partial cash out.** Cash out part of an open bet while the rest of the stake
      stays on. Per the owner's answers under "Partial cash out (4.4b)" in "Open
      questions" and "Cash out" in `docs/spec.md`: each partial cash out recorded
      (`partial_cash_outs`), the last one undoable, "In open bets" the stake still on and
      the amounts taken in the balance, the whole bet in statistics once it settles, and
      in the export and import (column `partial_cash_outs`).
- [x] **4.5 Merging list entries.** Merge duplicates (e.g. two spellings of a team) on
      the Lists page; bets move to the kept entry.
- [x] **4.6 Import in BetLedger's own format.** Import the 4.2 export format, reusing the
      4.1 upload/preview/confirm flow.
- [x] **4.7 Automatic exchange rates.** Rates for accounts in another currency than the
      base currency update daily from the European Central Bank's free reference rates
      (no key; only rates are requested, no user data is sent).
      - A scheduled daily command sets each account's `exchange_rate`, going via EUR
        when the base currency is not EUR.
      - Per account, an "Update rate automatically" checkbox, on by default; unticked,
        the hand-typed rate stays. The account shows the date of its last automatic
        update.
      - A currency the ECB doesn't list (either side of the pair) keeps its hand-typed
        rate.
      - A failed fetch, or a day with no new rate, keeps the last rate; the next run
        tries again.
      - Bets still copy the account's current rate when saved, backdated and imported
        ones too; saved bets never change.
      - Tests: unit tests for the cross rate and its rounding; feature tests for the
        command (updates, unticked account, unlisted currency, failed fetch, saved bets
        unchanged, all with a faked HTTP response) and for the checkbox, including that
        user B cannot change user A's account.
- **4.8 Each-way and system bets.** Dropped (owner, December 2026): the owner places
  neither. See "Each-way and system bets" under "Open questions" in `docs/spec.md`.
- [x] **4.9 Probability and bet value (first version).** Asked for by the owner. Two
      optional bet fields: `probability` (a percentage) and `bet_value`, calculated as
      total odds × probability (`App\Domain\BetValue`) or entered directly when there is
      no probability. In the bet form's "More details", on the bet detail page, and on
      `POST /api/v1/bets` (contract 1.1.0). Void and half results are not taken into
      account yet; see "Probability and bet value" under "Open questions" in
      `docs/spec.md`. Unit tests for the calculation and validation; feature tests for
      the form (create, edit, recalculation), the detail page and the API.
- [x] **4.10 Account types: bookmakers, wallets and virtual accounts.** Asked for by the
      owner. Today every account is a bookmaker. Money also sits in e-wallets and bank
      accounts, and the owner wants made-up accounts to split money between, for
      example one bankroll per strategy.
      - Three types: **bookmaker** (holds bets, as today), **wallet** (real money
        outside a bookmaker, no bets) and **virtual** (a made-up account, no bets).
        Only bookmaker accounts appear in the bet form, the import and the API.
      - **Transfers** between any two accounts: one entry that takes money out of one
        and puts it into the other. The two amounts can differ when the currencies do.
        Deposits and withdrawals stay for money that comes from or goes to outside
        BetLedger.
      - **Counts in total balance**: a checkbox on every account, whatever its type.
        It starts ticked for bookmakers and wallets and unticked for virtual accounts.
        An account that doesn't count still shows its own balance, but it's left out of
        the total, so a transfer to or from it changes the total by that amount (owner,
        December 2026).
      - Bankroll shows every account, grouped by type, with the same balance rules as
        4.3. Accounts that don't count in the total are marked "Not in total".
      - Design pass first: decide whether to add a `type` column to `bookmakers` (the
        API and the export say "bookmaker") or rename the concept to accounts, and how
        transfers are stored (two linked `bankroll_transactions` or their own table).
        Write the result in "Bankroll" in the spec.
      - Split into 4.10a (schema, domain, transfers, unit tests) and 4.10b (Bookmakers →
        Accounts page and Bankroll page). Tests: balances with transfers in one and in
        two currencies; the total with and without accounts that don't count, and a
        transfer between a counted and an uncounted account; a wallet or virtual
        account can't hold a bet (form, import, API); a transfer can't use another
        user's account; isolation.
      - **4.10a done in PR #64**: design pass ("Account types (4.10)" in the spec: a `type` column
        on `bookmakers`, transfers in their own `bankroll_transfers` table), schema,
        `RecordTransfer`, balances and the bookmaker-only rule. Left for 4.10b: the
        Accounts and Bankroll pages, demo data, and the bookmaker filters on the Bets
        and Statistics pages (only bookmakers there).
- [x] **4.11 Searchable lists.** Asked for by the owner. After an import the Teams and
      Competitions tabs on the Lists page hold hundreds of entries, with no way to find
      one.
      - A search field above the open list. It filters by name as you type, ignoring
        case, and matches anywhere in the name, the same way on SQLite and Postgres
        (`LOWER(name) LIKE ?` with `%` and `_` escaped, as in 6.3). The search is kept
        in the URL and stays when you switch tabs.
      - Shows "n of m" and a "No teams match ‘…’" empty state. Competitions and teams
        stay grouped by sport, and a sport with no matches is hidden.
      - Tests: case, wildcard characters, every tab, and another user's entries never
        match.
- [x] **4.12 Deleting tags that are in use.** Asked for by the owner. A tag on any bet
      shows "In use" and can't be deleted. Tags are labels, so deleting one should just
      take it off its bets.
      - On the Tags tab every tag gets Delete. When the tag is in use, the confirmation
        says so plainly: "‘Value’ is on 42 bets (3 of them recently deleted). Deleting
        it removes it from those bets. Statistics by tag and bets-list filters on it
        will no longer show it. This can't be undone." The bets themselves are kept.
      - The tag is removed from every bet, deleted bets included, and then deleted, in
        one transaction in a domain action. The 6.11 rule that deleting an entry also
        deletes the deleted bets that use it for good does not apply to tags.
      - Sports, competitions, teams, markets and tipsters keep blocking deletion while
        in use, as today (4.5 merging is the way out for those).
      - Update "Deleting list entries" in the spec's open questions. Tests: bets and
        deleted bets lose the tag and are otherwise unchanged; the other lists are
        still blocked; another user's tag can't be deleted.

## Phase 6 — From the November 2026 review

From a review of the app after 4.1b (code, views and tests were read; the app was not
run). Items are in priority order within the phase. They are independent of Phase 5.
Suggested order together with the open Phase 4 items, for the owner to confirm:
**6.1, 6.2, 4.2, 6.3, 6.4, 6.5, 6.6, 6.7, 4.5, 6.8, 6.9, 4.3**, then the rest. Related
owner decisions are under "Open questions" in `docs/spec.md` ("From the November 2026
review"); where a task says "default", build that unless the owner has answered.

Every task keeps the rules in `CLAUDE.md`: integer money, decimal-string odds,
calculations in `app/Domain/`, every query through the user's relations, an isolation
test for anything that reads or changes user data.

### Correct dates

- [x] **6.1 Statistics by event date.** Profit over time, the Home month card and the
      statistics date range put a settled bet in the period of its `settled_at`, which
      `SettleBet` stamps with `now()` (`app/Domain/Bets/SettleBet.php`). So a Saturday
      bet settled on Monday, or last month's bets entered today, land in the wrong
      period. Performance belongs to when the bet was decided, not to when its result
      was typed in. `settled_at` keeps its meaning (when the result was recorded) and
      keeps driving the bankroll (4.3), where a balance follows the money.
      - Schema: a new migration adds `bets.event_at` (datetime, indexed with
        `user_id`), fills it for existing bets by the rule below with the query
        builder (must hold on SQLite and Postgres), then makes it not null.
      - Rule, as one class in `app/Domain/Bets/`: the latest `event_starts_at` among
        the bet's selections (an accumulator is decided by its last leg), else
        `placed_at`; never before `placed_at`. Sportmarket imports have only a game
        date, so they use the same instant as their `settled_at` (the game date at
        23:59 UTC). Recompute whenever a bet is recorded, edited or imported (bet
        form, `POST /api/v1/bets`, Sportmarket import); settling doesn't change it.
      - Statistics: `StatisticsQuery` filters settled bets by `event_at` (open bets
        still by `placed_at`); profit over time, the Home month card and its month
        selector (`Overview\Index`) group by `event_at`. `BankrollQuery` and the
        "Recently settled" sort keep `settled_at`.
      - Page: one line under the statistics range picker: "Settled bets count on the
        date of their event."
      - The API's bet response is unchanged (`event_at` is internal); the CSV export
        (4.2) is unchanged.
      - Update `docs/spec.md`: the Statistics filters line ("by settlement date"), the
        profit-over-time note (2.12), the Home overview note (2.15) and the bet fields
        table; answer the open question below.
      - Tests: unit tests for the rule (single with and without a start, an
        accumulator, a start before `placed_at`, an import); feature tests that a bet
        settled after its event counts in the event's month on the statistics page and
        on Home, that changing a start time in the edit form moves it, that the
        bankroll still uses `settled_at`; isolation.
- [x] **6.2 Per-user time zone.** Everything is entered, shown and grouped in UTC
      (`config/app.php`), so a user in Denmark sees "now" one or two hours behind and a
      bet settled at 23:30 UTC counts on the wrong day. Answers the 2.6 open question.
      - Schema: `users.timezone` (IANA name, default `UTC`), validated with Laravel's
        `timezone` rule. Storage stays UTC; convert only at the edges.
      - Setting: a "Time zone" field in Settings (next to the base currency), using the
        3.2 dropdown. Registration pre-fills it from the browser
        (`Intl.DateTimeFormat().resolvedOptions().timeZone`), falling back to UTC.
      - One place for the conversion: a small class under `app/Domain/` that turns a
        UTC instant into the user's local date/time and a local date + time into UTC.
        Use it in the bet form (Placed, Starts, Settled; parsing and pre-filling), in
        every formatted date (bet cards, bet detail, import preview), in
        `StatisticsFilter` (a "from/to" day means that day in the user's zone), in the
        profit-over-time buckets and in the Home month selector. No `->format()` on a
        UTC date in a component or view after this task.
      - Sportmarket import: `settled_at` (and with it the 6.1 `event_at`) becomes the
        end of the game date in the user's zone instead of 23:59 UTC; `placed_at` in the file is already UTC.
      - Existing bets are not shifted (see the open question); say so in the PR.
      - Tests with `Europe/Copenhagen`: a bet on each side of local midnight, a day on
        each side of a daylight-saving change, date-range boundaries, and that two
        users with different zones each see their own days.

### Finding and entering bets

- [x] **6.3 Bets list: search and more filters.** `App\Livewire\Bets\Index` filters by
      bookmaker and sport only, 20 bets per page; after an import of ~600 bets a single
      bet can't be found.
      - Add a text search (event name, pick, team, competition and notes) and filters
        for tipster, tag, competition, market, bet type and a placed/settled date
        range, all as `#[Url]` properties so a filtered list can be linked to (6.7
        needs that).
      - Reuse the statistics conditions instead of writing them twice: move the `where`
        clauses of `StatisticsQuery::filtered()` into one query class under
        `app/Domain/Bets/` that both the statistics query and the bets list call with a
        `StatisticsFilter`-style value object; the list adds the text search and its
        Open/Settled/All tab.
      - Text search must behave the same on SQLite and Postgres: compare
        `LOWER(column) LIKE ?` with a lower-cased term and escaped `%`/`_`; no `ILIKE`.
      - UI: a search field above the tabs; the extra filters behind one "Filters"
        button (a sheet on phones) so the phone header stays two rows; active filters
        shown as removable chips like on the statistics page; "n bets" count and an
        empty state for "no bets match".
      - Tests: each filter, the search (case, wildcard characters), combined filters,
        pagination reset on change, and that neither search nor a filter id from
        another user reveals that user's bets.
- [x] **6.4 Duplicate a bet and "Save and add another".** `Bets\Create` pre-fills only
      the bookmaker and sport of the latest bet. The same event at two bookmakers, or
      an evening of similar bets, means retyping everything.
      - "Duplicate" on the bet detail page opens `bets/create?from={bet}`: every field
        copied except placed (now), results, payout, closing odds and `external_ref`.
        The source bet is loaded through `$user->bets()` and the policy, so another
        user's id is a 404.
      - A second submit button on the new-bet form, "Save and add another": saves,
        shows "Bet saved" and stays on the form with bookmaker, sport, competition,
        tipster, tags and placed date kept, and event, pick, odds and stake cleared.
      - Tests: the copied and the cleared fields, an accumulator copy, isolation.

### Statistics

- [x] **6.5 Risk figures (domain and page).** `Totals` has no measure of variance, so the
      page can't say whether a bad run is normal or how much bankroll the staking needs.
      - Domain, in `app/Domain/Statistics/`: over the settled bets in `event_at`
        order (6.1; ties by id), in base currency — **max drawdown** (largest fall of
        cumulative profit from an earlier peak, with the dates of the peak and the
        low), **current drawdown**, **longest winning and losing streak** and the
        current streak (pushes neither extend nor break a streak; use the existing
        `isWin`/`isLoss` of `BetFigures`), **biggest win and biggest loss** (with the
        bet, so the page can link to it), **average stake** (cash bets only, like
        turnover; integer division rounded half up once).
      - Page: a "Risk" panel on the statistics page under the KPI tiles, respecting
        the filters. Not on Home.
      - Define each figure in the Statistics section of `docs/spec.md`.
      - Unit tests against the 2.12 fixture set with hand-checked numbers, including:
        no settled bets, only wins, a drawdown that has recovered, free bets.
      - Depends on 6.1 (bets must be in event order for streaks to mean anything).
- [x] **6.6 Break-even strike rate.** A strike rate of 45 % says nothing without the
      odds, and "average odds" is an arithmetic mean of `total_odds`
      (`StatisticsCalculator`), which one accumulator at 50.0 among twenty bets at 2.0
      turns into 4.3.
      - Add **break-even strike rate** = mean of `1 ÷ total_odds` over the same bets
        the strike rate counts (wins and losses, no pushes), calculated with bcmath
        and rounded once for display. Show it under the strike-rate tile ("needs
        51.3 % to break even") and as a column in the breakdown table and odds bands.
      - Keep "average odds" as defined; add the median next to it only if it fits the
        tile.
      - Spec: add the definition. Unit tests with hand-checked values.
- [x] **6.7 From a statistics row to its bets.** Breakdown rows and odds bands are plain
      text; "Tennis −12 % ROI" can't be followed up.
      - Each breakdown row and odds band links to the bets list with the page's current
        filters plus that row's value (and the settled tab). The "no competition / no
        tipster / …" rows link with an explicit "none" filter value.
      - The count on the linked list must equal the row's count; assert that in a
        feature test per dimension. Odds bands need a total-odds range filter on the
        list (URL only, shown as a chip).
      - Depends on 6.3.
- [x] **6.8 Sortable breakdown; month and weekday.** Breakdown rows are always ordered by
      settled count, then label, so the best and worst rows can't be ranked, and there
      is no profit-per-month table.
      - Sorting: column headers on the breakdown table sort by bets, turnover, profit,
        ROI, strike rate or CLV, ascending/descending, kept in the URL. Sort in the
        calculator (it owns the rows), with label as the tie-breaker; rows without a
        value for the sorted column (no ROI because no turnover) go last.
      - Dimensions: add `Month` (settlement month, newest first by default) and
        `Weekday` (Monday–Sunday) to `Dimension`. They use the user's time zone once
        6.2 is in.
      - Unit tests for each sort and the two dimensions; a feature test for the URL
        state.

### Closing odds and import

- [x] **6.9 Quick closing odds.** The Sportmarket export has no closing odds, so the CLV
      panel is empty for imported bets, and adding them is Edit → More details per
      selection.
      - On the bet detail page each selection gets "Add closing odds" (or the existing
        closing-odds row becomes editable): one decimal input, saved on its own, CLV
        shown at once. Same validation as the form (> 1, decimal comma accepted).
      - Saving goes through `RecordBet` or a small domain action next to it, not a
        direct model update in the component, and never touches results or payout.
      - On the bets list, a "No closing odds" filter (via 6.3 if it is in, else skip)
        so the owner can work through them.
      - Tests: add, change, clear; invalid values; isolation.
- [x] **6.10 Import: warn about bets already entered by hand.** Duplicates are detected
      only by `external_ref`. Open orders are skipped by the import, and the owner
      sometimes logs them by hand, so the same bet is added again when the settled
      order is imported later.
      - In the mapping step, mark an order as a **possible duplicate** when the user
        has a bet without `external_ref` at the chosen bookmaker with exactly the same
        stake, placed at most 24 hours before or after the order, and the same event
        name (case-insensitive). Load the candidate bets once, not per order.
      - Sportmarket import only, not the BetLedger-format import.
      - Preview: possible duplicates get their own group with a link to the existing
        bet and are **not imported by default**; a checkbox per order (or "import
        anyway") includes them. Never merge or change the existing bet.
      - Spec: update "Import from Sportmarket" if the build differs from it. Tests:
        match (including event name in another case and both edges of the 24 hours),
        near misses (other stake, other bookmaker, other event name, outside the
        window), a bet with `external_ref` not matching, opt-in import, isolation.
- [x] **6.18 Editable settlement date.** Asked for by the owner: correct when a bet was
      settled. It affects the "Recently settled" sort, the bet page's "Settled" row, the
      CSV export, the API and, for a fully cashed-out bet, the date statistics count it
      on (`event_at`); a bankroll-over-time chart (9.7) may use it too.
      - Domain: `SettleBet` takes an optional "settled at" for the moment a bet becomes
        settled (default now, as today) and gets a method that changes the date of an
        already settled bet. Un-settling still clears it, a bet that stays settled keeps
        it. Reject a date before `placed_at` or in the future.
      - UI: a "Settled" `<x-date-input>` + 24-hour time pair (`DateFormat`, the user's
        time zone) on the edit form, shown only while the bet is settled; the bet
        detail's "Settled" row links to it.
      - When settling: the settle controls, a full cash out included, also take an
        optional settled date and time. Left empty, it is now. It applies when the bet
        becomes settled.
      - Partial cash-out dates stay as recorded.
      - Check first: a Sportmarket-imported bet without start times takes its statistics
        date from `settled_at` when a CSV export is re-imported, so an edited date would
        move it after an export and re-import. Say in the PR how that is handled.
      - Update the bets table row and the 2.9 and 3.4 notes in `docs/spec.md`.
      - Tests: unit tests for the validation; feature tests for setting the date when
        settling, changing it afterwards, and the "Recently settled" order following it;
        isolation.

### Safety

- [x] **6.11 Recently deleted bets.** `Bets\Show::delete()` removes the bet and its
      selections for good; one wrong tap loses the result history.
      - Soft-delete bets (`deleted_at`, new migration; `SoftDeletes` on `Bet`).
        Selections stay attached to the trashed bet. Check that every query on bets
        goes through the model so trashed bets drop out of lists, statistics, Home and
        the "in use" checks on Lists and Bookmakers.
      - Settings → "Deleted bets": the user's trashed bets with Restore and "Delete for
        good"; a scheduled command prunes bets trashed more than 30 days ago
        (`Prunable`).
      - `external_ref`: a trashed imported bet still blocks a re-import, which is
        right (deleting an imported bet should not make the next import bring it
        back); say so in the spec. Deleting for good frees it.
      - The delete confirmation text changes from "can't be undone" to "You can
        restore it from Settings for 30 days".
      - Tests: trashed bets are absent from every page and total, restore, prune with
        frozen time, isolation on restore and force-delete, on both databases.
      - Done, plus "Delete all for good" and pagination on the page (undoing a large
        import and importing it again needs them). Deleting a list entry deletes the
        deleted bets that use it for good, with a warning; deleted bets keep the
        currencies locked. See "Deleted bets" in the spec.
- [x] **6.12 Email verification: decide and make it true.** `User` has
      `implements MustVerifyEmail` commented out, so the `verified` middleware on the
      app routes does nothing, while registration is open to anyone.
      - Default (if the owner hasn't answered): turn verification on. Implement
        `MustVerifyEmail` on `User`; existing users and the seeded demo accounts get
        `email_verified_at` set (migration for existing rows, seeder for demo
        accounts); confirm a mail driver is configured in production in `docs/SETUP.md`.
      - Alternative if the owner wants a private app: remove the registration routes
        and the link on the login page instead, and create users with an Artisan
        command.
      - Tests: an unverified user is redirected from every app route; the starter
        kit's verification tests are enabled.
- [x] **6.13 Test deleting an account that has data.** `ProfileUpdateTest` deletes a user
      with no data. Bets reference bookmakers, tipsters and lists through composite
      foreign keys without cascade, so whether the delete succeeds depends on the
      order the database cascades in, and SQLite and Postgres may differ.
      - A feature test that creates a user with the full `DemoDataSeeder` data set
        (accumulators, tags, teams, settled and open bets), deletes the account
        through `DeleteUserForm`, and asserts every user-owned table is empty for that
        user and untouched for a second user. It must pass in both CI jobs.
      - If it fails on either database, fix it by deleting in dependency order inside
        a transaction in a domain action, not by loosening the foreign keys.

### Later, when needed

- [x] **6.14 Team and competition picker in the bet form.** The form uses native
      `<datalist>`s, which are awkward on phone keyboards, and renders every team of
      the sport into the page for each selection. `BetForm::sportSuggestions()` also
      runs two queries per selection on every render (40 for a 20-leg accumulator).
      - Replace the datalists with a combobox built on the 3.2 dropdown component:
        type to filter, pick with keys or touch, "Create ‘…’" as the last option;
        results fetched from the server on typing (debounced, capped at ~20), not
        rendered up front.
      - Load suggestions once per sport per render (memoise by sport id), not per
        selection.
      - Tests: existing bet-form tests keep passing; a query-count test for a 10-leg
        accumulator; isolation (suggestions never include another user's entries).
- [x] **6.15 Bulk actions and undoing an import.** A wrong import of 500 bets can only be
      removed one bet at a time (the 4.1b note says so).
      - Bets list: a "Select" mode with checkboxes, "Select all n matching", and the
        actions Delete and Add/Remove tag. Every action re-queries the ids through
        `$user->bets()` so posted ids of another user are ignored.
      - Imports: store an `import_batch` id (new nullable column, same value for all
        bets of one confirm) and add an "imported in batch" filter, so "undo the last
        import" is: filter, select all, delete.
      - Depends on 6.3; much safer after 6.11 (bulk delete becomes recoverable).
- [x] **6.16 Chart values and more date ranges.** The profit chart has no way to read a
      value (2.14 chose no tooltips), and the ranges are 30/90 days, this year, all
      time and custom.
      - Chart: tapping or hovering a point shows its date and cumulative profit in a
        small label (Alpine, no library); the same values are available to screen
        readers as a visually hidden table.
      - Ranges: add "This month", "Last month" and "Last year" to `DateRange`.
- [x] **6.17 Statistics performance.** `StatisticsQuery::bets()` loads every matching bet
      with seven relations on each render, and Home runs it twice. Fine at ~600 bets;
      revisit when a page takes over ~300 ms or a user passes ~10,000 bets.
      - First, cheap: on Home, get the open stake with one aggregate query instead of
        a second full load; add indexes on `selections (user_id, sport_id)`,
        `(user_id, competition_id)`, `(user_id, market_id)` and
        `bets (user_id, status)` in a new migration.
      - Then, only if still slow: load plain rows (no models) for the calculator, or
        cache the `BetFigures` list per user and filter, invalidated when any of the
        user's bets changes. Do not move the calculations into SQL: they must stay in
        `app/Domain/` and unit-tested.
      - Add a query-count test on the statistics page so regressions show up.
      - Done: the cheap step, then plain rows (still slow before them: the page took
        ~340 ms at 600 bets in the last 90 days, ~1.1 s at 2,000 and ran out of 128 MB
        before 5,000; now ~120 ms, ~225 ms and ~1 s at 10,000, measured on SQLite).
        Odds bands now find each bet's band once. Caching `BetFigures` was left out:
        it needs invalidation on every change to bets, list names, time zone, and is
        the next step if a user with ~10,000 bets finds the page slow.
- [x] **6.19 Reset account.** Asked for by the owner: delete all of one's bets and start
      over without deleting the account. Settings → Profile gets a "Reset Account"
      section above "Delete Account"; its dialog warns that the bets (with their
      selections, results and tags) are permanently deleted and that it cannot be
      undone, says what is kept, links to the CSV export as a backup and asks for the
      password. Design in "Reset account" in `docs/spec.md`.
      - Tests: bets, selections and tags deleted and everything else kept; a wrong
        password keeps the bets; another user's bets untouched.

### Considered and left out

Not planned; listed so they aren't proposed again without a reason. Lay/exchange bets
(liability, commission) need a change to the settlement rules in the spec and are only
worth it if the owner bets on exchanges (open question). Goals and limits, stake-band
analysis and "units": nothing in the owner's use asks for them. Dead heats, odds boosts
and payout caps are already covered by the manual payout.

## Phase 7 — API

Asked for by the owner: an authenticated JSON API, starting with recording bets. Design
in "API" in `docs/spec.md`.

- [x] **7.1 Create a bet through the API.** Laravel Sanctum personal access tokens;
      Settings → API tokens to create (shown once), list and revoke them.
      `POST /api/v1/bets` with every field of the New bet form (bookmaker by id or
      name, tipster, tags, notes, selections with teams, competition, market, start
      time and closing odds), saved through `RecordBet`. The contract for consumers is
      `docs/api/openapi.yaml`, checked by `OpenApiContractTest` (every route
      documented, examples valid and working, real requests and responses match).
      Feature tests: 401 without or with a revoked token, every field saved, validation
      messages, another user's bookmaker refused, list entries only ever the token
      user's, token page isolation.

## Phase 8 — From the November 2026 UX review

From the UX review in `docs/reviews/ux-review-2026-11.md`: the app was used in the
browser on a phone, a tablet and a desktop, in both themes. The letter-number codes
(F1, H1, …) are the review's findings; read a task's findings before starting it. The
owner's own requests from December 2026 are merged into the review's tasks where they
overlap (8.2, 8.3, 8.9) and added as 8.14 and 8.15.

Suggested order: **8.1, 8.2, 8.3, 8.4, 8.14, 8.6, 8.15, 8.8**, then 8.5, 8.7, 8.9–8.13.

Every task keeps the rules in `CLAUDE.md`. Changes you can see get before and after
screenshots at 375, 768 and 1280 px in the PR.

### Phone layout

- [x] **8.1 Statistics fits a phone.** The chart's screen-reader table makes the page
      460 px wide on a 375 px phone, so the page pans sideways and the tab bar is cut
      off (F1). The breakdown hides Profit and ROI off-screen on phones, and
      Break-even and CLV on desktop (F2).
      - Put `sr-only` on a wrapper `div` instead of the table. Add a check that every
        main page is at most 375 px wide.
      - Breakdown on phones: one compact row per value (name, signed profit, ROI, with
        bets · turnover · strike below), tap to expand to every column, and a sort
        picker that keeps `sort`/`dir` in the URL.
      - Desktop: the breakdown at full width, with Odds ranges and CLV in a row below
        it. Columns in the order Profit, ROI, Bets, Turnover, Strike, Break-even, CLV,
        with the first column sticky.
- [x] **8.2 Settings: fewer, grouped items, and list → page on phones.** On a phone the
      menu sits above every settings page, so picking an item seems to do nothing (H1).
      The owner finds the menu too long: Profile, Currency and time zone, Password,
      Appearance, Import, Export, Deleted bets and API tokens, plus Bookmakers,
      Bankroll, Lists and Log out on phones. Two pages have no title (H2). Reset and
      Delete account sit on Profile, in Title Case (H3).
      - Group the menu under headings, with fewer entries. Default grouping:
        **Account** (profile, password, and a "Danger zone" with Reset account and
        Delete account), **Preferences** (currency and time zone, appearance, and the
        8.15 date format), **Your data** (import, export, deleted bets) and **API
        tokens**. On phones also **Money and lists** (Bookmakers, Bankroll, Lists). If
        pages merge, keep the old routes as redirects.
      - Below 1024 px, `/settings` is the list and each item opens its own page with ←
        back and its title, with no menu above it. Desktop keeps the side menu, grouped
        the same way.
      - Every page title reads "<Page> · BetLedger". Labels use sentence case ("Reset
        account", "Delete account", "Log out"). Bookmakers, Bankroll and Lists get ←
        back on phones.
      - Tests: every settings route still renders and needs auth, the old routes
        redirect, and the page titles are right.
- [x] **8.3 A shorter bet form.** On a phone, pick, odds and stake are below the fold,
      and each leg has 7 fields (C1). The sticky bar shows form content between itself
      and the tab bar, and its button label is cramped (C6). Two more requests from the
      owner:
      - **Placed is not on the New bet form** (owner, December 2026). A new bet's
        `placed_at` is the moment the save request is handled. The form holds no placed
        time at all, so a form left open for 10 minutes still gets the time it was
        saved. Every bet saved with "Save and add another" gets its own time of saving
        and keeps nothing from the previous bet (this changes 6.4). Duplicate does the
        same. The Edit form and the import preview keep showing the placed time and
        letting you change it, so a bet placed earlier is saved first and then
        corrected with Edit. This replaces the review's "Placed now · Change" idea.
        `POST /api/v1/bets` is unchanged, so `placed_at` stays optional there.
      - **The time fills in its own colon.** In every 24-hour time field (Starts, and
        Placed on the Edit form), ":" is inserted as soon as the hour is typed: "18" →
        "18:", and a first digit of 3–9 is an hour on its own ("9" → "09:"). Use
        `inputmode="numeric"`. The server keeps accepting "18.30", "1830" and "18:30".
      - From the review: in each leg, Pick and Odds come right after Teams. The Event is
        a derived line ("Arsenal v Chelsea · edit") unless there are no teams. The tab
        bar is hidden on the form, the sticky bar sits flush at the bottom, and the
        button gets padding or a shorter label.
      - Outcome: on a 375 × 812 phone, a single's pick, odds and stake are visible
        without scrolling once the teams are filled in. A 2-leg accumulator is at least
        30 % shorter.
      - Tests: a new bet's `placed_at` is the time of saving, not of opening the form
        (move a frozen clock between the two), with any `placed_*` value sent from the
        form ignored; two bets saved with "Save and add another" a few minutes apart
        get their own times; Edit still changes it; the 6.4 tests follow the new rule. Check the colon behaviour in the browser.

### Keeping the user's place

- [x] **8.4 Keep my place.** Back from a bet resets the bets list (D2). In Select mode a
      tap on a card opens the bet (D1). Following a statistics row leaves no way back
      to Statistics (F10).
      - Back, and the redirect after a delete, go to the exact list URL the user came
        from. In Select mode the whole card toggles the bet. A list opened from
        Statistics shows a "← Back to statistics" chip.
      - Feature tests for the redirect targets.
- [x] **8.5 One feedback pattern with Undo.** Delete, import and "Save and add another"
      tell you where to go to undo them instead of offering Undo (D6, D7, C7).
      - One banner component, "What happened · Undo", used after settle, delete, bulk
        delete, import and save. Undoing a delete restores the bet from Deleted bets.
        Undoing an import opens the bulk-delete confirmation for that batch.
      - Tests for each Undo, including isolation.

### Clarity of money and numbers

- [x] **8.6a One money format: formatter, component, Home, Bets list and Statistics.**
      Amounts are written four different ways, and the Statistics risk figures have no
      currency (cross-cutting 1, F5, G4).
      - One formatter in `app/Domain/` and one Blade component for signed amounts: the
        sign, the currency's own symbol position, an optional "≈ base" amount and the
        profit/loss colour. Use it on Home, the Bets list and Statistics.
      - Unit tests for the sign, rounding and the symbol of each supported currency.
      - Split from 8.6: the formatter (`App\Domain\Amount`), `<x-money>`, Home, the Bets
        list and Statistics in this part; the other pages in 8.6b.
- [x] **8.6b One money format: the remaining pages.** Use `Amount` and `<x-money>` on
      the bet page (with 4.4b's partial cash-out amounts), the bet form's settle
      preview, Bankroll and Accounts, Deleted bets and the import preview. The bankroll
      transaction's Amount field gets the account's currency as a suffix, updated when
      the account changes (G4).
- [x] **8.7 Settled bets lead with profit, and lists have totals.** On a settled card the
      profit is a small line inside a large coloured block, and a filtered list has no
      total (D3, D4).
      - Settled cards show the signed profit as the main number, with a small result
        chip. The large block stays only right after settling, with Undo.
      - The Settled and All tabs show "n bets · turnover · profit · ROI" for the
        current filters, worked out with the statistics classes so the numbers match
        Statistics exactly. Isolation test.

### First run

- [x] **8.8 First-run setup.** A new account gets EUR as its base currency without
      being asked, and the currency locks after the first bet. The empty states send a
      new user round in a loop (A1, A2).
      - Registration, or a first-run step, asks for the base currency and time zone.
        Home shows a 3-step setup card until there is a bookmaker and a bet, and every
        empty state's button goes to the first step that isn't done.
      - Tests for each step of the card and for registering with a chosen currency.

### Statistics and forms polish

- [x] **8.9 Statistics hierarchy and controls.** The chart comes after eight risk tiles,
      the controls take a third of a phone screen, a tile is left alone on its row, you
      can't tell the headers sort, and preset ranges don't show their dates (F3, F4,
      F6, F7, F9). The owner wants the range in a dropdown and a "Today" option.
      - The range is one dropdown ("90 days ▾") with **Today**, 30 days, 90 days, This
        month, Last month, This year, Last year, All time and Custom…. Add `Today` to
        `DateRange`: today in the user's time zone. The dates of the chosen range show
        under it ("31 Aug – 28 Nov 2026").
      - The chart comes straight after the KPI tiles. Filters use the same sheet and
        chips as the bets list, with "Include free bets" in the sheet. The KPI grid
        divides evenly. Sortable headers show ↕.
      - Tests: the Today range (including either side of midnight in the user's zone)
        and the URL state of the dropdown.
- [x] **8.10 Consistent validation.** The browser's own error bubbles and the app's
      errors are mixed, fixed errors stay on screen, and nothing scrolls to the first
      error (C2–C5, A4).
      - Forms use `novalidate` and the app's messages only. A field's error clears once
        the field is corrected. The first error scrolls into view above the sticky
        bar. The stake and odds messages name the real problem (too many decimals, or
        not above 0).
      - Split into 8.10a (the bet form) and 8.10b (every other form).
      - [x] **8.10a The bet form.** `novalidate`, the app's own required-field messages,
        errors that clear or update as a field changes, the first error scrolled into
        view, and the stake and odds messages (also used for closing odds on the bet
        page). The scroll listener (`scroll-to-first-error` in `app.js`) and
        `Money::stakeProblem()` / `Odds::selectionOddsProblem()` are there for 8.10b.
      - [x] **8.10b The other forms.** `novalidate` and the same behaviour on the
        registration, login, password, settings, accounts, bankroll, lists, bet page
        (closing odds, cash out, payout) and import forms, with the registration
        confirmation error under the confirm field and "At least 8 characters" as help
        text (A4). Check each component's rules cover every field that has `required`.
- [x] **8.11 Clear result states on the bet detail page.** A selected Lost or Void looks
      almost unselected, and the header differs between singles and accumulators (E1,
      E2).
      - Every pressed result has a filled background and an icon. One header for both
        types (title = event, outcome badge, signed profit with the base-currency
        amount), and the same "Clear result" label everywhere.
- [x] **8.12 Branded error pages.** 403 and 404 are the framework's default pages, with
      no way back (I1).
      - 403, 404 and 500 views in the app layout, linking back to Bets.
      - Another user's record gives **404**, not 403, so the page doesn't confirm that
        it exists (owner, December 2026). Policies deny with `denyAsNotFound()`, and
        the isolation tests that expect 403 now expect 404. If the API's responses
        change, update `docs/api/openapi.yaml` in the same PR.
- [ ] **8.13 Polish pass.** Everything the review rates as polish: C6–C8, D8–D11, E3,
      E4, F8, G3, G5, G6, H4, B3, B4, and a maximum width on tablets. One PR, with
      before and after screenshots.

### Owner requests (December 2026)

- [x] **8.14 Remember filters.** Asked for by the owner. Leaving Statistics and coming
      back resets the range, filters and breakdown to the defaults.
      - When Statistics or the bets list is opened without query parameters (from the
        menu, say), it opens with the state the user last had there: range and custom
        dates, filters, free bets, dimension and sort on Statistics; tab, search,
        filters and sort on the bets list. A link with parameters (a statistics row, a
        shared URL) wins over the remembered state and becomes the new remembered
        state.
      - "Clear filters" goes back to the defaults and forgets the remembered state.
      - Remembered per device, not per user (owner, December 2026): kept in the
        session, so it lasts until logout on that device, and a phone and a desktop
        each remember their own. Restored ids that no longer exist are dropped quietly.
      - Tests: leaving and coming back keeps the state, a URL with parameters wins,
        Clear forgets it, a deleted list entry is dropped, and one user's state never
        reaches another.
- [ ] **8.15 Date format.** Asked for by the owner: dates as dd/mm/yyyy. Date fields are
      native `type="date"` inputs, which show the browser's format (mm/dd/yyyy in
      English (US)) and can't be told otherwise (bet form Placed and Starts, bets list
      and Statistics From/To, bankroll transaction date).
      - A "Date format" setting under Preferences (8.2): dd/mm/yyyy (default),
        yyyy-mm-dd or mm/dd/yyyy, stored on `users`.
      - Replace the native date inputs with a text field in that format. "/" is
        inserted as you type, like the 8.3 colon, and a calendar button opens the
        browser's own picker (`showPicker()`) for those who'd rather tap. Parsing and
        formatting live in `app/Domain/`, next to the 6.2 time zone class.
      - Numeric dates shown on pages follow the setting. Written-out dates ("14 Oct
        18:30") stay as they are. The CSV export and the API stay ISO 8601.
      - Tests: parsing each format, impossible dates (31/02), the setting, and the
        dates in a saved bet.
      - Split into two PRs, since it touches every date field:
- [x] **8.15a Date format: the setting, the domain class and the bet form.** The "Date
      format" setting under Preferences (`users.date_format`), `App\Domain\DateFormat`
      (parsing and formatting, with unit tests), the `<x-date-input>` field with its
      typed "/" and calendar button, used for the bet form's Starts and Edit's Placed.
- [x] **8.15b Date format: the other date fields and shown dates.** The bets list and
      Statistics From/To (their URLs and remembered filters stay ISO, 8.14), the
      bankroll transaction and transfer date (with its "not after today" limit), and
      numeric dates shown on pages, using `DateFormat` and `<x-date-input>` from 8.15a.

## Phase 9 — Statistics: picks and visualisation

Asked for by the owner in December 2026.

- [x] **9.1 Breakdown by pick.** In the statistics breakdown you can't see how picks
      like "Home", "Away" or "Over 2.5" do across all bets.
      - A `Pick` dimension under "More". One row per pick **exactly as written**
        (only leading and trailing spaces ignored): "Home" and "home", or "Over 2,5"
        and "Over 2.5", are separate rows, and a pick that names a team ("Arsenal") is
        its own row, never mapped to Home or Away. Grouping picks sensibly is up to the
        user (owner, December 2026). An accumulator counts under each distinct pick of
        its selections, like sport.
      - Rows link to their bets like other rows (6.7), through a URL-only `pick` filter
        on the bets list (an exact match, shown as a chip).
      - Keep the 6.17 plain-row loading: add the pick to the rows instead of loading
        models. Unit tests for the grouping (exact text, outer spaces, accumulators).
        Feature tests for the tab and the row count matching
        the list.
- [x] **9.2 Research: more charts and visualisations.** Today there is one cumulative
      profit chart (plain SVG, 2.14) plus tables and bars. A research task: no app code
      changes. Scope agreed with the owner (December 2026).
      - The charts answer three questions: "Am I improving?", "Where do I win or lose?"
        and "How bad do losing runs get?"
      - The owner wants: profit and ROI per month as bars, a month × sport heatmap,
        bankroll balance over time, drawdown over time, rolling ROI or strike rate, and
        the distribution of profit per bet. The research decides how each should look
        and behave, and says so if one wouldn't answer its question.
      - Out of scope: CLV over time and implied vs actual strike rate (calibration).
      - The charts live on a new, separate page designed for a computer screen first; it
        must still be usable on a phone.
      - Look at what bet trackers and trading journals show (the owner has no
        favourite).
      - Compare staying with plain SVG and Alpine against a small chart library: size,
        how it fits Livewire, dark mode, accessibility (the hidden-table pattern) and
        touch. A small library is acceptable if it earns its place.
      - Say which date the bankroll-over-time chart should count a bet on, and whether
        it needs 6.18 first.
      - Deliverable: `docs/research/charts-2026-12.md` with a recommendation, a rough
        sketch or screenshot per chart, and 3–5 proposed roadmap tasks for the owner to
        confirm. They are not added to this file until the owner confirms them.

**Chart tasks (9.3–9.7).** Confirmed by the owner in December 2026, from
[the 9.2 research](research/charts-2026-12.md), which has a sketch per chart. They use
plain SVG, HTML and Alpine, **no chart library**: the server works out the positions and
Alpine only shows the value pointed at or tapped, as on the Statistics profit chart (2.14).
For all of them:

- One "Charts" page, under headings in this order: "Am I improving?" (monthly profit and
  ROI, rolling), "Where do I win or lose?" (heatmap, full width), "How bad do losing runs
  get?" (drawdown, losing-run lengths, profit per bet) and "Money" (bankroll, full width).
  Cards sit in columns on desktop unless full width, and in one column on a phone. A task
  adds only its own cards.
- Figures are in the base currency. "Bets" means settled bets that pass the page's
  filters, without deleted ones, and free bets follow the toggle (9.7 differs). A bet is
  placed in time by `event_at`, in the user's time zone, as on Statistics (9.7 differs).
- Every chart (except the heatmap table) shows a value when a column or point is pointed
  at or tapped, and has a visually hidden table for screen readers. Sign and number carry
  the meaning, not only green and red. Dark mode works.
- Each task extends the demo data where needed, so there is over a year of history and
  more than 100 settled bets to look at.

- [x] **9.3 Charts page with profit and ROI per month.** You can't see whether you are
      improving from one month to the next.
      - The new page, with Statistics' date range and filters, but **default All time**
        (90 days is too short to show improvement). A separate "Charts" item in the
        desktop sidebar; the phone tab bar is full, so phones reach it from a link on
        Statistics (owner, December 2026).
      - The page remembers **its own** date range and filters, apart from Statistics':
        changing one page never changes the other (owner, 25 December 2026).
      - Turn the parts of `ProfitChart` (round-step axis, tap handling, hidden table) into
        shared chart parts.
      - Two bar charts above each other sharing the months, profit and ROI: never two
        scales on one chart. Use `StatisticsCalculator::breakdown()` by
        `Dimension::Month`; it leaves out months without bets, which the charts must show
        as empty months.
      - The bet count under each month, and months with fewer than 10 bets drawn faded.
        One long shot can give a quiet month +200 % ROI, so clip the ROI axis and label a
        clipped bar with its value.
      - Tapping a month opens its bets, linked as the breakdown's month rows are (6.7).
      - Tests: month figures, empty months, dark mode classes, isolation.
- [x] **9.4 Month × sport heatmap.** Shows where you win or lose, and when.
      - A real HTML table that needs no JavaScript: sports as rows (most bets first),
        months as columns left to right, the last 12 visible and older ones by scrolling,
        and an "All bets" row. Each cell shows its number, on a colour that is deeper the
        bigger the amount; a month without bets in a sport is an empty cell.
      - A Profit | ROI switch. Tapping a cell opens its bets: the bets list's Settled tab
        with the page's date range, filters and free bets choice, that sport and the
        month's days inside the range (6.7).
      - An accumulator with two sports counts under both, so rows can add up to more than
        "All bets"; say so under the table, as the breakdown does. Build on
        `breakdown()` by `Dimension::Sport` over each month's bets.
      - Tests: accumulators across sports, empty cells, links, isolation.
- [x] **9.5 Losing runs.** Two cards, worked out in `app/Domain/Statistics`; the owner
      wants both (December 2026). `StatisticsCalculator::risk()` has the rules but keeps
      no series. Bets are taken in `event_at` order, ties by bet id.
      - **Drawdown over time:** how far cumulative profit is below its best so far, 0 at a
        new high and downwards otherwise. It comes from betting profit, never the bankroll
        balance, so a withdrawal doesn't look like a loss. Work it out bet by bet, show
        each day's, week's or month's lowest point (grouped by range like the profit
        chart) and end the line on the value after the last bet. Adding up days first
        would give a shallower figure than the Risk tiles. Its deepest and last points
        equal "Max drawdown" and "Current drawdown" on Statistics for the same filters; a
        date range starts again from 0, as those tiles do.
      - **Losing-run lengths:** bars for how many times you lost 1, 2, 3 … bets in a row,
        with the longest marked. Wins and losses as for the streak tiles: a lost free bet
        is a loss, and a push neither extends nor breaks a run.
      - Tests: deepest and last points equal the Risk tiles, several bets on one day,
        pushes, isolation.
- [ ] **9.6 Form and spread.** Two cards, worked out in `app/Domain/Statistics`.
      - **Rolling ROI / strike rate:** one point per settled bet, the ROI or strike rate
        of the last N settled bets (a window of bets, not days), with ROI and strike rate
        defined as in `StatisticsCalculator::totals()`. Switches: ROI (default) | Strike,
        and N = 50 | 100 (default) | 250. No break-even line on the strike rate (owner,
        December 2026). The window reaches back before the chosen date range, so a short
        range isn't empty; with fewer than N bets the card says how many more are needed.
        Say under the chart that it is noisy: at odds around 2.00 and level stakes, the
        ROI of 100 bets swings by roughly ±20 points from luck alone, and longer odds
        swing more.
      - **Profit per bet distribution:** is the profit spread out, or carried by a few big
        wins? About 10–15 bars over round amounts of `BetFigures::$profit`, with void and
        break-even bets as their own bar. It says nothing about losing runs (it ignores
        order), so don't present it as if it did (the owner keeps it, December 2026).
      - Tests: the window, free bets, too few bets, bin edges, isolation.
- [ ] **9.7 Bankroll balance over time.** How much money did I have? A balance history
      class in `app/Domain/Bankroll` (`BankrollQuery` sums all time, so it needs the same
      rows by date), drawn as a line with deposits and withdrawals marked.
      - **Date a bet counts on.** The stake leaves on the day it was placed. The money
        comes back on **the earlier of `event_at` and `settled_at`**, and a partial cash
        out's amount on its `cashed_out_at`. `settled_at` alone is when the result was
        recorded; `event_at` alone can be in the future for a bet cashed out early. 6.18
        isn't needed. The other charts keep using `event_at`. When building this, check
        the rule against how `event_at` works by then, above all for cashed-out bets.
      - Otherwise follow `BankrollCalculator`, so the last point equals the total on the
        Bankroll page: deposits, withdrawals and transfers count on `occurred_on` (a
        transfer between counted accounts cancels out, apart from exchange differences;
        one to or from a left-out account moves the line); accounts left out of the total
        are excluded with their bets, by the current setting for all of history; open
        bets' stakes are already off; a free bet takes no stake and adds only what it
        returns.
      - Each account is added up in its own currency, then converted at its **current**
        exchange rate, because old rates aren't stored (owner, December 2026). The page
        says that the past is valued at today's rates, so it moves when a rate changes and
        can differ from Statistics.
      - The bet filters don't apply (a bankroll can't be "tennis only"). The date range
        only sets what is shown; the line starts from the true balance.
      - Tests: last point equals the Bankroll total, left-out accounts, transfers, two
        currencies, partial cash outs, free bets, isolation.
