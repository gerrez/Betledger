# BetLedger — product spec

> Status: **agreed (v1)**. Scope, data model, settlement and statistics rules, and screens
> are settled. This file is the source of truth for implementation work.

## Purpose

Let a bettor keep an accurate personal ledger of the bets they place with bookmakers:
record each bet by hand, settle it once the outcome is known, and see statistics that show
how they are actually performing.

## Scope

### v1

- Accounts: login, password reset, profile (from the starter kit), plus a **base
  currency** setting. The app is private: there is no registration page, and the owner
  creates each account with `php artisan user:create <email> <name> [--timezone=…]
  [--currency=…]`, which asks for the password (6.12). On the first sign-in, Home asks
  for the base currency and time zone (see "First-run setup (8.8)").
- **Bookmakers** with their own currency and an exchange rate to the base currency, typed
  by hand or updated daily (see "Automatic exchange rates").
- **Bets**: singles and accumulators (parlays), entered manually, optionally flagged as
  **free bets**.
- **Settlement** per selection: won, lost, void/push, half-won, half-lost. Reversible.
- **Classification**: sport, competition, teams/participants, market type, tipster/strategy,
  free tags, and notes.
- **Statistics**: totals, profit over time, breakdowns by every classification, odds
  ranges, and closing line value (CLV).
- Odds are entered and shown in **decimal** format.

### After v1

- **Bankroll** (4.3): deposits and withdrawals per bookmaker, and balances, per bookmaker
  and in total (see "Bankroll").
- **Cash out** (4.4a, 4.4b): cash out an open bet in full, or part of it while the rest
  stays on (see "Cash out").

### Later (not v1, but the model must not block them)

- CSV export and import.
- Merging duplicate list entries (e.g. two spellings of the same team).

## Concepts

- A **bet** is what you place at a bookmaker: one stake, one bookmaker, placed at a time.
- A bet has one or more **selections** (legs). A single has exactly one; an accumulator
  has two or more. Selections carry the sport, competition, teams, market, odds and
  result.
- **Lists** (sports, competitions, teams, markets, tipsters, tags) belong to the user and
  are created on the fly while entering a bet (type a new name → it's added). There are
  no global/shared lists, which keeps users fully isolated.
- **Teams** means the participants of the event: football clubs, or players in sports
  like tennis. A selection lists the participants of its event (usually two). Statistics
  "by team" cover all bets on events in which that team took part.

## Data model

All amounts are integers in minor units (cents/øre); v1 supports currencies with 2
decimal places only (EUR, DKK, GBP, NOK, SEK, USD, …). All odds and rates are exact
decimals (`decimal` columns, handled as strings/bcmath in PHP). Every table holding user
data has a `user_id` (directly, or via its parent bet) and is scoped by policies.

### `users` (existing) — add

| Column | Type | Notes |
|---|---|---|
| `base_currency` | char(3) | ISO 4217, default `EUR`. Can only be changed while the user has no bets (v1). |
| `timezone` | string | IANA name (`Europe/Copenhagen`), default `UTC`; one of PHP's current identifiers (Laravel's `timezone:all` rule), so legacy names like `Europe/Kiev` are refused. Times are entered and shown, and days and months grouped, in this zone; every stored datetime stays UTC (6.2). Changing it moves no stored time. |

### `bookmakers`

Every **account** of the user, whatever its type (4.10): bookmakers, wallets and virtual
accounts. The table keeps its name; see "Account types" under "Bankroll".

| Column | Type | Notes |
|---|---|---|
| `id` | pk | |
| `user_id` | fk users | |
| `name` | string | unique per user, across all types |
| `type` | string | `bookmaker` (default), `wallet` or `virtual` (`App\Domain\AccountType`); only `bookmaker` holds bets |
| `currency` | char(3) | ISO 4217 |
| `exchange_rate` | decimal(18,8) | 1 unit of `currency` = this many units of base currency; `1` when same as base |
| `rate_updates_automatically` | bool | whether the daily ECB rates set `exchange_rate`; default true |
| `rate_updated_on` | date, nullable | date of the ECB rates the current rate comes from; null for a typed rate |
| `is_active` | bool | inactive bookmakers are hidden from the bet form but keep their history |
| `counts_in_total` | bool | whether the balance is part of the total balance; default true (see "Account types") |
| timestamps | | |

The **currency** can't be changed once the account has bets, bankroll transactions or
transfers (all are amounts in its currency): the Accounts page shows it read-only with
the reason, and saving another currency is refused with a validation error. The rate stays
editable. The **type** can't be changed once the account has bets, deleted ones included
(`Bookmaker::canChangeType()`).

### Lists: `sports`, `competitions`, `teams`, `markets`, `tipsters`, `tags`

| Table | Columns (besides `id`, `user_id`, timestamps) | Unique per user |
|---|---|---|
| `sports` | `name` | `name` |
| `competitions` | `sport_id`, `name` | `sport_id + name` |
| `teams` | `sport_id`, `name` | `sport_id + name` |
| `markets` | `name` (e.g. 1X2, Asian handicap, Over/Under) | `name` |
| `tipsters` | `name` (tipster, model or strategy) | `name` |
| `tags` | `name` | `name` |

### `bets`

| Column | Type | Notes |
|---|---|---|
| `id` | pk | |
| `user_id` | fk users | |
| `bookmaker_id` | fk bookmakers | |
| `tipster_id` | fk tipsters, nullable | |
| `type` | enum `single`, `accumulator` | must match the number of selections |
| `placed_at` | datetime | |
| `event_at` | datetime | when the bet was decided, which statistics count a settled bet on (6.1): the latest `event_starts_at` of its selections (an accumulator counts on its last leg), else `placed_at`, never before `placed_at`. A bet cashed out in full before that counts on the cash out (`settled_at`), also never before `placed_at`. A Sportmarket import uses its game date (`imported_event_at`) and keeps it when edited, unless a selection gets a start time. Worked out (`App\Domain\Bets\EventDate`) whenever a bet is recorded, edited, settled or imported, or its settlement date is changed (6.18); settling by results doesn't change it. Indexed with `user_id`. Internal: not in the API or the CSV export |
| `imported_event_at` | datetime, nullable | for an imported bet with an `external_ref`: the instant it was imported with (its game date, the same instant as its `settled_at` then), so `event_at` can be worked out again after a cash out is undone; null for other bets. Internal: not in the API. The CSV export carries it (6.18), so a corrected `settled_at` doesn't move the game date on re-import |
| `stake` | bigint | minor units, in the bet's `currency` |
| `currency` | char(3) | copied from the bookmaker when saved |
| `exchange_rate` | decimal(18,8) | **copied from the bookmaker when saved**, so updating a bookmaker's rate later does not rewrite history. Editable on the bet. |
| `is_free_bet` | bool | stake not returned (see settlement) |
| `total_odds` | decimal(14,4) | product of selection odds, rounded to 4 dp; stored for queries |
| `probability` | decimal(5,2), nullable | the user's estimate of the chance the bet wins, as a percentage (`55.50` = 55.5 %), above 0 and at most 100 |
| `bet_value` | decimal(11,2), nullable | the bet's value as a percentage; `total_odds × probability` when there is a probability, else as entered (see "Probability and bet value") |
| `status` | enum `open`, `settled` | |
| `settled_at` | datetime, nullable | when the bet was settled: now when it becomes settled, or an earlier date and time given then, and changeable while it is settled (6.18, see "Settlement date (6.18)"). Never before `placed_at` or in the future when typed. Drives the "Recently settled" sort and is shown on the bet page and in the CSV export and API. Statistics only use it for a fully cashed-out bet (`event_at`), and the bankroll chart when it is earlier than the event date (see "Charts") |
| `payout` | bigint, nullable | minor units, set on settlement |
| `payout_is_manual` | bool | true when the user replaced the calculated payout with the amount actually paid |
| `profit` | bigint, nullable | `payout − stake` (free bets: `payout`) |
| `cash_out_amount` | bigint, nullable | minor units: what the bookmaker paid when the user cashed the bet out (4.4a); null while it isn't cashed out. A cashed-out bet is settled with this as its payout, whatever its results (see "Cash out") |
| `notes` | text, nullable | |
| `external_ref` | string, nullable | where an imported bet came from, e.g. `sportmarket:2384015187`; unique per user (deleted bets included), so an import never creates a bet twice |
| `import_batch` | string(26), nullable | the import a bet came from (6.15): a ULID shared by every bet of one confirmed import, so the bets list can filter to it and an import can be undone (filter, Select all, Delete). Null for bets entered by hand and those imported before 6.15. Indexed with `user_id`. Internal: not in the API or the CSV export |
| timestamps | | |
| `deleted_at` | datetime, nullable | set when the user deletes the bet (6.11, soft delete); the bet and its selections stay until it is restored, deleted for good, or pruned 30 days later. See "Deleted bets" |

`bet_tag` pivot: `bet_id`, `tag_id`, `user_id` (the bet's owner).

### `selections`

| Column | Type | Notes |
|---|---|---|
| `id` | pk | |
| `user_id` | fk users | the bet's owner |
| `bet_id` | fk bets, cascade delete | |
| `position` | smallint | order within the bet |
| `sport_id` | fk sports | |
| `competition_id` | fk competitions, nullable | |
| `market_id` | fk markets, nullable | |
| `event_name` | string | e.g. "Arsenal v Chelsea"; pre-filled from teams |
| `event_starts_at` | datetime, nullable | |
| `pick` | string | what was backed, e.g. "Arsenal −0.25" |
| `odds` | decimal(10,3) | > 1.000 |
| `closing_odds` | decimal(10,3), nullable | for CLV |
| `result` | enum `won`, `lost`, `void`, `half_won`, `half_lost`, nullable | null = pending |
| timestamps | | |

`selection_team` pivot: `selection_id`, `team_id`, `user_id` (the selection's owner).

### `partial_cash_outs`

One row per partial cash out of a bet (4.4b, see "Cash out").

| Column | Type | Notes |
|---|---|---|
| `id` | pk | |
| `user_id` | fk users | the bet's owner; (`bet_id`, `user_id`) references the bet, so the database refuses another user's bet |
| `bet_id` | fk bets | deleted with the bet |
| `amount` | bigint | minor units of the bet's currency, 0 or more: what the bookmaker paid |
| `stake` | bigint | minor units, above 0: the part of the stake it cashed out |
| `cashed_out_at` | datetime | when it was recorded |
| timestamps | | |

### `bankroll_transactions`

| Column | Type | Notes |
|---|---|---|
| `id` | pk | |
| `user_id` | fk users, cascade delete | |
| `bookmaker_id` | | composite fk `(bookmaker_id, user_id)` → `bookmakers(id, user_id)`, so the database refuses another user's bookmaker |
| `type` | enum `deposit`, `withdrawal` | `App\Domain\TransactionType` |
| `amount` | bigint | minor units of `currency`, > 0 |
| `currency` | char(3) | copied from the bookmaker when saved |
| `occurred_on` | date | a calendar date, not a datetime, so per-user time zones (6.2) don't move it |
| `note` | string(255), nullable | |
| timestamps | | |

Index `(user_id, bookmaker_id, occurred_on)`. No exchange rate is stored (see "Bankroll").

### `bankroll_transfers`

Money moved between two of the user's accounts (4.10): one row per transfer, made and
changed through `App\Domain\Bankroll\RecordTransfer`. See "Transfers" under "Bankroll".

| Column | Type | Notes |
|---|---|---|
| `id` | pk | |
| `user_id` | fk users, cascade delete | |
| `from_bookmaker_id` | | composite fk `(from_bookmaker_id, user_id)` → `bookmakers(id, user_id)` |
| `to_bookmaker_id` | | composite fk `(to_bookmaker_id, user_id)` → `bookmakers(id, user_id)` |
| `amount_out` | bigint | minor units of `currency_out`, > 0: what left the first account |
| `currency_out` | char(3) | copied from the first account when saved |
| `amount_in` | bigint | minor units of `currency_in`, > 0: what reached the second account; equal to `amount_out` when the currencies are |
| `currency_in` | char(3) | copied from the second account when saved |
| `occurred_on` | date | a calendar date, as for transactions |
| `note` | string(255), nullable | |
| timestamps | | |

Indexes `(user_id, from_bookmaker_id, occurred_on)` and `(user_id, to_bookmaker_id,
occurred_on)`. No exchange rate is stored: when the currencies differ, the two amounts are
what each account actually shows.

## Settlement rules

Each selection with a result has a **factor**:

| Result | Factor |
|---|---|
| won | `odds` |
| lost | `0` |
| void / push | `1` |
| half_won | `(odds + 1) / 2` |
| half_lost | `0.5` |

The bet's factor is the **product** of its selection factors (a single has one).

- **When a bet is settled:** as soon as any selection is `lost` (the bet is lost, even if
  other selections are still pending), or when every selection has a result.
- **Cash bet:** `payout = stake × factor`, `profit = payout − stake`.
- **Free bet** (stake not returned): `payout = stake × max(factor − 1, 0)`,
  `profit = payout`. A voided free bet has profit 0.
- **Rounding:** compute with bcmath at scale ≥ 10, round **half up** to whole minor units
  once, at the end.
- **Reversing:** clearing or changing a selection result recalculates the bet. If it is
  no longer settleable it goes back to `open` and `payout`, `profit` and `settled_at` are
  cleared.
- **Manual payout:** on a settled bet the user may replace the calculated payout with the
  amount the bookmaker actually paid (rounding, max-payout caps); `profit` follows from
  it with the same formulas. Any later change to a selection result discards the manual
  payout (`payout_is_manual = false`) and recalculates; the UI warns before doing so.

Worked examples (stake 100.00 = 10000 minor units):

| Bet | Factor | Payout | Profit |
|---|---|---|---|
| Single @ 2.10, won | 2.10 | 21000 | +11000 |
| Single @ 1.95, half_won | 1.475 | 14750 | +4750 |
| Single @ 1.95, half_lost | 0.5 | 5000 | −5000 |
| Acca 1.50 × 2.00 × 1.80, middle leg void | 1.50 × 1 × 1.80 = 2.70 | 27000 | +17000 |
| Free bet single @ 3.00, won | 3.00 | 20000 | +20000 |
| Free bet acca, one leg void, rest lost | 0 | 0 | 0 |

## Cash out

Built in 4.4a (a **full** cash out) and 4.4b (a **partial** cash out, below).

- **What it is.** The bookmaker settles an open bet early for an amount it offers. The
  user records that amount (`bets.cash_out_amount`, minor units of the bet's currency, 0
  or more, the same limits as a manual payout). It is the bet's own settlement outcome,
  not a selection result.
- **Settlement.** A cashed-out bet is `settled` with `payout` = the cash-out amount and
  `profit` by the usual formulas (cash bet: `payout − stake`; free bet: `payout`).
  `payout_is_manual` stays false; a cashed-out bet has no manual payout. `settled_at` is
  when it was cashed out. Calculated in `SettlementCalculator::cashOut()`, applied by
  `App\Domain\Bets\SettleBet::cashOut()`.
- **Only an open bet** can be cashed out. A bet its results have settled can't (a lost
  leg already decided it); clear the result first.
- **Results afterwards.** Selection results can still be set or cleared on a cashed-out
  bet (the matches are still played), but they don't change its payout, profit or
  settlement date. Editing the stake or free bet changes the profit; the payout stays.
- **Reversible.** The amount can be changed (the settlement date stays), and the cash out
  can be undone: the bet is then settled by its selections' results again, or open
  until they settle it.
- **Statistics and bankroll.** A cashed-out bet counts like any settled bet: turnover is
  its stake (cash bets), profit its stored profit, a win or a loss by the sign of its
  profit, in odds bands and CLV by its total and closing odds. It counts on the earlier
  of its event date and the moment it was cashed out, never before it was placed
  (`event_at`), so a bet cashed out before its event counts at once; undoing the cash out
  restores the event date. Its bet factor for the strike rate's free-bet
  rule is the one that pays the amount (cash bet: amount ÷ stake; free bet: 1 + amount ÷
  stake), so a free bet cashed out for 0 is neither a win nor a loss. The bankroll
  counts its profit and no open stake.
- **Screens.** The bet detail page offers "Cash out" on an open bet (the amount, then
  "Cash out"); a cashed-out bet shows the badge "Cashed out", "Payout … · cashed out",
  and "Change amount" and "Undo cash out" (with a confirmation) instead of the manual
  payout. The bets list labels it "Cashed out", and the edit form says that results
  don't change its payout.

Worked examples (stake 100.00):

| Bet | Cash-out amount | Payout | Profit | Strike rate |
|---|---|---|---|---|
| Single @ 2.10 | 142.50 | 14250 | +4250 | win |
| Acca 1.50 × 2.00, first leg won, second later lost | 210.50 | 21050 | +11050 | win |
| Single @ 2.10 | 40.00 | 4000 | −6000 | loss |
| Free bet single @ 3.00 | 60.00 | 6000 | +6000 | win |
| Free bet single @ 3.00 | 0.00 | 0 | 0 | neither |

### Partial cash out (4.4b)

The owner's answers (December 2026) are in "Open questions".

- **What it is.** The bookmaker pays part of an open bet's value now and the rest of the
  stake stays on. The user enters what the bookmaker shows: the **amount taken** (0 or
  more) and the **stake still on** (above 0 and below the stake on now). Each partial cash
  out is its own row in `partial_cash_outs` (amount, the stake it cashed out = the stake
  on before − the stake still on, and when), so a bet can be partly cashed out several
  times. Recorded by `App\Domain\Bets\SettleBet::partialCashOut()`.
- **Only an open bet** can be partly cashed out; a free bet can too.
- **Settlement.** The stake still on settles by the results as usual, and the bet pays
  the amounts taken plus what that stake pays: `payout = Σ amounts + payout(stake still
  on, bet factor)` (a free bet's stake still on is still not returned), rounded once.
  Profit is by the usual formulas on the **whole** stake (cash bet: `payout − stake`;
  free bet: `payout`). The bet factor stays the one of the results. Cashing out the rest
  (a full cash out, "Cash out the rest") pays the amounts taken plus its own amount.
  Calculated in `SettlementCalculator::settle()` with a `CashedOut` (the sum of the
  partial cash outs).
- **Reversible.** "Undo last partial cash out" (with a confirmation) deletes the latest
  one and settles the bet again, whether it is open or settled by its results. While the
  rest is cashed out, that cash out is undone first. To change an amount, undo and enter
  it again. The edit form keeps the stake above what was cashed out.
- **Statistics.** The whole bet counts once, when it settles, on its event date (6.1):
  nothing counts as profit on the partial cash-out date. Turnover is the full stake.
  While the bet is open, its open stake is the stake still on.
- **Bankroll.** "In open bets" counts the stake still on, and the balance adds what the
  cashed-out part made: the amounts taken less the stake they cashed out (cash bet), or
  the amounts taken (free bet). So the balance is deposits − full stake + amounts taken,
  the money in the account, and "In open bets" never goes below 0. Once the bet settles
  its profit has the amounts in it.
- **Screens.** The bet detail page offers "Cash out part" next to "Cash out" on an open
  bet, lists the partial cash outs ("40.00 for 50.00 of the stake", with their dates) and
  the stake still on, and shows the stake still on next to the stake. "Payout if it
  wins" includes the amounts taken. The bets list is unchanged.

Worked examples (stake 100.00, 50.00 of it cashed out, single @ 2.10):

| Bet | Amount taken | Rest | Payout | Profit |
|---|---|---|---|---|
| Cash bet | 40.00 | won | 4000 + 5000 × 2.10 = 14500 | +4500 |
| Cash bet | 40.00 | lost | 4000 | −6000 |
| Cash bet | 40.00 | ½ won (factor 1.55) | 4000 + 7750 = 11750 | +1750 |
| Free bet | 60.00 | won | 6000 + 5000 × 1.10 = 11500 | +11500 |
| Free bet | 60.00 | lost | 6000 | +6000 |
| Cash bet, rest cashed out for 55.00 | 40.00 | — | 9500 | −500 |

## Probability and bet value

Both optional, on the bet as a whole (an accumulator has one probability, for all of its
selections winning). Entered in the bet form's "More details" and through the API, shown
on the bet detail page.

- **Probability:** the user's estimate of the chance the bet wins, a percentage above 0
  and at most 100 with up to 2 decimals.
- **Bet value** (first version): `total_odds × probability`, rounded half up to 2
  decimals, as a percentage: 100 % is break-even, above 100 % a value bet. Odds 2.10 at
  55 % → 115.50 %. Calculated in `App\Domain\BetValue` with bcmath, never floats.
- With a probability, the bet value is always calculated: the form shows it read-only
  and the API rejects a `bet_value` sent together with a `probability`. It is
  recalculated whenever the bet is saved, so changing the odds updates it.
- Without a probability, the user may enter the bet value directly (e.g. from a tipster
  or another tool), or leave it empty.
- Void, half-won and half-lost outcomes are not taken into account yet; see the open
  question.

## Statistics

All statistics are in the user's **base currency**: each bet's amounts are converted with
the bet's own `exchange_rate` (rounded half up to minor units per bet).

**Filters** (apply to every view): date range (settled bets by their event date,
`event_at`, which for a bet cashed out before its event is the cash out; open bets by placed date), bookmaker, sport, competition, team, market, tipster, tag, bet type, and
**include/exclude free bets**.

**Totals:** number of bets (settled/open), turnover, profit, ROI, strike rate,
break-even strike rate, average and median odds, average CLV, open stake.

- **Turnover** = sum of stakes of settled **cash** bets (free bet stakes aren't money risked).
- **ROI** = profit ÷ turnover. Free bet profit is included in profit when free bets are
  included, so ROI can be shown with and without them.
- **Strike rate** = winning bets ÷ (winning + losing bets). A bet wins when its profit is
  > 0 and loses when its profit is < 0, or when it is a free bet whose bet factor is below
  1 (lost or ½ lost: it pays 0, profit 0, but it lost). Pushes (void) are excluded
  (decided).
- **Break-even strike rate** (6.6) = mean of `1 ÷ total_odds` over the bets the strike
  rate counts (wins and losses; no pushes), worked out with bcmath (each `1 ÷ total_odds`
  to 10 places) and rounded half up once, for display. The strike rate those bets need
  to make neither a profit nor a loss at level stakes: a strike rate above it means a
  profit.
- **Average odds** = mean `total_odds` of settled bets; an arithmetic mean, so one long
  shot pulls it up. **Median odds** = the middle `total_odds` of settled bets (the mean
  of the middle two for an even number).
- **CLV** per bet = `total_odds ÷ product(closing_odds) − 1`, only for bets where every
  selection has closing odds. Average CLV = mean over those bets; show how many bets it
  covers.

**Risk figures** (6.5) are worked out over the settled bets that pass the filters, taken
in event order (`event_at`, ties by bet id), free bets included when they are:

- **Max drawdown** = the largest fall of cumulative profit from an earlier peak, with the
  event dates of the peak and the low. Cumulative profit starts at 0, so a run of losses
  from the first bet falls from "the start". The peak is the last bet that reached it.
  0 when cumulative profit never fell; on a tie, the first such fall.
- **Current drawdown** = the highest cumulative profit so far minus the cumulative
  profit after the last bet, with the date of that peak; 0 at the peak.
- **Longest winning / losing streak** = most wins or losses in a row, by the strike
  rate's win and loss (so a lost free bet is a loss); pushes neither extend nor break a
  streak. **Current streak** = the streak the last win or loss belongs to.
- **Biggest win / biggest loss** = the bet with the highest profit above 0 / lowest
  profit below 0 (a lost free bet loses no money, so it is never the biggest loss);
  the earliest on a tie. The page links to it.
- **Average stake** = turnover ÷ the number of settled cash bets, rounded half up to
  minor units once.

**Views:**

1. **Profit over time:** cumulative profit line, grouped by day/week/month (automatic by
   range).
2. **Breakdowns:** the totals table split by bookmaker, sport, competition, team, market,
   pick, tipster, tag and bet type. Selection-level dimensions (sport, competition, team,
   market, pick): an accumulator counts under **every distinct value its selections have**, so
   breakdown rows can add up to more than the overall total (decided). The UI says so.
   A **pick** (9.1) is one row per text exactly as written, only leading and trailing
   spaces ignored: "Home" and "home", or "Over 2,5" and "Over 2.5", are separate rows.
   Also by **month** and **weekday** of the event date (`event_at`, in the user's time
   zone; 6.8), open bets included by their expected event date.
   **Order** (6.8): months newest first, weekdays Monday to Sunday, every other dimension
   most settled bets first, then by name, with the "none" row last. The Bets, Turnover,
   Profit, ROI, Strike and CLV headers sort the table by that column: highest first, a
   second click lowest first, a third back to the default; kept in the URL as
   `sort=<column>&dir=asc|desc`. Sorted, the "none" row ranks with the others, rows
   without a value for the column (no ROI without turnover, no CLV without closing odds)
   come last in either direction, and ties keep the default order of values (name,
   month or weekday).
   **Layout** (8.1): the columns are Profit, ROI, Bets, Turnover, Strike, Break-even and
   CLV. From 768 px wide the breakdown is a table at full width, its first column sticky
   when it scrolls sideways, with Odds ranges and CLV side by side below it. Narrower
   (phones), each value is one row with its name, signed profit and ROI, and bets ·
   turnover · strike below; tapping the row opens every column and the link to its
   settled bets. A sort picker (Default order or a column, then Highest first / Lowest
   first) replaces the headers and keeps the same `sort`/`dir` in the URL.
3. **Odds ranges:** totals grouped by `total_odds` bands: 1.01–1.50, 1.51–2.00, 2.01–3.00,
   3.01–5.00, 5.01–10.00, 10.01+.
4. **CLV:** average CLV, share of bets that beat the closing line, and CLV by breakdown.

**From a row to its bets** (6.7): each breakdown row and odds range with settled bets
links to the bets list's Settled tab with the page's date range, filters and free bets
choice plus the row's value, so the list shows exactly the bets the row counts. The
"No competition / No teams / No market / No tipster / No tags" rows link with the value
`none` (a selection without one, as in the breakdown). Odds ranges link with
`odds=<band>` (above the band below's upper bound, up to and including its own), picks
with `pick=<text>` (the same exact match; "none" is a pick like any other). Team, pick,
`none`, odds range and `free=exclude` are URL-only filters on the list, shown as
removable chips. A month links with the days of that month inside the page's range as
the list's `from`/`to`; weekdays are not linked (the list has no weekday filter).

## Charts

The Charts page (`/charts`, 9.3) shows the settled bets as charts, under the question each
answers, and last the bankroll balance, which has rules of its own. It has Statistics' date range and filters, but opens on **All time**, and it
remembers its own (see Remembered filters). Figures are in the base currency, a bet counts
on its event date in the user's time zone, and free bets follow the toggle, all as on
Statistics. Desktop has it in the sidebar; below 1024 px Statistics links to it, the page
links back, and the Stats tab stays highlighted.

Cards sit side by side where they fit, and a lone card under a heading is full width.
Charts are SVG and HTML drawn by the server, with no chart library. Pointing at or tapping a
column or point shows its figures, and a visually hidden table has them for screen readers.

**Am I improving?**

1. **Profit and ROI per month** (9.3): two bar charts above each other that share their
   months, each on its own axis, with the number of settled bets under each month. The
   months run from the first to the last with settled bets in the range; one without any in
   between is an empty column with 0 bets.
   - Months with fewer than 10 bets are faded, and the card says why.
   - The ROI axis stops at ±50 %. A bar that goes further is cut off there and has its value
     at its end. A month with only free bets has no turnover, so no ROI bar.
   - A month's name links to its bets, as the breakdown's month rows do (6.7), and that list
     has a **← Back to charts** chip.
   - More months than fit scroll sideways, starting at the newest.

2. **Form over your last bets** (9.6): the ROI or strike rate of the last N settled bets, as a
   line with one point per settled bet in the range. It counts bets, not days, in event
   order (ties by bet id), with ROI and strike rate as on Statistics.
   - Two switches, **ROI | Strike** and N = **50 | 100 | 250**, open on ROI and 100. They are
     kept in the URL (`form=strike`, `window=250`) and remembered with the page's filters.
   - The window reaches back before the date range, to earlier bets that pass the same
     filters, so a short range isn't empty. The line then starts at the left edge with the
     form when the range began; otherwise it starts at the first bet with N bets up to it.
   - With fewer than N bets up to the end of the range, the card says how many more are
     needed. A bet after which there is no figure (N free bets have no turnover, N pushes
     no strike rate) has no point; without any point the card says why.
   - The points are spaced by bet, so the dates under them are not evenly spaced in time.
     Of more than 250 points the line shows all, but only 250, evenly spread, have a label
     and a row in the table for screen readers.
   - The card says that the line is noisy: at odds around 2.00 (and level stakes) the ROI of
     100 bets swings by roughly ±20 points from luck alone, and the strike rate by ±10.
     There is no break-even line on the strike rate (owner, December 2026).

**Where do I win or lose?**

3. **Month × sport heatmap** (9.4), full width: a table that needs no JavaScript, with a row
   per sport (most settled bets first, then by name), the same months as columns and an
   "All bets" row below. A **Profit | ROI** switch, kept in the URL (`show=roi`) and
   remembered with the page's filters, picks what the cells show.
   - Each cell shows its signed figure: profit in whole units of the base currency (rounded
     half up, away from zero), or ROI in whole percent. A sport's cell is shaded green or
     red in five steps, deeper the bigger the amount: profit against the biggest amount in
     the table, ROI up to ±50 %, beyond which it is as deep as it gets. A figure that shows
     as 0 has no colour, and neither has a month of only free bets in ROI view ("—", as it
     has no turnover). "All bets" isn't shaded; its figures are green or red text.
   - A month without bets in a sport is an empty cell.
   - A cell links to its bets: the bets list's Settled tab with the page's date range,
     filters and free bets choice, the sport and the month's days inside the range (6.7).
     An "All bets" cell links to the month's bets. While the page is filtered by a sport,
     the other sports of its accumulators have rows without links.
   - An accumulator counts under every sport it includes, so the sports can add up to more
     than "All bets"; the card says so.
   - The last 12 months fill the card's width where the figures fit; older ones, and on
     narrow screens more, are reached by scrolling sideways. It starts at the newest, and
     the sport names stay in place.

**How bad do losing runs get?**

4. **Drawdown over time** (9.5): how far cumulative betting profit is below its best so far,
   0 at a new high and negative otherwise. It comes from the bets, never the bankroll
   balance, so a withdrawal doesn't look like a loss.
   - It is worked out bet by bet, by the rules of the risk figures (see Statistics), and
     the line goes through the lowest point after any bet of each day, week or month. The
     period follows from the range, as for profit over time. A period without bets stays
     where the last bet before it left the drawdown.
   - The periods run from the first settled bet's to the last's, and the line ends on one
     more point: the value after the last bet.
   - Its deepest and last points are Statistics' **Max drawdown** and **Current drawdown**
     for the same range and filters, and also show as text above the chart. A date range
     starts again from 0, as those tiles do.
   - When profit never fell, a line of text replaces the chart.
5. **Losing-run lengths** (9.5): a bar for how many times 1, 2, 3 … bets in a row were lost,
   up to the longest run, which is marked "Longest" and equals the **Longest losing
   streak** tile. Wins, losses and pushes are as for the streaks: a lost free bet is a loss,
   and a push neither extends nor breaks a run. A run still going counts with its length so
   far. Many lengths scroll sideways.
6. **Profit per bet** (9.6): a bar for how many bets made how much, to see whether profit is
   spread out or carried by a few big wins. It ignores the order of the bets, so the card
   says that it tells nothing about losing runs (the owner keeps it here, December 2026).
   - The bands have a round width in whole units (1, 2, 5, 10, 20, 25, 50, 100 …): the
     smallest that covers the biggest loss to the biggest win in at most 15 bars. Bands
     without bets stay, so a lone big win shows how far out it is.
   - An amount on the edge of two bands counts in the one nearer 0: with bands of €10, a win
     of exactly €10 is in "up to €10".
   - Bets that made exactly 0 (void, break-even and lost free bets) have a grey bar of
     their own. Losing bets are red, left of it, and winning ones green, right of it.
   - Pointing at or tapping a bar shows how many bets it has and what they made together.

**Money**

7. **Bankroll balance over time** (9.7), full width: a line of the total balance in the base
   currency at the end of each day, week or month (`App\Domain\Bankroll\BalanceHistoryCalculator`).
   The period follows from the range, as for profit over time.
   - **It follows the Bankroll page's total balance** (see "Bankroll"), so a range that ends
     today ends on that total. Each account is added up in its own currency and converted
     once at its **current** rate; an account with bets in another currency than its own is
     added up in the base currency with the bets' own rates. The past is therefore valued at
     today's exchange rates, which the card says: it moves when a rate changes and can
     differ from Statistics (owner, December 2026).
   - Accounts left out of the total are left out with their bets, for all of history. A
     transfer to or from one moves the line, and the card says so when there is one.
   - **Dates**, as days in the user's time zone. Deposits, withdrawals and transfers count on
     their date. A bet's stake leaves on the day it was placed. Its money comes back on the
     earlier of its event date and its settlement date, and a partial cash out's amount on
     the day it was cashed out, but never before the stake left. A free bet takes no stake
     and adds only what it returns.
   - What is dated after today counts today, as the Bankroll page counts it already.
   - The date range only sets what is shown: the line starts at the left edge from the true
     balance before the range, which also shows as text. It doesn't start before the first
     day money moved, nor go beyond today. **The other filters don't apply**, so the card
     also shows when no settled bets match them.
   - A period with deposits has a triangle pointing up below the line, and one with
     withdrawals a triangle pointing down above it. The label at the point and the table for
     screen readers have the amounts, at today's rates.
   - The axis fits the balances instead of always including 0, so that a small change of a
     large bankroll shows. When it leaves 0 out, the card says so and the area under the line
     isn't filled. The other charts always include 0.
   - Without any money by the end of the range, the card links to the Bankroll page.

## Bankroll

The Bankroll page (`/bankroll`) shows, per bookmaker and in total: **number of bets**,
**in open bets**, **turnover**, **ROI**, **profit** and **balance**. Wallets and virtual
accounts hold no bets, so their cards show only the balance (4.10b). Per account it also
shows the sums deposited and withdrawn (and transferred in and out, when there are
transfers), and lists its deposits, withdrawals and transfers together (newest first by
date, then by when they were recorded), which can be added, edited and deleted.

**Definitions.** All figures are all-time (no date filter) and free bets are always
included. The bet figures are the ones Statistics uses (`StatisticsCalculator::totals()`,
reused in `App\Domain\Bankroll\BankrollCalculator`), so changes to how profit is
calculated (e.g. cash out, 4.4) carry over.

- **Number of bets** = settled + open bets, shown with the open count ("42 · 3 open").
- **In open bets** (open stake) = stakes of open **cash** bets; an open free bet's stake
  isn't the user's money. A partly cashed-out bet counts the stake still on (4.4b).
- **Turnover** = stakes of settled cash bets.
- **Profit** = the stored `bets.profit` of settled bets, free bets included (it already
  reflects manual payouts and half results).
- **ROI** = profit ÷ turnover; "—" when turnover is 0.
- **Balance** = deposits − withdrawals + transfers in − transfers out + profit − open
  stake + what the cashed-out part of open bets made (transfers since 4.10, partial cash
  outs since 4.4b, see "Cash out"). It may be negative (a withdrawal or transfer is never
  blocked); a negative balance is shown with `−` in the loss colour.

**Currencies.**

- **Per bookmaker:** every figure is in the bookmaker's own currency, unconverted, so the
  balance can be compared with the user's account at that bookmaker. Transactions are
  always in the bookmaker's currency, which is why a bookmaker's currency is locked once it
  has bets or transactions.
- **A bookmaker with bets in another currency** (possible before the lock): its row is
  shown in the base currency with "Bets in more than one currency, shown in EUR". Bets
  are converted with their own rate, deposits, withdrawals and transfers with the
  bookmaker's current rate (each sum rounded once), and its balance counts as is in the
  total.
- **Total:** in the base currency. Bets, turnover, profit, ROI and open stake are
  converted per bet with the bet's own `exchange_rate`, exactly as Statistics does, so the
  total turnover, profit and ROI equal the Statistics page's all-time figures with free
  bets included.
- **Total balance** = the sum of the balance of each account that **counts in the total**
  (see "Account types"), converted with the account's **current** `exchange_rate`
  (`Money::convert`, rounded once per account, negatives half away from zero), since it
  is money held now. So when rates have changed, the total balance need not equal total
  deposits − withdrawals + profit − open stake, and a transfer between two currencies
  changes it by the difference between the two amounts at today's rates.
- Transactions store **no exchange rate**, and the base currency lock (bets only) is
  unchanged.

**Which accounts are listed:** active ones always (so the user can deposit), inactive
ones only when they have bets, transactions or transfers, marked "(inactive)"; grouped
by type (Bookmakers, Wallets, Virtual accounts, a type without accounts left out), and
within a group active first, then by name. New transactions can only be added at active bookmakers; existing ones stay
editable after a bookmaker is deactivated.

**Transactions:** type deposit or withdrawal; amount above 0 with the same limits as a
stake (`Money::isValidStake`, decimal comma accepted); date required and not after today
in the user's time zone (default today there); optional note up to 255 characters.

### Account types (4.10)

Money also sits outside bookmakers, and the owner wants made-up accounts to split money
between (one bankroll per strategy). Decided in the 4.10 design pass; 4.10a built the
schema and domain, 4.10b builds the pages.

- **Three types** (`App\Domain\AccountType`): **bookmaker** (holds bets), **wallet** (real
  money outside a bookmaker, such as an e-wallet or a bank account; no bets) and
  **virtual** (a made-up account; no bets). Every type has a currency, a rate, an active
  flag, deposits, withdrawals and transfers.
- **Storage: a `type` column on `bookmakers`**, not a rename of the concept to accounts.
  The bet form, the API (`bookmaker`, `bookmaker_id`, `Bet.bookmaker`) and the CSV export
  (`bookmaker` column) all say bookmaker, and in all of them only a bookmaker can appear,
  so they keep their names and nothing breaks. The `Bookmaker` model is the account; in
  code `Bookmaker::holdingBets()` narrows a query to bookmakers. The pages may call them
  accounts (4.10b).
- **Only bookmakers hold bets.** Wallets and virtual accounts are never offered, and are
  refused, in the bet form (create and edit), the Sportmarket import's bookmaker select,
  the BetLedger import (a row naming one is an error: "Skrill is a wallet, not a
  bookmaker, so it can’t hold bets."), the API (`422`, "Choose one of your active
  bookmakers.") and `RecordBet` itself. An account with bets keeps its type.
- **Counts in total balance** (`counts_in_total`): a checkbox on every account. It starts
  ticked for bookmakers and wallets and unticked for virtual accounts
  (`AccountType::countsInTotalByDefault()`); existing bookmakers count. An account that
  doesn't count still shows its own balance but is left out of the total balance, so a
  transfer between a counted and an uncounted account changes the total by that amount
  (owner, December 2026). It only affects the **balance**: the total's bets, turnover,
  profit and ROI still include every bookmaker's bets, so they keep matching Statistics.
- **Pages (4.10b).** The Bookmakers page became the **Accounts** page (`/accounts`;
  `/bookmakers` redirects there): accounts grouped by type, a Type choice and a "Counts
  in total balance" checkbox in the form (for a new account, choosing a type sets the
  checkbox to that type's default; editing keeps it), and the type shown read-only with the
  reason once a bookmaker has bets. Bankroll shows every account grouped by type with the
  balance rules above; accounts that don't count are marked "Not in total" there and on
  the Accounts page, and the total says it leaves them out. The bookmaker filters on the
  Bets and Statistics pages list only bookmakers.
- **Transfer form (4.10b).** "Transfer" on an active account's card (shown when another
  active account exists) opens a form with From (that account) and To, both choosing
  among active accounts grouped by type; one amount in the From account's currency, or
  "Amount sent" and "Amount received" when the currencies differ; date and note as for a
  deposit. Transfers appear in both accounts' lists, as "Transfer to Skrill" (−) and
  "Transfer from Unibet" (+), and are edited (amounts, date, note; From and To shown
  read-only) and deleted from there.

**Transfers** (`bankroll_transfers`, `App\Domain\Bankroll\RecordTransfer`):

- One entry that takes `amount_out` out of one account and puts `amount_in` into another,
  between any two of the user's accounts of any type. Deposits and withdrawals stay for
  money that comes from or goes to outside BetLedger.
- **Stored in their own table**, one row per transfer, rather than as two linked
  `bankroll_transactions`: a transfer can never be half recorded, edited or deleted, the
  deposit/withdrawal lists and forms don't need to tell transfer halves apart, and both
  accounts are composite foreign keys with the owner, so the database refuses another
  user's account on either side.
- **Amounts**: in the same currency the two are equal and entered once; between two
  currencies the user enters both, as each account shows them (no rate is stored). Each is
  above 0 with the same limits as a stake. The two accounts must differ.
- **New transfers** are only between active accounts; an existing one stays editable after
  an account is deactivated. Editing changes the amounts, date and note, not the accounts
  (as a deposit keeps its bookmaker). Date and note follow the transaction rules.
- An account with transfers can't change its currency. Reset account keeps transfers, like
  deposits and withdrawals.

### Automatic exchange rates (4.7)

An account in another currency than the base currency has "Update rate automatically" (on
by default). Once a day (17:00 Central European Time) `php artisan rates:update` fetches
the European Central Bank's reference rates and sets the rate of each such account,
inactive ones included: 1 unit of its currency in the base currency, via EUR when the base
currency is not EUR, rounded half up to 8 decimals. The request sends nothing about any
user. The account shows the date of the ECB rates its rate comes from. In production it
needs Laravel's scheduler (see `docs/SETUP.md`).

With the box unticked, or when the ECB lists no rate for either currency, the rate is the
one typed by hand. When ticked, a typed rate is replaced at the next update, so the first
run replaces the rates typed on existing accounts unless they are unticked first. A failed
fetch changes nothing, and on a day without new rates (weekends, bank holidays) the newest
ones are those already set. The date is cleared when the rate or currency is changed by
hand, and when the base currency changes.

A bet copies the account's current rate when saved, whatever its date, and the rate stays
editable on the bet; saved bets are never changed. The total balance, deposits,
withdrawals and transfers shown in the base currency use the account's current rate, so
they follow the daily update.

## Import from Sportmarket

Sportmarket is a betting broker: one **order** is filled by one or more bets at
different bookies. Its orders export (`Orders` → CSV) has one row per fill. A trimmed,
anonymised copy of the owner's export is in `tests/Fixtures/sportmarket/orders.csv`
(17 orders, 48 rows); every case below appears in it.

**Columns:** `Order Id, Order Placed, Order Placer, Bet ID, Competition, Game Date,
Sport, Home, Away, Bet Type, Bet Status, Bookie, Username, User Currency, Stake (User
Currency), Price, Order Stake, Order Price, Reconciled P&L (User Currency), In Running,
Selection, Market, Country, Exchange Role, Event Name`. Find columns by header name, not
position.

**One BetLedger bet per `Order Id`**, made from that order's rows whose `Bet Status` is
not `failed` (a failed fill was never placed and has no P&L). Every bet is a single with
one selection.

| BetLedger | From the order's non-failed rows |
|---|---|
| bookmaker | chosen by the user on the import page (one whose currency equals `User Currency`; a bookmaker named "Sportmarket" is pre-selected) |
| `placed_at` | earliest `Order Placed` (UTC, microseconds dropped) |
| `stake` | sum of `Stake (User Currency)`, in minor units. Use this, not `Order Stake`, which can be 1 cent off |
| `currency`, `exchange_rate` | from the bookmaker, like the bet form; a row whose `User Currency` differs is an error |
| odds | stake-weighted average of `Price`, rounded half up to 3 dp (equals `Order Price`) |
| sport | `Sport`: `fb`, `fb_ht`, `fb_et` → "Football"; any other code is used as the name |
| competition | `Competition` |
| teams, `event_name` | `Home`, `Away`; event "Home v Away" |
| `event_starts_at` | empty: `Game Date` has no time |
| market | `Market`: `ahou` "Asian total goals", `ou` "Total goals", `ah` "Asian handicap", `1x2` "Match result", `ml` "Draw no bet", `extot` "Exact total goals"; any other code is used as the name. `fb_ht` adds " – 1st half", `fb_et` " – extra time" |
| `pick` | `Bet Type` of the fill with the largest stake, as written (e.g. "AGAINST Under 2.0 (Asian)", "Over 2.0 (Asian, 0-0)": the score is the score when the bet was placed in-play) |
| tags | "In-play" when any fill has `In Running` = `Yes` |
| `notes` | "Sportmarket order 2384015187 · 6 fills: mbook ×4, molly, fair" |

`Order Placer`, `Username`, `Country`, `Selection`, `Exchange Role` and `Event Name`
(always empty) are not used. List entries match the user's existing ones by name,
case-insensitively, before new ones are created.

**Result.** The export has no result column, only P&L. Settled orders get their result
from the payout Sportmarket reports: payout = stake + sum of `Reconciled P&L`. Compare it
with the calculated payout of each result (won, lost, void, half-won, half-lost) at the
bet's odds and stake, and take the nearest. The bet is settled through the settle service
with that result; when the reported payout differs from the calculated one (rounding of
the 3-dp odds, Sportmarket's cents, or fills with different results), it is kept as a
**manual payout**. `settled_at` is the game date at 23:59 in the user's time zone (6.2; the export has no
settlement time), but never before `placed_at`. On the owner's full export (588 orders)
this gives 331 won, 157 lost, 54 void, 30 half-won and 10 half-lost, with no order close
to two results; 211 bets get a manual payout, at most €1.14 from the calculated one.
An order whose reported loss is larger than its stake (payout below 0, which a bet
can't have) is imported as **lost** with payout 0, and its notes and the preview say
"Sportmarket reported a P&L of −150.02 on a stake of 150.00; recorded as lost."

**Rows that are skipped**, each listed with its reason in the preview:
- every row of the order failed;
- any non-failed row is not `settled` or `void` (the order isn't settled yet; import it
  again later);
- the order was imported before (`bets.external_ref` = `sportmarket:<Order Id>`, a new
  nullable column, unique per user). A bet in Settings → Deleted bets still counts (6.11):
  deleting an imported bet must not make the next import bring it back. Deleting it for
  good frees its order.

**Bets already entered by hand (6.10).** Open orders are skipped, so a bet typed in while
its order was open would be added again once the order is settled. An order is a
**possible duplicate** when the user has a single without `external_ref` at the chosen
bookmaker with exactly the same stake, the same event name (ignoring case) and a
`placed_at` at most 24 hours before or after the order's. Open and settled bets count;
deleted ones don't. The preview lists these orders in their own group, "Possible
duplicates", each with the existing bet's pick, odds, time and whether it is open, and a
link to it (opened in a new tab, so the preview stays). They are not imported unless the
user ticks "Import anyway". The existing bet is never merged or changed. A bet whose
event name is spelled differently from Sportmarket's is not detected. The BetLedger-format
import has no such warning.

**Undoing an import (6.15).** Every bet of one confirmed import gets the same
`import_batch`. After importing, the page goes to the bets list (Settled tab) filtered to
that import, with "Imported n bets." and **Undo this import** (8.5: the bulk-delete
confirmation, then every bet of the import is deleted; see "Feedback banner with Undo"). The Filters sheet has an "Import" field
listing the user's imports that still have bets, newest first ("27 Nov 2026 14:03 · 16 bets", the time the import was
confirmed, in the user's time zone). Since 6.11 the deleted bets go to Settings → Deleted
bets and still hold their `external_ref`; deleting them for good there ("Delete all for
good") frees it, so the file can be imported again. The message after importing says so.

## Export

Settings → Export downloads all of the user's bets as one CSV file,
`betledger-bets-YYYY-MM-DD.csv` (the date is today in UTC). The delete-account dialog
links to the same download ("Download your bets first"), since it is the only backup a
user has. Built in roadmap 4.2; 4.6 imports this exact format, so the columns are a
contract: add columns only at the end, never rename or reorder them.

**File.** UTF-8 with a byte order mark (so Excel on Windows shows æøå), comma separated,
RFC 4180 quoting: a field containing a comma, a double quote or a line break is wrapped in
double quotes and its double quotes are doubled; backslashes are not escape characters.
Rows end in CRLF; line breaks inside notes are kept as they are. The first row holds the
column names. A user without bets gets only that row.

**Rows.** One row per selection. The bet's columns are repeated on every row of the bet,
and `bet_id` groups the rows of an accumulator. Bets are ordered by `placed_at`, then
`bet_id`; a bet's rows by `selection_position`.

**Conventions.**
- *Empty cell* = no value (null).
- *Money:* amounts in major units with a decimal point and two decimals, no thousands
  separator, a leading `-` when negative (`12.50`, `-0.05`, `0.00`), in the bet's
  `currency`. Converted from minor units with integer arithmetic only.
- *Decimals* (odds, total odds, exchange rate, probability, bet value): plain decimal
  form with a point, **trailing zeros dropped** (`1.850` → `1.85`, `2.000` → `2`, rate
  `1.00000000` → `1`). Odds are decimal odds as stored, never converted to another
  format. Dropping the zeros makes SQLite and Postgres produce the same text.
- *Dates and times:* ISO 8601 in UTC with a `Z` offset, to the second
  (`2026-11-23T14:05:00Z`). Still UTC once per-user time zones (6.2) exist: the file is
  a backup, and UTC is what is stored.
- *Booleans:* `yes` or `no`.
- *Enums:* the stored values: `type` `single`/`accumulator`, `status` `open`/`settled`,
  `result` `won`/`lost`/`void`/`half_won`/`half_lost` (empty = pending).
- *Lists of names* (tags, teams): names joined with ` | ` (space, bar, space), sorted by
  byte value. List entries are exported by name, never by internal id. List names can't
  contain `|`, so splitting on ` | ` gives the names back.

**Columns**, in order:

| Column | From | Notes |
|---|---|---|
| `bet_id` | `bets.id` | groups an accumulator's rows; only meaningful within one export |
| `external_ref` | `bets.external_ref` | e.g. `sportmarket:2384015187` |
| `type` | `bets.type` | |
| `placed_at` | `bets.placed_at` | UTC |
| `bookmaker` | bookmaker name | |
| `currency` | `bets.currency` | ISO 4217; the currency of `stake`, `payout` and `profit` |
| `base_currency` | the user's base currency | what `exchange_rate` converts to; the same on every row |
| `exchange_rate` | `bets.exchange_rate` | 1 `currency` = this many `base_currency` |
| `stake` | `bets.stake` | money |
| `is_free_bet` | `bets.is_free_bet` | `yes`/`no` |
| `total_odds` | `bets.total_odds` | |
| `probability` | `bets.probability` | percentage (`55.5` = 55.5 %) |
| `bet_value` | `bets.bet_value` | percentage |
| `status` | `bets.status` | |
| `settled_at` | `bets.settled_at` | UTC; empty while open |
| `payout` | `bets.payout` | money; empty while open |
| `payout_is_manual` | `bets.payout_is_manual` | `yes`/`no` |
| `profit` | `bets.profit` | money; empty while open |
| `tipster` | tipster name | |
| `tags` | tag names | ` \| `-separated |
| `notes` | `bets.notes` | |
| `selection_position` | `selections.position` | 1, 2, … within the bet |
| `sport` | sport name | |
| `competition` | competition name | within the sport |
| `market` | market name | |
| `teams` | team names | ` \| `-separated, within the sport |
| `event_name` | `selections.event_name` | |
| `event_starts_at` | `selections.event_starts_at` | UTC |
| `pick` | `selections.pick` | |
| `odds` | `selections.odds` | |
| `closing_odds` | `selections.closing_odds` | |
| `result` | `selections.result` | empty = pending |
| `cash_out_amount` | `bets.cash_out_amount` | money; empty when the bet isn't cashed out (added in 4.4a, so it comes after the selection's columns but is the bet's) |
| `partial_cash_outs` | `partial_cash_outs` | the bet's partial cash outs, oldest first, ` \| `-separated, each "amount for stake at time": `40.00 for 50.00 at 2026-11-23T14:05:00Z`; empty when there are none (added in 4.4b, the bet's) |
| `imported_event_at` | `bets.imported_event_at` | UTC; the game date of a bet imported from Sportmarket, empty for others (added in 6.18, the bet's) |

The rows are built by `App\Domain\Export\BetsCsv` and written by
`App\Http\Controllers\Settings\ExportBetsController`, which reads the bets through the
user's own relation in chunks with every relation eager loaded.

## Import in BetLedger's own format

Settings → Import (roadmap 4.6) reads the CSV from "Export" back in, e.g. to restore a
backup after "Reset account" or to move bets to another account. It is the same page as
the Sportmarket import: a **File** choice ("Sportmarket orders export", the default, or
"BetLedger export"), upload, a preview of every bet, then "Import n bets". There is no
bookmaker to choose: each bet names its own. Saving goes through the record and settle
services in one transaction, every bet gets the same `import_batch` (so it can be undone
as in "Undoing an import"), and the page then goes to the **All** tab of the bets list
filtered to the import. Built by `App\Domain\Import\BetLedger\BetLedgerImport` (read and
check, nothing saved) and `RecordBets` (save).

**Reading the file.** Columns are found by their header names, so their order doesn't
matter and columns added later by a newer export are ignored; a missing column, a row
with the wrong number of cells or without a `bet_id`, or a file without bets refuses the
whole file. Columns added to the export after 4.6 (`cash_out_amount`, `partial_cash_outs`, `imported_event_at`) may be missing,
so older exports still import; a missing one reads as empty. A byte order mark is allowed. Rows are grouped into bets by `bet_id` (never
matched to existing bets) and a bet's selections are put in `selection_position` order,
which must number them 1, 2, … The bet's columns must be the same on every row of a bet.

**What is read.** Only what the user entered: `placed_at`, `bookmaker`, `currency`,
`exchange_rate` (with `base_currency`), `stake`, `is_free_bet`, `probability`,
`bet_value` (when there is no probability), `settled_at`, `payout` (when
`payout_is_manual` is `yes`), `tipster`, `tags`, `notes`, `external_ref`,
`cash_out_amount`, `partial_cash_outs`, `imported_event_at` and every selection column. What BetLedger works out (`type`, `total_odds`, `status`, `profit`, a
calculated `payout`, and the bet value from a probability) is worked out again from the
results by the settlement rules, so it can't disagree with them.
- *Bookmaker.* The user's bookmaker with that name (the same spelling first, else
  ignoring case), active or not. Its currency must be the bet's `currency`.
- *Exchange rate.* Kept when the file's `base_currency` is the user's base currency;
  otherwise the bookmaker's current rate is used, as in the bet form. A bet in the base
  currency has rate 1, as always.
- *Settlement.* A bet whose results settle it gets the file's `settled_at`; a manual
  payout is kept as a manual payout. A bet with a `cash_out_amount` is cashed out for
  it, whatever its results, and gets the file's `settled_at`. Partial cash outs are kept
  as they were (amounts, stakes and times) and must leave part of the stake on. A bet with an `external_ref` (one imported from
  Sportmarket) and no start times is decided on its game date, as when it was first
  imported (`event_at`): the file's `imported_event_at`, or, in an export from before
  6.18 that lacks it, its `settled_at`.
- *List entries* match the user's own by name, ignoring case, or are added, as in the
  bet form. Tags and teams are split on ` | `.
- *Dates and times* must be written as the export writes them, `2026-11-23T14:05:00Z`.

**Skipped and errors.** A bet whose `external_ref` the user already has (deleted bets
included) is skipped as "Imported before (sportmarket:2384015187).". Everything the bet
form, the API or the export would not accept is an error for that bet only, naming the
line and column (for example "Line 12: you have no bookmaker named Pinnacle. Add it on
the Accounts page, then preview the file again."): an unknown bookmaker, another
currency than the bookmaker's, amounts, odds, dates, results or `yes`/`no` values that
can't be read, names with `|`, texts that are too long, more than 20 selections, total
odds above the limit, `payout_is_manual` on an open or cashed-out bet, or an `external_ref` that
appears on two bets of the file. The other bets are still imported.

## Deleted bets

Deleting a bet (the bet page, or Delete in the bets list's Select mode) only marks it
deleted (`bets.deleted_at`, roadmap 6.11); its selections, results, teams and tags stay
attached. The confirmation says "You can restore it from Settings for 30 days", and the
message after deleting points to Settings → Deleted bets.

A deleted bet is left out of everything that reads bets: the bets list (every tab,
search, filters, import batches and Select all), the bet page and edit form (404, also
from a page left open in another tab), inline settling, Home, statistics, the bankroll,
the CSV export and the API. Every bet query goes through the `Bet` model (`SoftDeletes`),
so the scope applies; the statistics query's plain rows (6.17) start from it too.

**Settings → Deleted bets** lists the user's deleted bets, most recently deleted first,
25 per page, each with its title, bookmaker, stake and result, the day it was deleted and
the day it will be deleted for good. **Restore** brings it back unchanged (with "View
bet"); **Delete for good** removes it with its selections and links after a
confirmation; **Delete all for good** (with a confirmation naming the count) empties the
page, e.g. after undoing an import. Everything goes through the user's own
`bets()->onlyTrashed()`, so another user's bet, or one that isn't deleted, is "not
found". `model:prune` runs daily (`routes/console.php`) and deletes bets deleted 30 or
more days ago (`Bet::DAYS_KEPT_DELETED`, `Prunable`).

What a deleted bet still affects, because restoring it brings it back:
- *Imports.* Its `external_ref` still blocks importing the same order (see "Import from
  Sportmarket").
- *Currencies.* A bookmaker's currency and the user's base currency stay locked while
  deleted bets use them, until those are deleted for good; the pages say so.
- *List entries.* A deleted bet doesn't keep a sport, competition, team, market, tipster
  or tag "in use". Deleting such an entry on the Lists page deletes the deleted bets that
  use it for good (a restored bet must not lose its sport or team), and the confirmation
  says how many. Tags are the exception (4.12): deleting a tag takes it off deleted bets
  too, and they stay in Deleted bets without it.
- *Reset account.* Deletes deleted bets for good too, and its warning counts them.

## Reset account

Settings → Account has a "Reset account" section above "Delete account", in its "Danger
zone" (roadmap 6.19; moved off Profile in 8.2).
It permanently deletes all of the user's bets (recently deleted ones included, 6.11), with their selections, selection teams,
tag links and results, and keeps the account itself, bookmakers, list entries (sports,
teams, tags, …), bankroll deposits, withdrawals and transfers, settings and API tokens.
Statistics are then empty and bankroll balances only include deposits, withdrawals and
transfers.

The button opens a dialog with a danger callout: how many bets will be deleted, what is
kept, and that it cannot be undone. Like the delete-account dialog, it links to the CSV
export ("Download your bets first") as the only backup and asks for the password. The
button is disabled while the user has no bets. Built by
`App\Livewire\Settings\ResetAccountForm`, which deletes through the user's own `bets()`
relation in one transaction; the cascading foreign keys remove the rest.

## Delete account

Below Reset account, "Delete account" (from the starter kit) asks for the password and
deletes the user with everything they own: bets (deleted ones included), lists,
bookmakers, bankroll deposits, withdrawals and transfers, and API tokens. Done by
`App\Domain\Account\DeleteAccount` in one transaction: it deletes the API tokens (they
point at the user without a foreign key) and the user; the `user_id` foreign keys cascade
to the rest. `DeleteAccountWithDataTest` deletes the full demo data set and checks every
user-owned table, on SQLite and Postgres (6.13).

## API

A JSON API under `/api/v1` for scripts and apps that record bets on the user's account.

**The contract is `docs/api/openapi.yaml`** (OpenAPI 3.0): endpoints, fields, rules,
errors, examples, the versioning policy and a changelog. It is the only thing projects
that use the API rely on; they copy it from `main`. Anything a consumer needs to know
goes there, not here. `tests/Feature/Api/OpenApiContractTest.php` keeps it true: every
API route must be in it, its examples must be valid and work, and real requests and
responses are checked against it.

**Changing the API.** Change the code and `openapi.yaml` in the same PR, bump
`info.version` and add a changelog line. Within v1 only additive changes (new
endpoints, new optional request fields, new response fields); anything that breaks a
consumer needs `/api/v2`, agreed with the consumers first.

**Authentication.** Personal access tokens (Laravel Sanctum). The user creates a token
on **Settings → API tokens** (named after what uses it; the value is shown once, only a
hash is stored), sees when each token was last used, and revokes tokens there. A token
acts as its user and only ever reads or writes that user's data. Tokens don't expire
and have no separate abilities (see the open question). 60 requests per minute per
user.

**`POST /api/v1/bets`** records a new bet with the same fields and rules as the New bet
form, through the same `RecordBet` service: list entries are matched by name or added,
the currency and default rate come from the bookmaker, and the bet is always open.

## Screens and visual design

Mockups: `docs/design/project/*.dc.html` (also published as a private canvas for the owner).
They are the reference for layout and copy; sample numbers in them are illustrative.

| Screen | Mockup | Notes |
|---|---|---|
| Home / overview | `Main.dc.html` | Month profit card with sparkline, 4 KPI tiles, open bets preview |
| New / edit bet | `NewBet.dc.html` | Single/Accumulator switch; essentials first, "More details" folds competition, market, closing odds, tipster, tags, notes, exchange rate; live payout preview; sticky Save |
| Bets list | `Bets.dc.html` | Open/Settled/All tabs, filter chips; **inline settle buttons** per pending selection (Won, Lost, Void, ½ Won, ½ Lost) with Undo; a Select mode for bulk Delete and Add/Remove tag (6.15, not mocked) |
| Bet detail | `BetDetail.dc.html` | Result, profit in bet + base currency, CLV, result buttons, clear result, add or change closing odds per selection (6.9, not mocked), **manual payout override**, facts, delete |
| Statistics | `Statistics.dc.html` | Date range, filter chips, include-free-bets toggle, KPI tiles, cumulative profit chart, breakdown table by dimension, odds-range ROI bars, CLV panel |
| Bankroll | not mocked | Total card (balance, then bets, in open bets, turnover, ROI, profit tiles); one card per bookmaker with the same figures in its currency plus deposited/withdrawn, Add deposit / Add withdrawal, expandable transaction list with Edit and Delete |

Not mocked (build plainly in the same style): bookmakers management, lists management,
settings (base currency), bankroll.

**Layout:** phone first for everything except statistics. Phone: bottom tab bar (Home,
Bets, centre "+" New bet, Stats, Settings). Desktop (≥ 1024 px): left sidebar with the
same items. Touch targets ≥ 44 px. The New bet and Edit bet forms are task screens with
their own × close and a save bar flush at the bottom, so they have no tab bar (8.3).

**Settings (8.2):** grouped, with fewer pages. **Account** (profile, password, and a
"Danger zone" with Reset account and Delete account), **Preferences** (currency and time
zone, date format, appearance), **Your data** (Import, Export, Deleted bets) and **API
tokens**; on
phones also **Money and lists** (Bookmakers, Bankroll, Lists) and Log out. Below 1024 px,
`/settings` is that list and each item opens its own page with "‹ Settings" back and the
page title, with no menu above it; Bookmakers, Bankroll and Lists have the same back link.
On desktop the list sits beside every settings page. Each page is titled "<Page> ·
BetLedger", and labels are in sentence case ("Reset account", "Log out").

**Style: "calm fintech".**

| Token | Light | Dark |
|---|---|---|
| Background | `#F7F7FB` | `#111118` |
| Surface (cards) | `#FFFFFF`, 16–20 px radius, soft shadow or `#EEEDF4` border | `#1A1A23` |
| Text / muted | `#16151F` / `#5B5970` | `#ECEBF3` / `#A3A1B5` |
| Accent | `#6C5CE7` (soft: `#EFEDFD`, text on soft: `#3F2FB8`) | `#8B7FF0` |
| Profit text / fill | `#067647` / `#12B76A` (soft bg `#E7F8EF`) | `#4ADE80` / `#12B76A` |
| Loss text / fill | `#B42318` / `#F04438` (soft bg `#FEECEB`) | `#F97066` / `#F04438` |

- Font: **Geist** (Google Fonts), `font-variant-numeric: tabular-nums` everywhere numbers
  appear.
- Profit/loss is never shown by colour alone: always a `+`/`−` sign.
- Implement with Flux (free) components + Tailwind 4 theme tokens; map the tokens above
  into the Tailwind theme rather than hard-coding hex values in views.

### Keeping the user's place (8.4)

A bet opened from the bets list, Statistics or Charts remembers where it was opened from,
in its `back` URL parameter (`App\Domain\Navigation\ReturnTo`: only a relative URL of
`/bets`, `/statistics` or `/charts`, with its query, is accepted; anything else is ignored).

- **Back** on the bet page, the close button on its edit form, and the redirects after
  deleting or saving it lead to that exact URL (tab, search, filters, order, page). Without
  one they lead to the bets list, as before.
- Each card in the bets list links to its bet with the list as it is at that moment, so
  a change made on the page (a new search, a filter) is in the link. A page past the end
  of the list (its last bet was deleted) shows the last page.
- Statistics rows, month rows and "View bet" tiles carry the page's own URL, so a list
  opened from Statistics shows a **← Back to statistics** chip above the search, and a
  bet opened from there goes back to the list, which still has the chip.
- In **Select mode** a tap anywhere on a card ticks or unticks its bet. The card is not a
  link while selecting, and a ticked card has an accent border.

### Settled cards and list totals (8.7)

- A **settled card** leads with the bet's signed profit, right-aligned as its main number
  (with "≈ base" for a bet in another currency), and "stake @ total odds" beneath. A
  small result chip (Won, Lost, Void, ½ Won, ½ Lost, Break even, Cashed out), coloured by the
  profit, and "Payout …" replace the large coloured block.
- The **large block** (result, payout, profit, Undo) shows only right after a result is
  set from the list, while Undo is offered; the card then still leads with the stake.
- The **Settled and All tabs** show "n bets · turnover · profit · ROI" above the cards
  for the search and filters in use, worked out by `StatisticsQuery::figuresOf()` and
  `StatisticsCalculator::totals()`, so the figures are the ones Statistics shows for the
  same filters (base currency; free bet stakes are not turnover, their profit counts).
  On All the count reads "12 bets, 8 settled" when some are open. The Open tab, and a
  list with no settled bets, keep the plain "n bets" line (shown while narrowed).

### Result states on the bet page (8.11)

- **Pressed result.** The pressed result button is filled (green for Won and ½ Won, red
  for Lost and ½ Lost, grey for Void) and has a check above its label, in light and dark.
  The same buttons are on the bet form for editing.
- **One header** for singles and accumulators: the title is the event name of a single,
  or "3-fold accumulator"; under it the outcome badge and the signed profit (with
  "≈ base" for a bet in another currency). The badge is the chip of the bet's card in the
  list (8.7): a single's result, "Won", "Void", "Break even" or "Lost" for an accumulator, or "Cashed
  out".
- The link that makes a selection pending again reads "Clear result" everywhere.

### Feedback banner with Undo (8.5)

One banner, `<x-banner>` ("What happened · Undo"), reports a change: a heading, an
optional note, and View or Undo on the right. A page-level change uses
`<x-feedback-banner>` (green, with a tick, announced to screen readers); the large block on
a bet card right after settling (8.7) is the same banner in the result's colour.

- **Delete** (the bet page, or Select → Delete): "Bet deleted." / "3 bets deleted." with
  "It stays (They stay) in Settings → Deleted bets for 30 days." **Undo** restores exactly
  those bets, on the list (or Statistics) the user came back to, with its tab, filters and
  page.
- **Save** (Save bet, which goes to the bets list, and Save and add another, which stays on
  the form): "Saved Arsenal −0.25 @ 1.95 · €10.00" (the pick, or "3-fold accumulator",
  total odds and stake) with **View** and **Undo**. Undo deletes the bet, giving the delete
  banner, whose Undo restores it.
- **Import:** "Imported 16 bets." (for Sportmarket with "To import the file again after
  undoing it, delete its bets for good in Settings → Deleted bets.") and **Undo this
  import**, which opens the bulk-delete confirmation ("Delete 16 bets?") and then deletes
  every bet of that import, giving the delete banner.
- Tag changes from Select mode use the banner without Undo; so does "Bet updated."
- The banner stays until the next bulk action or Select. Undo goes through the user's own
  bets only (`BulkBetActions::delete()` / `restore()`), and what it undoes is held on the
  server (a locked property, or the flashed session after a redirect), never sent by the
  browser.

### Form validation (8.10)

Every form turns off the browser's validation (`novalidate`), so every error is the app's
own, in English, under its field, and all of them show at once.

- **After a failed save** the form dispatches `scroll-to-first-error`; the first error is
  scrolled to the middle of the screen, which keeps it clear of the sticky save bar.
- **A field that shows an error is checked again as it changes** (the
  `RechecksInvalidFields` trait): the error goes when the value is fixed, or changes to
  the problem that is left. Fields typed as text check when you leave them (`app.js` sends
  the change, only on a form that shows errors); on the bet form stake, odds and
  probability check while you type. A decimal comma counts ("1,95").
- **Messages name the problem.** Stake: "Enter the stake as a number…", "at most 2
  decimals", "too large", "must be above 0". Odds: "Enter the odds as a number…", "at most
  3 decimals", "can’t be above 9,999,999.999", "must be above 1". They come from
  `Money::stakeProblem()` and `Odds::selectionOddsProblem()`.
- **The payout preview** says "Enter valid odds and a stake to see the payout." while it
  can't be calculated.
- **Amounts** (deposits, withdrawals, transfers, cash outs, the amount actually paid and
  the stake still on) name the problem the same way, from `Money::amountProblem()`,
  `paidAmountProblem()` and `stakeProblem()`.
- **New passwords** (reset password and Settings) show "At least 8 characters." under the
  field, and a mismatch shows under **Confirm password**.

### Polish pass (8.13)

- **Dates have a year from 2000 to 2099.** Any other year, in any date field or in a
  `from`/`to` URL parameter, is not a date: a field says "Enter a real date, like …", and
  a URL value is no limit. A mistyped year (0202 for 2026) would otherwise make the
  profit chart draw every month since.
- **Tablets (768 to 1023 px).** Every page keeps to a column of at most 720 px, centred,
  and the tab bar's items stay together in the middle. From 640 px the items are spaced
  evenly around the + button rather than across the whole width.
- **Home.** The profit card opens Statistics for the month shown, and says what the month
  before made ("vs +€20.00 last month", "vs … in August 2026") when it had settled bets.
- **Profit chart label.** Besides the date and the running total it says what that period
  alone made and how many bets it had.
- **Bet page.** A selection whose event hasn't started says so ("Starts in 2 days",
  "Starts tomorrow", "Starts in 3 hours"). Settling it early stays possible.
- **Bets.** A copy's form says "Copy of …" under its title until it is saved. The bulk
  tag dialog also takes a new tag's name (the tag with that name, ignoring case, if there
  is one).
- **Lists** can add tipsters and tags. **Bankroll** shows one row per account (name,
  balance, profit) that opens to its figures, buttons and transactions. The **import
  preview** adds up the stake (free bets left out) and profit of what it will save, per
  currency.

### Remembered filters (8.14)

The bets list, Statistics and Charts remember the state they were last left in
(`App\Domain\Navigation\RememberedFilters`), per device: it is kept in the session, under
the user's id, so it lasts until logout and one user's state never reaches another.

- **Bets list:** tab (unless Open), order, search and filters. Not the page, and not the
  page it was opened from (the "Back to statistics" chip).
- **Statistics:** range and custom dates, filters, free bets, breakdown dimension and order.
- **Charts** (9.3): range and custom dates, filters and free bets, **separately from
  Statistics**: changing one page never changes the other (owner, December 2026).
- Opening any of them **without URL parameters** (the menu, Back from a bet opened without
  a `back`) redirects to the page with the remembered state in its URL
  (`RestoreRememberedFilters` middleware), so the URL always shows what the page shows.
  A URL **with parameters** (a statistics row, a `back` link, a shared URL) is shown as it
  is and becomes the remembered state. A page in its default state remembers nothing.
- Restored list entries (bookmaker, sport, competition, team, market, tipster, tag) and
  imports that no longer exist, or aren't the user's, are dropped quietly.
- **Clear filters** clears what it always cleared, and the remembered state follows the
  page, so the cleared filters are forgotten.
- Home's "Settle →" and "All N open bets" link to the Open tab explicitly
  (`?status=open`), so they show every open bet rather than a remembered list.

### Error pages (8.12)

The 403, 404 and 500 pages are BetLedger's own (`resources/views/errors/`, through the
`x-error-page` component). A signed-in user sees them in the app layout, with the menu,
a short message and **Back to your bets**; anyone else sees the sign-in layout with
**Log in**. The 500 page never shows the error's details.

Another user's record answers **404**, exactly like one that doesn't exist, so the page
doesn't confirm that the id is in use (owner, December 2026). Every policy refuses
another user's record with `denyAsNotFound()` (`App\Policies\Concerns\HidesOtherUsersRecords`);
403 is left for things the user owns but can't do, such as adding a transaction to one
of their own inactive accounts.

### First-run setup (8.8)

The app has no registration page (6.12), so the first-run step comes after the first
sign-in. While an account has no bookmaker or no bet, Home shows a **Set up BetLedger**
card (`App\Livewire\Overview\SetupCard`) in place of the month figures, with three steps
(`App\Domain\Setup\SetupStep`, progress in `SetupProgress`):

1. **Choose your currency and time zone.** A form on the card, filled in with the
   account's base currency and time zone (or the browser's zone while the account still
   has the default UTC). **Save and continue** saves both and stamps
   `users.preferences_confirmed_at`. Saving either section of Settings → Preferences
   ticks this step too. Once done, the step shows "DKK · Europe/Copenhagen" with a
   **Change** link to Preferences while the currency can still change.
2. **Add a bookmaker** (a wallet or virtual account doesn't count). The button opens the
   Accounts page with the Add form open (`/accounts?new=bookmaker`). Saving the first
   bookmaker shows "Bookmaker added" there with **Record your first bet**.
3. **Record your first bet**, the bet form.

Done steps get a tick and the next step the primary button; later steps can still be
taken first. The card goes away once there is a bookmaker and a bet, even if step 1
was never confirmed. The empty states of Bets, Statistics and the bet form (without an
active bookmaker) show the button of the first step that isn't done
(`x-setup-step-button`): **Set up BetLedger** (to Home), **Add a bookmaker**, or **New
bet**. `php artisan user:create` takes `--currency` (default EUR) besides `--timezone`;
the user still confirms both on the card.

## Open questions

<!-- Owner decisions still pending, plus assumptions Claude sessions had to make. -->

- **Postgres version in CI (assumed in 3.1).** The docs don't say which Postgres version
  production runs. CI uses the `postgres:17` image; change it in `.github/workflows/ci.yml`
  if production is on another major version.
- **Bookmakers and Lists on phones (assumed in 2.1).** The phone tab bar has five slots
  (Home, Bets, New bet, Stats, Settings) and the mockups don't show where Bookmakers and
  Lists go on phones. They are linked from the Settings page on phones (and from the
  sidebar on desktop), and the Settings tab stays highlighted on those pages. Log out is
  also on the Settings page on phones. Since 8.2 they sit under "Money and lists" on the
  Settings list.
- **Dark-mode tokens not in the style table (assumed in 2.1).** The table gives no dark
  values for the card border, the soft accent/profit/loss backgrounds or text on the
  accent colour. Chosen: border `#2A2935`, accent soft `#26233F` (text `#C4BDFA`), profit
  soft `#12261D`, loss soft `#2E1717`, and dark text (`#111118`) on the `#8B7FF0` accent
  for contrast. Revisited in 2.16: kept. Every text/background pair in both themes is
  at least WCAG AA (4.5:1), e.g. muted on dark surface 6.8:1, dark text on the dark
  accent 5.7:1.
- **Page widths on desktop (assumed in 3.5).** Home and Statistics use the full content
  width (up to 1120 px). On desktop, Home shows the KPI tiles in one row above the profit
  card and the open bets side by side; phones keep the stacked layout. The Bets list
  stays a single column capped at 672 px (`max-w-2xl`): its cards put the title and the
  amounts on opposite edges, which drift apart and get harder to scan when stretched,
  and a multi-column grid would break the list's top-to-bottom sort order. The bet form
  and bet detail stay narrow and centred. The public `/` page redirects to Home, or to
  the login page for guests.
- **Touch targets on desktop (assumed in 2.16).** The ≥ 44 px rule is applied below the
  desktop breakpoint (1024 px), where the phone layout is used. On desktop, Flux's
  compact controls (40 px inputs, 32 px small buttons) stay as they are, since they're
  used with a mouse. Small controls that keep their look on phones (the free-bet switch,
  checkboxes, the × on team/tag chips) get an invisible 44 px hit area instead.
- **Rounding negative amounts (assumed in 2.2).** "Round half up" is only ambiguous for
  negative values, which settlement never rounds (payouts are ≥ 0) but base-currency
  conversion of a loss does. Chosen: negatives round half **away from zero** (−2.5 → −3),
  so a loss converts to the same magnitude as an equal profit.
- **Supported currencies (assumed in 2.3).** v1 offers a fixed list of two-decimal
  currencies: AUD, CAD, CHF, CZK, DKK, EUR, GBP, NOK, NZD, PLN, SEK, USD
  (`App\Domain\Currency`). Adding one is a one-line change.
- **Changing the base currency (assumed in 2.3).** Base currency is set on its own
  Settings → Currency page (Settings → Preferences since 8.2). Changing it sets the rate of bookmakers in the *new* base
  currency to 1 and leaves every other rate as it was; the page tells the user to check
  their bookmakers' rates. Rates are not converted automatically (a bookmaker in the old
  base currency keeps its rate of 1 until the user edits it).
- **Reactivating bookmakers (assumed in 2.3).** Deactivation is reversible: an inactive
  bookmaker has a Reactivate button. Bookmakers can't be deleted (they will hold bets).
- **Decimal comma (assumed in 2.3, revised in 2.6).** Phone keyboards in many locales
  only offer a comma on the decimal keypad, so odds, closing odds, stake and exchange
  rates (bet form and Accounts page) accept one decimal comma (`1,95` = `1.95`).
  Thousands separators are not accepted (`1,000.50` is rejected), so amounts are never
  ambiguous.
- **Deleting list entries (assumed in 2.4).** The Lists page deletes an entry only while
  nothing uses it; otherwise it shows "In use" instead of Delete. A sport counts as in use
  while it has competitions or teams (deleting it would delete them too); from 2.5 on, an
  entry used by a bet or selection is in use. Renaming to a name that already exists in
  the list (or, for competitions and teams, in the same sport) merges the two instead
  (4.5, see "Merging list entries"). Competitions and teams can't be moved to another
  sport. **Tags are the exception (4.12, asked for by the owner):** every tag has Delete,
  also while bets use it. Tags are labels, so deleting one takes it off every bet that has
  it, deleted bets included, and keeps the bets (`App\Domain\Lists\DeleteTag`, one
  transaction); deleted bets are never deleted for good because of a tag. The
  confirmation says how many bets lose it, e.g. "“Value” is on 42 bets (3 of them
  recently deleted). Deleting it removes it from those bets. Statistics by tag and
  bets-list filters on it will no longer show it. This can’t be undone." (with "1 bet …
  from that bet" and "2 recently deleted bets" when those apply; an unused tag just says
  "This can’t be undone."). The name is in curly double quotes like the rest of the
  page's dialogs. Sports, competitions, teams, markets and tipsters stay blocked while in
  use.
- **Merging list entries (assumed in 4.5).** Duplicates are merged on the Lists page by
  renaming one entry to the other's name: there is no separate Merge button (a third
  button doesn't fit a phone row, and a picker of hundreds of teams is no easier than
  typing the name). The rename dialog says so under the name ("To merge it into another
  team in Football, type that team's name"), and so does the note below the list.
  - *Which entry is meant.* The new name is matched to the other entries of the list
    ignoring case, as the bet form matches names: an exact match first, else the oldest.
    Competitions and teams only match entries of their own sport, so they can't be
    merged across sports. Saving an unchanged name never merges.
  - *Confirmation.* Nothing is saved until the user confirms. The dialog's second step
    says how many bets use the merged entry (and how many of those are recently
    deleted), that they will use the kept entry instead, that the merged entry is
    removed, and that this can't be undone. Back returns to the name.
  - *What moves.* Every bet and selection that uses the merged entry uses the kept one
    instead, deleted bets included (a restored bet keeps a valid entry). A bet or
    selection that already has both (a tag, a team) keeps the kept one once. The
    merged entry is deleted. Merging a sport moves its selections, competitions and
    teams to the kept sport; a competition or team with the same name (ignoring case)
    as one already in the kept sport is merged into that one. Event names and picks are
    free text and stay as typed. `App\Domain\Lists\MergeListEntry` does it in one
    transaction.
  - *No aliases.* The merged name is not remembered, so a later Sportmarket import or a
    bet typed with the old spelling creates it again. If that happens often, a merge
    could keep the old name as an alias the bet form and the import map to the kept
    entry (owner to decide).
- **Searching the Lists page (assumed in 4.11).** A search field sits above the open
  list (not shown while the list is empty). It filters the list as you type (after a
  short pause) to the names that contain the text anywhere, ignoring case, with `%`,
  `_` and `!` matching themselves; at most 100 characters are used, and surrounding
  spaces are ignored. The comparison is `LOWER(name) LIKE ? ESCAPE '!'` with a
  lower-cased term, as in the bets list search (6.3), so SQLite and Postgres agree
  (SQLite only folds ASCII letters, so "ø" and "Ø" only match each other on Postgres).
  Assumed:
  - *In the URL.* The text is the `search` query parameter beside `list`, and it stays
    when another tab is opened: a tab shows the entries of its own list that match it.
  - *"n of m".* Shown under the field only while a search is in use: n entries match,
    out of the m in the open list. When none match, the list is replaced by "No teams
    match ‘…’" (the field stays so the text can be changed). Competitions and teams stay
    under a heading per sport, and a sport without a match is left out.
  - *Rename, merge and delete* work on the entries found, as before. An entry that no
    longer matches the search (renamed, merged or deleted) just leaves the list.
- **Case in list names (assumed in 2.4, revised in 2.6).** The Lists page keeps names
  unique as typed, but the bet form matches a typed name to an existing entry ignoring
  case ("arsenal" uses "Arsenal"), so it never creates near-duplicates. Competitions and
  teams are matched within the selection's sport: "Brazil" in volleyball is a different
  team from "Brazil" in football.
- **Owner on selections and pivots (assumed in 2.5).** `selections`, `bet_tag` and
  `selection_team` also store `user_id` (always the bet's owner). Bets and selections
  reference bookmakers, list entries, bets and selections together with the owner
  (`(x_id, user_id)` foreign keys), so the database itself refuses linking another user's
  records, as for competitions and teams in 2.4. `type`, `status` and `result` are string
  columns backed by PHP enums rather than database enums.
- **What 2.5 leaves to the bet form (assumed in 2.5).** The database does not check that a
  selection's competition and teams belong to the selection's sport, that `type` matches
  the number of selections, or that `total_odds` matches them; saving a bet (2.6/2.7) and
  settling it (2.9) keep these consistent.
- **Base currency with bets (assumed in 2.5).** Once a user has a bet, the Currency page
  shows the base currency without a Save button and explains why; the model refuses the
  change too. Deleting every bet unlocks it again (since 6.11, once deleted bets are
  deleted for good).
- **Bet form details (assumed in 2.6).** List entries are typed with suggestions from the
  user's own lists (a plain `<datalist>`, since Flux's combobox is a Pro component); a
  new name is added to the list when the bet is saved. Teams and tags are added as chips
  ("Add" or Enter; a name still in the box when saving is added too). The mockup has no
  event field, but `event_name` is required, so the form has an "Event" field that fills
  in from the teams ("Arsenal v Chelsea") until the user edits it; a bet without teams
  (e.g. an outright) needs it typed. The sport is a field in the selection card.
  **Changed in 8.3:** each selection reads sport (beside its heading), teams, then Pick
  and Odds. While the event name is the one made from the teams, it is a line
  ("Arsenal v Chelsea · edit") instead of a field; "edit", a name that differs from the
  teams, or no teams at all show the Event field.
  **Changed in 6.14 (assumed):** Competition and team are a combobox (`<x-combobox>`,
  built on the 3.2 dropdown) instead of a datalist: while typing, the form fetches up to
  20 of the user's names in the selection's sport (none while the sport is new) that
  contain the typed text, ignoring case: names starting with it first, then names with
  a word starting with it, then the rest, each group alphabetical
  (`ListName::matching()`). "Create ‘…’" is the last option unless a suggestion matches
  the typed name exactly. Picking a team adds its chip; Enter adds the highlighted
  option, else the typed name. Sport, market, tipster and tag keep their datalists
  (short lists).
- **Bet form defaults (assumed in 2.6).** A new bet starts at the bookmaker and sport of
  the user's latest bet (else the first active bookmaker alphabetically, and no sport),
  placed now. **Answered in 6.2:** users have a time zone (Settings → Currency and time
  zone), and Placed and Starts are entered and shown in it ("now" is the user's local
  now); they are stored as UTC instants. **Changed in 8.3:** a new bet is placed at the
  moment it is saved (to the second), not when the form was opened; the New bet form
  has no Placed field.
- **Limits on entry (assumed in 2.6).** Stakes go up to 999,999,999.99 and odds up to
  9,999,999.999 with at most three decimals (the column's precision), so payouts always
  fit in an integer. Saving a bet goes to the bets list (a placeholder until 2.8) with a
  "Bet saved" message.
- **Accumulators in the bet form (assumed in 2.7).** Switching to Accumulator adds a
  second selection (in the sport of the first); switching back to Single keeps only the
  first selection, after a confirmation. An accumulator keeps at least two selections
  (Remove appears from three on) and has at most 20. Its total odds may not exceed
  9,999,999.999, the limit for a single selection, so payouts still fit in an integer.
- **Editing bets (assumed in 2.7).** Every bet, open or settled, is edited with the same
  form at `/bets/{id}/edit` (linked from the bets list and bet detail pages once they
  exist, 2.8/2.11); saving goes to the bet detail page (the bets list until 2.11) with
  "Bet updated". The form doesn't change results (until 3.4, see "Settling from the
  edit form"): each kept selection keeps its result, a removed selection takes its
  result with it, and an added selection is pending. When the stake, the free bet flag or the selections' odds or results change, the bet is settled again by the settlement
  rules: it can go from settled to open (e.g. a pending selection was added) or from open
  to settled (e.g. the last pending selection was removed; `settled_at` is then the time
  of the edit), a bet that stays settled keeps its `settled_at`, and a manual payout is
  replaced by the calculated one (the form warns about this). Other edits (notes, tags,
  dates, bookmaker, rate, …) leave the settlement, including a manual payout, alone. A
  bet's own bookmaker stays selectable after it is deactivated, marked "(inactive)".
- **Bets list (assumed in 2.8).** The bookmaker filter lists every bookmaker, inactive
  ones included; the sport filter shows a bet when any of its selections is in that
  sport. "Open · n" counts the open bets that pass the filters (and, since 6.3, the
  search). Each tab has its own
  orders, the first being its default: Open — starts soonest (the next pending
  selection's start; bets without a start time last), newest, oldest placed; Settled —
  recently settled, newest, oldest placed; All — newest, oldest placed. Changing tab
  goes back to that tab's default order. 20 bets per page. A card shows the event's start
  for a single (or "placed …" when it has none) and "placed …" for an accumulator, in
  the user's time zone, comparing local days (6.2) ("today 18:30", "Sat 11:05" for the next six days (8.13), else
  "14 Oct 18:30"). Total odds show all four stored decimals ("@ 5.4054"), not the
  mockup's rounded "5.41". A settled card leads with its profit and a result chip (8.7, see "Settled cards and list
  totals (8.7)"); the banner with payout, profit and Undo shows only right after settling. A card opens the bet
  detail page (the edit form until 2.11).
- **Settle service (assumed in 2.9).** Results are set one selection at a time
  (`App\Domain\Bets\SettleBet`), and "Clear result" clears every selection's result,
  making the bet open again. A bet that becomes settled is settled at the time of the
  change (or on the earlier date and time the user gives then, 6.18); one that stays
  settled keeps its settlement date, so an accumulator settled
  as lost by one leg keeps that date when its other legs get results later. Setting the
  result a selection already has is no change and keeps a manual payout. A manual
  payout can only be entered on a settled bet and can't be negative (the bet detail
  form, 2.11, sets an upper limit); it can be discarded to go back to the calculated
  payout.
- **Inline settling (assumed in 2.10).** Open bets in the bets list (Open and All tabs)
  have result buttons for one pending selection at a time: a single's ("How did it
  go?"), or an accumulator's pending selection that starts soonest (those without a
  start time last, then in entry order), "How did <pick> go?" (8.13). Settled bets have no buttons, not even an accumulator lost by one
  leg with others still pending; their remaining results are set on the bet detail page
  (2.11). The latest result set on each card can be undone: a settled bet's banner has
  Undo ("Settled: Won" for a single, "Final leg won · bet settled" or "Leg lost · bet
  settled" for an accumulator), and a result that leaves an accumulator open shows as
  "Over 2.5 goals: Won" with Undo. Undo makes that selection pending again. Bets keep
  their place on the page while results are set or undone (a settled bet stays on the
  Open tab, and the "starts soonest" order doesn't move a card), until the tab, a
  filter, the order or the page changes; Undo is offered only until then. A result
  changed elsewhere in the meantime is neither overwritten nor undone.
- **Bet detail page (assumed in 2.11).** `/bets/{id}`. Every selection has result buttons
  (also on a settled bet, so an accumulator lost by one leg can get its other results)
  and, once it has a result, a "Clear result" button that makes that selection pending
  again. The result card's badge is the result chip of a settled bet (8.11, see "Result
  states on the bet page (8.11)") or "Open"; the mockup shows no open bet,
  so an open bet shows what it pays if every pending selection wins (results already set
  count). Profit is also shown in the base currency (with the bet's own rate) when the
  bet is in another currency. CLV is shown per selection with closing odds ("Beat /
  Missed / Matched the close", one decimal), and for an accumulator also as a "CLV" fact
  when every selection has closing odds. The amount actually paid can be 0 up to
  999,999,999,999.99 (two decimals, decimal comma accepted), also more than the
  calculated payout (boosts). While the payout was entered by hand, every result change
  asks for confirmation first. Deleting asks for confirmation and goes to the bets list
  with "Bet deleted.". The edit form's close button and saving now go back to the bet
  detail page (not the bets list, as in 2.7). The Bets tab stays highlighted on the
  detail and edit pages.
- **Statistics service (assumed in 2.12).** `App\Domain\Statistics`: `StatisticsQuery`
  loads the user's filtered bets, `StatisticsCalculator` does the sums. Each filter takes
  one value (one bookmaker, one sport, …); dates are whole days in the user's time zone
  (6.2; from local midnight to local midnight, so 23 or 25 hours on daylight-saving
  days), both included. Stake and profit are each converted to the base currency with the
  bet's rate and rounded per bet; profit is the stored one, so a manual payout counts.
  **Open stake** counts open cash bets only (a free bet's stake isn't at risk, as for
  turnover), while the open bet count includes free bets. **Average odds** cover every
  settled bet, free bets included. **CLV** and "beat the close" cover settled bets only
  (as in the mockup: "47 settled bets have no closing odds"); a bet beats the close when
  its CLV is above 0, so matching it doesn't count. A cash bet whose payout was
  entered by hand as exactly its stake (profit 0) is neither a win nor a loss in the
  strike rate, and so is a free bet that won but was paid 0 by hand. **Breakdowns:** a bet with several
  tags counts under each tag, like an accumulator under each sport; bets without a value
  (no tipster, tags, competition, market or teams) form a "none" row, always last; the
  other rows come by number of settled bets, most first, then by name, and a value with
  only open bets still gets a row. **Odds bands** run up to and including their upper
  bound at the stored four decimals: 1.5000 is in 1.01–1.50, 1.5050 in 1.51–2.00.
  **Profit over time** counts profit on the event date (`event_at`, since 6.1) as a local day in the user's zone (6.2), by day for ranges up to 31
  days, by week (from Monday) up to 182 days, else by month, with a point for every
  period, empty ones included, from the start of the range (or the first settled bet,
  for "All time") to its end (or the last settled bet).
- **Statistics page (assumed in 2.13).** `/statistics` opens on the last 90 days (as in
  the mockup). "30 days" and "90 days" are today (the user's today, 6.2) and the 29 or 89 days before, "This
  month" and "This year" run from the 1st of the month or 1 January to today, "Last
  month" and "Last year" are the whole calendar month or year before (6.16), and
  "Custom…" shows From and To dates, starting
  from the range shown until then; either can be left empty (no limit), and dates
  entered the wrong way round are read the right way round. The range, filters, free
  bets toggle and breakdown dimension are kept in the URL. Each filter is a dropdown with
  one value (as in the service); competitions and teams are grouped by sport, since
  names repeat across sports. Breakdown amounts are shown without the currency symbol
  (the heading names the base currency); KPI tiles and the Risk panel show it (8.6a).
  Ratios with one decimal,
  "Beat the close" as a whole percentage, and "—" where there is nothing to divide by.
  The breakdown has tabs for sport, bookmaker, tipster and bet type, and "More" for
  competition, team, market, pick (9.1), tag, month and weekday (6.8). Its "Bets" column counts
  settled bets, with "+n open" below when the row has open bets. The note under the
  table explains that accumulators count under every value (sport, competition, team,
  market, pick), that a bet counts under each of its tags, or (month, weekday) that bets count
  on their event date. Odds-range bars are full width at ±25 % ROI, as in the
  mockup. A user without bets sees "No statistics yet" with a New bet button; a range or
  filters that match no bets say so (with Clear filters).
  **Changed in 8.9:** the range is one dropdown button ("90 days ▾") listing Today, 30
  days, 90 days, This month, Last month, This year, Last year, All time and Custom….
  "Today" is the user's today in their time zone (`range=today`). The chosen range's dates
  show under the button ("31 Aug – 28 Nov 2026 · settled bets count on the date of their
  event"), with From and To below it for Custom. The filters and "Include free bets" are
  in the bets list's Filters sheet; the ones in use show as the same removable chips
  ("No free bets" when free bets are off), with Clear filters. The URL keeps the same
  parameters as before. The chart comes straight after the KPI tiles (3 × 2, 2 columns
  on phones), then the breakdown, odds ranges and CLV, and Risk last. Sortable breakdown
  headers show a muted ↕ until sorted.
- **Profit-over-time chart (assumed in 2.14).** Plain SVG, no chart library. The line
  starts at 0 before the first period and has one point per period at its cumulative
  profit, with the area between the line and 0 shaded. The value axis always includes 0
  and has about four round steps (1, 2 or 5 whole units, then 10, 20, 25 or 50 times a
  power of ten), labelled in whole units without the symbol. Up to five periods spread
  from the first to the last are labelled under their points ("13 Oct" by day or week,
  the Monday for a week; "Oct 2026" by month), three on phones. Without settled bets in
  the range the card says the chart shows once bets are settled. The chart has a text
  description for screen readers (periods and the final cumulative profit). Since 6.16,
  hovering, tapping or dragging across the chart marks the nearest period's point with a
  dot and a small label with its date in full ("19 Oct 2026", "Week of 19 Oct 2026",
  "October 2026") and its cumulative profit with the symbol; the label opens away from the
  nearest edges. Moving the mouse off the chart, or tapping outside it, hides it. The same
  values are in a visually hidden table (one row per period) for screen readers.
- **Home overview (assumed in 2.15).** The home page stays at `/dashboard`, where logging
  in leads. The month selector lists every month from the user's first bet (by placed
  or event date) to the current one, newest first; the month is kept in the URL, and an
  unknown or future month shows the current one. The profit card, its ROI badge and the
  strike rate, average odds and closing line tiles cover the settled bets **whose event
  date is in that month** (since 6.1; free bets included, in the base currency as on the statistics page; the
  current month up to today). Months and days are the user's, in their time zone (6.2),
  and so are the month selector's months. "Open stake" and the open bets preview always show the bets
  open **now**, whichever month is chosen (the mockup's "3 bets pending" and "Open bets ·
  3" agree). The sparkline is the month's cumulative profit by day, drawn like the
  statistics chart without axes, and is left out when nothing was settled that month.
  Numbers are formatted as on the statistics page, so the mockup's "55%" shows as
  "55.0%", and ROI keeps its sign ("ROI +6.2%"). The preview lists the three open bets
  that start soonest (the bets list's Open order), each opening its bet detail page;
  "Settle →", and "All n open bets" when there are more than three, go to the bets list.
  An accumulator's line says "2 of 3 won" while every result so far is a win, else
  "2 of 3 settled", and has no count before its first result; a free bet says "free
  bet". A user without bets sees "No bets yet" with a New bet button.
- **Dates and times in the bet form (assumed in 3.3).** "Placed" and "Starts" are a
  date input plus a 24-hour time typed as text (`HH:MM`), since a browser time input
  shows AM/PM in some locales. The date picker still shows the browser's date format
  (e.g. mm/dd/yyyy in English (US)); only the time is forced to 24 hours. Phone number
  pads often have no colon, so the time also accepts a point or comma ("18.30") or no
  separator ("1830", "905" = 09:05) and is written back as "18:30". A start needs both a
  date and a time, or neither: a date-only start would have to invent a time.
  **Changed in 8.3:** only the Edit form (and the import preview) has Placed; a new bet
  is placed when it is saved (see the 8.3 open question). A time field fills in its own
  colon as you type ("18" → "18:", "9" → "09:"), with a numeric keypad
  (`inputmode="numeric"`); the server still accepts "18.30", "1830" and "18:30". A
  selection without a start shows "+ Start time", which opens Starts at today's date
  (in the user's time zone) with the time to type.
  **Changed in 8.15a:** the date is no longer `type="date"`. It is text in the user's
  date format (Settings → Preferences: dd/mm/yyyy, the default, yyyy-mm-dd or
  mm/dd/yyyy), with a numeric keypad. The separators fill themselves in as you type
  ("19" → "19/", "4" → "04/"), and a calendar button opens the browser's own picker
  (`showPicker()`), whose date is written back in the same format. The server accepts
  one-digit days and months ("1/2/2026"), "/", "-" or "." as separators, or none
  ("19122026"), and writes a valid date back in full ("01/02/2026"). Dates that don't
  exist (31/02) are refused with "Enter a real date, like <today>". `App\Domain\DateFormat`
  parses and formats; stored values don't change.
  **Changed in 8.15b:** the same text field is used for the bets list and Statistics
  From/To, and for the bankroll transaction and transfer date. The date is typed in the
  user's format and kept in the field as typed. On the two filters a date that is
  complete moves the filter when you leave the field or press Enter (or pick it in the
  calendar), a half-typed one changes nothing and shows "Enter a real date, like
  <today>", and an empty field means no limit. Their URLs (`from=2026-10-05`) and the
  8.14 remembered filters stay ISO, and the field shows the URL's date in the user's
  format; an edited URL that isn't a real date is ignored and shows an empty field. On
  the bankroll forms the date can't be after today (the calendar stops there too). The
  written-out dates ("14 Oct 18:30", "5 Oct 2026 – 10 Oct 2026"), the CSV export and the
  API are not numeric dates and stay as they are; no page showed a numeric date apart
  from the fields.
- **"More details" in the bet form (assumed in 3.3).** Each selection has its own toggle
  for competition, market and closing odds, at the bottom of its card (a "More details"
  link beside "+ Start time" since 8.3), and the bet's
  toggle (tipster, exchange rate, tags, notes) only opens the bet's details below it.
  Editing a bet opens a selection's details when it has any of them, and the bet's
  details when it has a tipster, tags or notes. A failed field opens the details that
  hold it.
- **Settling from the edit form (assumed in 3.4).** Every selection in the edit form,
  added ones included, has the detail page's result buttons and, once it has a result,
  "Clear result". A result chosen in the form is saved with the rest of the form, not
  on the click, so Cancel (the close button) leaves the bet as it was. Saving settles
  the bet through the settle service like the other changes in "Editing bets": a bet
  that becomes settled is settled at the time of saving, one that stays settled keeps
  its settlement date (which the form shows, and lets the user change, since 6.18), and
  choosing the result a selection already has is no change and
  keeps a manual payout. While the payout was entered by hand, the form's warning lists
  results among the changes that replace it; there is no extra confirmation, as for the
  form's other changes. The payout preview follows the chosen results: "Payout" once
  they settle the bet, "Payout if every open selection wins" while some are set, else
  "Payout if it wins". The New bet form has no result buttons.
- **Sportmarket import (owner, before 4.1).** One bet per Sportmarket order, built from
  the order's non-failed rows. Orders that aren't fully settled are skipped and picked up
  by a later import, so the import never has to update a bet it created. The owner's
  export had no open orders, so the status Sportmarket uses for them is unknown; any
  status other than `settled`, `void` or `failed` counts as not settled.
- **Sportmarket import details (assumed before 4.1).** The game's kick-off time isn't in
  the export, so `event_starts_at` stays empty and `settled_at` is the game date at
  23:59 in the user's time zone (23:59 UTC until 6.2; bets imported before 6.2 keep it).
  Statistics count an imported bet on that same instant (its `event_at`, 6.1). In-play bets get an "In-play" tag. The market names for Sportmarket's codes
  are listed in "Import from Sportmarket".
- **Sportmarket import mapping (assumed in 4.1a).** `App\Domain\Import\Sportmarket`
  reads the export and maps each order; nothing is saved (that's 4.1b). The fill with
  the largest stake (the first of them on a tie) gives the bet its pick, and also its
  market, competition, sport and teams, since fills of one order can be on different
  markets (`ou` and `ahou` in order 2384015187). `placed_at`, the In-play tag and the
  currency check only look at fills that didn't fail. The notes list the bookies by
  number of fills, then by stake, most first ("mbook ×4, molly, fair"); a single fill
  says "1 fill: pin88". When the reported payout is exactly as near to two results, the
  first of won, lost, void, half-won, half-lost is taken (none is in the owner's
  export). A file that isn't an orders export (missing columns, a row with the wrong
  number of columns or without an Order Id) is refused as a whole; an order in another
  currency, or with a value that can't be read (an amount, price or date), is an error
  for that order only, naming the line, and the other orders are still imported. A
  missing Market or Competition leaves it empty; a missing Home or Away uses the other
  team as the event; no teams, Sport or Bet Type is an error.
- **Sportmarket import page (assumed in 4.1b).** Settings → Import (`/settings/import`)
  offers the user's active bookmakers (the one named "Sportmarket", ignoring case, is
  pre-selected, else the first by name); without one it points to the Accounts page.
  The upload must be a `.csv` file of at most 10 MB. "Preview" lists errors first, then
  the bets to import (event, pick @ odds, placed, stake, result and profit, "payout as
  reported" when it is kept as a manual payout), then skipped orders, each with its
  reason. Changing the bookmaker or file leaves the preview. "Import n bets" reads the
  file again (so an order imported in the meantime is skipped, not duplicated), saves
  every bet in one transaction, and goes to the Settled tab of the bets list with
  "Imported n bets."; orders with errors are left out. A file with nothing to import
  (everything skipped or an error, e.g. a file in another currency than the bookmaker)
  has no Import button. Imported bets get the bookmaker's current rate, as in the bet
  form. Since 6.15 a whole import can be undone from the bets list (see "Undoing an
  import" above).
- **Losses larger than the stake (owner, in 4.1b).** Some orders in the owner's export
  report a P&L below −stake. Until the owner knows why, they are imported as lost with
  payout 0 (profit −stake) instead of being refused, and the reported P&L is kept in the
  notes. Owner: what causes these, and should the extra loss count in the profit?
- **From the November 2026 review (owner).** Questions behind the Phase 6 tasks in
  `docs/roadmap.md`; each task builds its stated default until these are answered.
  - *Which date statistics use (6.1).* **Resolved and built in 6.1.** Owner: statistics
    follow the event date, not the settlement date, and an accumulator counts on its last
    leg's start (confirmed). Built as `bets.event_at` (see the bets table): a bet without
    start times counts on its placed date; open bets are still filtered by placed date;
    the "Recently settled" sort keeps the settlement date (the Bankroll page shows
    all-time balances only, so no date moves it; its chart is under "Charts"); the API and the CSV export are
    unchanged. Assumed in 6.1: an imported Sportmarket bet keeps its
    game date as its event date when it is edited, un-settled or settled again, because
    the export has no start time and `settled_at` changes when it is settled again (or
    when the user corrects it, 6.18); it
    only moves if the user gives a selection a start time (then the latest start
    counts). If an edit moves its placed date past the game date, the event date is
    the placed date for as long as it is the later of the two.
  - *Existing times after a time zone setting (6.2).* Bets entered by hand so far were
    typed as local time but stored as UTC, so they are one or two hours off once a time
    zone is set. Shift them once, or leave them? Default: leave them (built in 6.2:
    nothing is shifted, so they now show one or two hours later than typed).
  - *Per-user time zone (assumed in 6.2).*
    - *Settings page.* The time zone sits on the base currency's page, renamed
      "Currency and time zone" (same route, `settings.currency`), with its own form and
      Save button; it stays editable after the base currency is locked by bets. The
      dropdown lists every zone PHP knows (~420), shown with spaces for underscores.
      Since 8.2 it is a section of Settings → Preferences (`settings.preferences`).
    - *New accounts.* Registration took the zone from the browser until it was removed
      in 6.12; `user:create` takes it as `--timezone` (default UTC) and refuses an
      unknown one.
    - *Legacy zone names.* Validation uses `timezone:all`, not `all_with_bc`, so the list
      and the rule agree exactly and only current names are stored. A legacy name (e.g.
      `Europe/Kiev` for `Europe/Kyiv`) is refused; the user picks the current one.
    - *Daylight saving.* A typed time that doesn't exist (the spring-forward gap, e.g.
      02:30 on 29 March in Copenhagen) moves forward by the gap (03:30). A typed time that
      happens twice (the autumn fold, 02:30 on 25 October) is the first of the two, still
      in summer time. So a bet placed in the second 02:30–03:00 shows as 02:30 and moves
      an hour earlier if its edit form is saved; the hour is rare enough to accept.
    - *Not converted.* The bankroll's `occurred_on`, statistics dates and profit-over-time
      periods are calendar dates and are not moved; they mean a day in the user's zone.
      The CSV export and its file name stay UTC; `settled_at` is still stamped as an
      instant when a result is set.
  - *Registration (6.12).* **Answered by the owner:** keep the app private. The
    registration page and the login page's "Sign up" link are gone; accounts are
    created with `php artisan user:create`.
  - *Email verification in a private app (assumed in 6.12).* It stays off (`User`
    doesn't implement `MustVerifyEmail`): the owner vouches for each address, and
    `user:create` marks it verified so turning verification on later locks nobody out.
    The `verified` middleware stays on the app and API routes; it does nothing while
    verification is off.
  - *Deleted bets (6.11).* Built with the default: a deleted bet can be restored for 30
    days. Say if another period suits better (`Bet::DAYS_KEPT_DELETED`).
  - *Exchange and lay bets.* Do you place lay bets? Sportmarket picks like "AGAINST
    Under 2.0" are stored as ordinary bets and the export's `Exchange Role` is ignored.
    Real lay bets (liability, commission) are not planned.
  - *Duplicate a bet and "Save and add another" (assumed in 6.4).*
    - *Duplicate.* "Duplicate bet" on the bet page opens the New bet form as a copy:
      every field, including the bet's own exchange rate (not the bookmaker's current
      one) and the selections' start times, except placed (the time of saving since
      8.3), results and closing odds. If the bookmaker has been deactivated since, the
      copy starts at the first active bookmaker and its rate. A copy is always open,
      never imported.
    - *Save and add another.* Keeps the bookmaker and its rate, tipster, tags and each
      selection's sport and competition. **Changed in 8.3:** the placed date and time
      are no longer kept; each bet is placed when it is saved. An accumulator stays an
      accumulator with the same number of
      selections. Everything else is cleared, including market, teams, start, free bet,
      notes, probability and bet value. Only the New bet form has the button.
  - *Risk figures (assumed in 6.5).* Average stake is over **settled** cash bets, like
    turnover (open stakes are already the "Open" tile). Drawdowns are amounts in the
    base currency, not percentages of a peak (a peak can be 0 or negative). Drawdowns and
    streaks run over the bets in the chosen range and filters only, as everything else
    on the page does, so "All time" gives the lifetime figures. The panel has eight
    tiles: max and current drawdown, longest winning and losing streak, current streak,
    biggest win and loss (each with a "View bet" link and its event date) and average
    stake. While no bet in the range is settled it shows a line instead.
  - *Break-even strike rate (assumed in 6.6).* It covers exactly the bets the strike
    rate counts, so a lost free bet is in it at its odds, although a free bet (stake not
    returned) needs no strike rate to break even; exclude free bets with the toggle for
    the cash-bet figure. On the statistics page it replaces the strike-rate tile's
    "pushes excluded" line ("needs 51.3% to break even"; that line comes back while no
    bet is a win or a loss), is a "Break-even" column in the breakdown table and a
    "needs …" line under each odds range's strike rate. The median odds fit the
    average-odds tile as its second line ("median 2.05"), in place of "settled bets".
    Home's tiles are unchanged.
  - *Deleted bets (assumed in 6.11).*
    - *List entries.* The task says deleted bets drop out of the Lists "in use" checks,
      but they still reference their entries (foreign keys without cascade). Deleting
      an entry therefore deletes the deleted bets that use it for good, with a warning
      in the confirmation, rather than leaving a bet that can't be restored whole.
    - *Currencies.* Deleted bets keep the bookmaker and base currencies locked, since
      a restored bet's amounts and exchange rate are in them.
    - *Delete all for good.* Not in the task; added because undoing a large import
      (6.15) and importing the file again would otherwise mean deleting hundreds of
      bets for good one at a time. For the same reason the page is paginated.
    - *Pruning.* Daily, at midnight UTC; a bet is pruned once it has been deleted for
      30 days, so "can be restored until" shows the day 30 days after deleting.
  - *Sortable breakdown; month and weekday (assumed in 6.8).*
    - *Which date.* The task says "settlement month", but since 6.1 statistics count a
      bet on its event date, so month and weekday are of `event_at` (as profit over
      time and the date range are). Open bets count under their expected event date,
      so a future month can have a row with only "+n open".
    - *Where.* Month and Weekday are under "More" (after Tag); the four main tabs are
      unchanged. Only months and weekdays with bets have rows, like other dimensions.
    - *Sorting.* Six columns sort (the task's list); Break-even does not. A first click
      sorts highest first, the second lowest first, the third returns to the default
      order. The sort stays when the dimension changes. Sorted, the "none" row (No
      tipster, …) is ranked with the other rows rather than kept last, since it is a
      real set of bets worth comparing. Ties go by name (months: newest first;
      weekdays: Monday first) in both directions, as the task asks for a label
      tie-breaker; for months and weekdays the label order would be alphabetical,
      so the calendar order is used instead.
    - *Weekday links.* The bets list has no weekday filter, and a weekday in the user's
      time zone can't be filtered the same way on SQLite and Postgres, so weekday rows
      are not linked. A month links with its days in the page's range as `from`/`to`.
  - *Roadmap order.* 4.5 (merging list entries) is suggested ahead of 4.4 (cash out),
    since the import creates differently spelled entries; 4.7 (automatic exchange
    rates) is suggested last. 4.8 (each-way and system bets) was dropped in December
    2026. **Answered by the owner (December 2026):** keep 4.7, with daily ECB rates, a
    per-account opt-out, the last rate kept on failure, and today's rate on backdated
    bets. The rounding to 8 decimals and showing the last update date are assumptions
    the owner wasn't asked about.
  - **Exchange rate date (assumed in 4.7).** The date shown on an account is the ECB's
    date for the rates, not the day the app fetched them, and it is cleared once the rate
    is no longer that one (typed by hand, currency or base currency changed).
  - **Exchange rate run (assumed in 4.7).** The update runs at 17:00 Central European
    Time, after the ECB publishes around 16:00, and includes inactive accounts, whose
    balances are still shown in the base currency. Ticking the box or saving an account
    fetches nothing; the next run sets the rate.
- **From the December 2026 owner requests (owner).** Questions behind the tasks added to
  `docs/roadmap.md` in December 2026 (4.10–4.12, Phase 8 and Phase 9). Each task builds
  its stated default until the owner answers.
  - *Account types (4.10).* **Answered by the owner:** every account has a "Counts in
    total balance" checkbox, whatever its type, because some wallets should count and
    some virtual accounts shouldn't. It starts ticked for bookmakers and wallets and
    unticked for virtual accounts. A transfer between a counted and an uncounted account
    changes the total by the amount moved.
  - *Placed time on a new bet (8.3).* **Answered by the owner:** the placed time is the
    moment the bet is submitted. The New bet form holds no placed time, so a form left
    open before saving still gets the time of saving. Each bet saved with "Save and add
    another" gets its own time and keeps nothing from the previous bet (this changes
    6.4). A bet placed earlier is corrected through Edit.
    - *Read in 8.3 (assumed):* "keeps nothing" is about the placed time, so the 6.4 rule
      for the other fields stands (bookmaker, tipster, tags, and each selection's sport
      and competition are kept). A new bet's `placed_at` keeps its seconds; editing a
      bet keeps the saved instant while Placed still shows its minute, so saving other
      changes doesn't round it.
  - *Shorter bet form (assumed in 8.3).* To get pick, odds and stake on a 375 × 812
    screen, Starts is behind "+ Start time" (opened at today's date) unless the
    selection has a start, the "Teams / participants" label is read by screen readers
    only (the chips and placeholder show it), and the selection's details toggle is a
    "More details" link. The sport sits beside the selection's heading, as in the
    mockup. Measured with teams entered: a single's stake ends at 678 px (save bar at
    747 px); a 2-leg accumulator page is 1,452 px instead of 2,223 (−35 %), or 1,479
    px instead of 2,135 without teams (−31 %).
  - *Remembered filters (8.14).* **Answered by the owner:** per device, not per user.
    Kept in the session, so until logout on that device.
  - *Remembered filters: what Clear clears (assumed in 8.14).* "Clear filters" keeps its
    old scope: on Statistics it clears the filters but keeps the range, free bets and
    breakdown; on the bets list it keeps the search (Clear search and filters clears
    both), and the tab and order stay. What is left on the page is what stays remembered.
  - *Remembered filters: Home's open-bets links (assumed in 8.14).* "Settle →" and "All N
    open bets" open the plain Open tab (and so replace the remembered list), since they
    promise every open bet.
  - *One money format (assumed in 8.6a).* Every amount is written by `Money::format()`
    (the sign, the symbol where the currency puts it, "−" not "-"); `App\Domain\Amount`
    and the `<x-money>` component add the colour of a signed amount and "≈ base". Only profit and
    loss are signed and coloured; stakes, payouts and balances are not. "≈ base" follows
    an amount in another currency than the base currency, converted with the bet's own
    rate (as statistics do): on Home's open bets and the bets list (stake, and the profit
    of a settled bet). The Statistics breakdown table and the chart's axis keep amounts
    without the symbol, since the page names the base currency once and the columns are
    narrow; the KPI and Risk tiles show it, and the KPI tiles no longer repeat "€" below.
  - *One money format, the other pages (assumed in 8.6b).* An amount that stands on its
    own (the bet page's profit and payout, the settle preview, Bankroll's balance, tiles
    and transaction rows, the import preview and Deleted bets) is an `Amount` shown with
    `<x-money>`, so a profit is green and a loss red. An amount inside a sentence ("Payout
    €390.00 · profit +€190.00", "Deposited …", the partial cash-out rows) uses the same
    text without the colour. Accounts shows no amounts. The bankroll transaction's Amount
    field names the chosen account's currency as a suffix and follows the Account select
    (now live) as it changes.
  - *Date format (8.15).* Default: dd/mm/yyyy for every user, changeable in Settings.
    Should new users get a default from their browser's language instead?
  - *Typed dates (assumed in 8.15a).* Years have four digits ("19/12/26" is refused
    rather than guessed). An ISO date ("2026-12-19") is accepted whatever the format,
    since a four-digit year first can't be misread, so a pasted ISO date works. The
    setting shows each format with today's date as an example. The format is stored as
    its pattern ("dd/mm/yyyy"), which is also the field's placeholder.
  - *Date filters apply when the field is left (assumed in 8.15b).* The bets list and
    Statistics From/To update on blur, Enter or a calendar pick rather than on every
    keystroke, so a half-typed date doesn't flash a wrong result. A half-typed date
    keeps the old filter and shows the error. Numeric dates shown on pages: none were
    found besides the fields, so nothing else changed.
  - *Picks (9.1).* **Answered by the owner:** the breakdown goes by the pick exactly as
    written. "Arsenal" (as the home team) and "Home" are different bets, and grouping
    picks sensibly is up to the user. Only leading and trailing spaces are ignored; case
    and "2,5" vs "2.5" are not.
  - *Pick filter (assumed in 9.1).* Only the bets list has it, as the task asks; Statistics
    can break down by pick but not filter by one. It is remembered with the list's other
    filters (8.14), and the totals line (8.7) follows it. A pick no bet has any more is
    kept, shows an empty list and can be removed with its chip. Characters other than
    spaces (a pasted non-breaking space, say) are part of the pick.
  - *Another user's bet (8.12).* **Answered by the owner:** 404, so the page doesn't
    confirm that the record exists.
  - *Statistics range picker (assumed in 8.9).* The button names the range ("90 days",
    "Custom" without the ellipsis). The dates under it are short, with the year once as in
    the Risk panel ("31 Aug – 28 Nov 2026", one date for Today); a range without limits
    (All time, or Custom with both dates empty) shows "All dates", and Custom with one
    date "From …" or "Until …".
    The demo data gets no bet for today, so Today on the demo account is usually empty.
  - *Statistics filters sheet (assumed in 8.9).* "Include free bets" is a checkbox at the
    bottom of the sheet and shows as a "No free bets" chip when off. "Clear filters" (in
    the sheet, beside the chips and in the empty state) now also turns free bets back on;
    the date range is not a filter and stays. The sheet's button says "Show N bets",
    counting every bet that matches, open ones included, as on the bets list.
  - *Statistics order (assumed in 8.9).* KPI tiles, chart, breakdown, odds ranges and
    CLV, then Risk last (the review's first fix for F3). KPI tiles: 2 columns on phones,
    3 × 2 from tablet width up.
- **API (assumed when the API was added).** The owner asked for an authenticated API that
  creates a bet with every field of the New bet form. Assumed:
  - *Tokens.* Personal access tokens from Settings, without expiry or per-token
    abilities: every token can do everything the API offers. Add abilities (e.g.
    read-only) when the API grows beyond creating bets.
  - *Results.* A bet created through the API is open, like on the form, which only
    offers results when editing. Settling through the API would be a separate endpoint.
  - *Time zone.* A date-time without an offset is taken as UTC. Per-user time zones (6.2)
    did not change this: consumers only see `docs/api/openapi.yaml` (v1.2.0), which
    promises UTC, and changing what an existing field means is a breaking change that
    needs a new `/api/vN` (`CLAUDE.md`). Sending an offset gives the exact instant.
    Owner: keep v1 on UTC, or add a `/api/v2` that reads offset-less times in the
    user's zone?
  - *Bookmakers by name.* The API accepts the bookmaker's name as well as its id, since
    the app shows no bookmaker ids. Bookmakers are not created through the API (they need
    a currency and rate).
- **Probability and bet value (first version, assumed when they were added).** The owner
  asked for an optional probability and a bet value calculated from it as
  `odds × probability`, kept simple for now. To decide in a later iteration:
  - *Void, half won and half lost.* One probability treats every outcome other than a
    win as a full loss, which understates the value of lines that can push or end half
    won/lost (Asian handicaps, quarter-goal totals). Using the settlement factors, the
    value would be `P(won) × odds + P(half_won) × (odds + 1) / 2 + P(void) × 1 +
    P(half_lost) × 0.5`. That needs a probability per outcome (or at least
    win / void / lose) instead of one number. Which outcomes should the form ask for, and
    only for markets that can have them?
  - *Accumulators.* The probability is for the whole bet (every leg winning) and the
    value uses the total odds. Should each selection get its own probability instead,
    with the bet's probability their product (and void legs dropping out)?
  - *Free bets.* The stake is not returned, so a free bet's expected return is
    `probability × (odds − 1)`, not `probability × odds`. Free bets use the same formula
    as cash bets for now.
  - *How value is shown.* Assumed: as the expected return in percent (105 % = 5 % edge),
    as asked. The other common form is the edge itself (`odds × probability − 1`,
    shown as +5 %), like CLV. Which reads better?
  - *Both sent through the API.* Assumed: sending both `probability` and `bet_value` is
    rejected (422) rather than silently ignoring one, since the value is calculated from
    the probability.
  - *Statistics.* Probability and bet value are stored and shown on the bet but not used
    in statistics yet (e.g. average bet value, or results by value band like the odds
    bands). Sportmarket imports have neither.
- **CSV export (assumed in 4.2).** See "Export". Assumed:
  - *Comma, BOM, CRLF.* Comma separated with a UTF-8 byte order mark, so Excel on Windows
    shows æøå. Excel set to a Danish locale expects semicolons and may put each row in one
    cell; use Data → From Text/CSV there. A semicolon option could be added later.
  - *UTC dates.* Every date and time is UTC with a `Z`, also after per-user time zones
    (6.2), so the file means the same everywhere and re-imports exactly.
  - *Trailing zeros dropped* from odds, rates and percentages (`1.850` → `1.85`), so the
    text is the same on SQLite and Postgres. The stored precision is never exceeded, so
    nothing is lost.
  - *`yes`/`no` booleans* rather than `1`/`0`, for people reading the file.
  - *`base_currency` column* added to the suggested columns: without it the exchange rate
    can't be interpreted when the file is imported into an account with another base
    currency.
  - *Names joined with ` | `.* Answered by the owner: list names (sports, competitions,
    teams, markets, tipsters, tags) can't contain `|` (`App\Domain\ListName`), so tags and
    teams split unambiguously on import (4.6). The bet form, the Lists page and the API
    refuse it (API contract 1.2.0, kept in v1 by agreement with the owner), and a
    Sportmarket order with `|` in a name is an error. Entries saved before this keep
    their names; renaming one on the Lists page requires removing the `|`.
  - *No email verification needed.* The page and the download are in the `auth` group,
    not `auth` + `verified`, because the delete-account dialog (also only `auth`) links to
    the download and the backup must always work.
  - *No CSV formula escaping.* Cells starting with `=`, `+`, `-` or `@` are not prefixed
    with `'`: the data is the user's own, negative amounts start with `-`, and escaping
    would change the values a 4.6 re-import reads.
  - *`bet_id`* is the database id, only meaningful within one export; a re-import should
    use it to group rows, not to match existing bets (`external_ref` does that for
    imported bets).
- **Import in BetLedger's own format (assumed in 4.6).** See "Import in BetLedger's own
  format". Assumed:
  - *Bets entered by hand are imported again every time.* They have no `external_ref`
    and `bet_id` is only meaningful within one export, so nothing recognises them:
    importing the same file twice adds them twice. The page says so, and the import can
    be undone from the bets list. Only bets imported from Sportmarket are skipped.
    Owner: should BetLedger give every bet a reference that survives an export, so a
    re-import skips them too?
  - *Missing bookmakers are an error, not created.* A bookmaker needs a currency and a
    rate the user should choose; Reset account keeps the bookmakers, so restoring a
    backup finds them. Inactive bookmakers are used too, since the file is history.
  - *Another base currency.* A rate is meaningless in another base currency, so the
    bookmaker's current rate is used, as in the Sportmarket import.
  - *Derived columns are worked out again*, not checked against the file, and the file's
    `bet_value` is ignored when there is a probability (as in the API).
  - *Strict date format.* Only the export's own `2026-11-23T14:05:00Z`; a date
    reformatted by a spreadsheet is an error naming the line.
  - *Sportmarket stays the default* file type, since it is the import the owner runs
    regularly.
- **Bankroll (assumed in 4.3).** See "Bankroll"; the definitions, currency rules and
  scope were decided by the owner. Assumed while building it:
  - *Navigation.* Desktop sidebar after Bookmakers; on phones it is linked from the
    Settings page next to Bookmakers and Lists (as in 2.1), with the Settings tab
    highlighted. The Accounts page links to it.
  - *Cards on desktop too.* Bookmakers are cards in a two-column grid at ≥ 1024 px rather
    than a table, at the full content width (as in 3.5), so one layout serves both.
  - *A transaction keeps its bookmaker.* Editing changes type, amount, date and note; the
    bookmaker is shown read-only. To move one, delete it and add it at the other
    bookmaker. This keeps the currency lock simple (a transaction's currency is always its
    bookmaker's).
  - *Inactive bookmakers*: an inactive bookmaker's card has no "Add deposit/withdrawal"
    buttons; its transactions are still listed with Edit and Delete.
  - *Mixed-currency rows*: a row falls back to the base currency when any of its bets is in
    a currency other than the bookmaker's (also if all its bets are in one other currency).
    Its deposits and withdrawals are each converted with the bookmaker's current rate.
  - *Confirmation* after a change is an inline success callout on the page ("Deposit added
    at Bet365."), as on the bet pages, kept until the next change.
  - *Possible follow-ups (out of scope for 4.3):* transfers between bookmakers as their own
    type; bonuses or adjustments as their own type (for now a deposit with a note);
    transactions in the CSV export (that format is a contract) and in the API.
- **Account types and transfers (assumed in 4.10a).** See "Account types (4.10)" under
  "Bankroll". The owner decided the types, transfers and "Counts in total balance".
  Assumed in the design pass:
  - *`type` column, not a rename.* The API, the CSV export and the bet form only ever name
    bookmakers, so `bookmakers` keeps its name and gains `type` and `counts_in_total`;
    no API version or export column changes. Account names stay unique per user across
    all types, so "Skrill" can't be both a wallet and a bookmaker.
  - *Transfers in their own table* rather than two linked transactions (reasons in the
    section). Neither the CSV export nor the API includes transfers, as for transactions.
  - *"Counts in total" is about the balance only.* A bookmaker left out of the total
    still adds its bets to the total's bet figures, so those keep matching Statistics.
  - *Type locked by bets.* An account with bets (deleted ones included) can't stop being
    a bookmaker; one with only deposits, withdrawals or transfers can change type.
  - *Transfer rules mirror transactions*: new ones only between active accounts, editing
    keeps the accounts, same limits as a stake. Between two currencies both amounts are
    entered and no rate is stored, so the total balance values each side at today's rate.
  - *Demo data* for wallets, virtual accounts and transfers comes with 4.10b, when the
    pages can show them.
- **Accounts and Bankroll pages (assumed in 4.10b).** See "Account types (4.10)" under
  "Bankroll". Assumed:
  - *Only the page is renamed.* The nav, Settings list, page title and route say
    Accounts (`/bookmakers` redirects); the bet form, the imports, the API and the export
    keep "bookmaker", since only bookmakers appear there.
  - *Counts in total when the type changes.* Choosing a type for a new account sets the
    checkbox to that type's default (so tick or untick it after choosing the type);
    changing an existing account's type keeps what the user chose.
  - *No bet figures for wallets and virtual accounts.* Their Bankroll cards show the
    balance and the sums, not the bets, turnover, ROI and profit tiles, which would
    always be zero.
  - *Transfers sit in the account's "Transactions" list* rather than a list of their
    own, mixed with deposits and withdrawals by date (then by when they were recorded),
    so each list adds up to the card's balance. Its empty state says "No deposits,
    withdrawals or transfers yet."
  - *Transfer is offered* on an active account's card when another active account
    exists; the received amount is asked for only when the two currencies differ.
  - *A bets-list link to a wallet or virtual account* (it can't hold bets) matches
    nothing and its chip says "Bookmaker: unknown", as for an id that isn't the user's.
  - *Demo data*: a Skrill wallet funding Unibet and Bet365 (one transfer between two
    currencies) and a "Value strategy" virtual account left out of the total; the other
    demo user has a wallet and a transfer that must never show up.
- **Bets list search and filters (assumed in 6.3).** The list's filters are the
  statistics page's conditions (one query class, `App\Domain\Bets\BetFilterQuery`), so a
  statistics row can link to exactly its bets (6.7). Assumed:
  - *Date range.* "A placed/settled date range" is the statistics rule: settled bets by
    their event date (`event_at`), open bets by the day they were placed, days in the
    user's time zone. There is no choice between placed and settled date; it could be
    added later. Dates entered the wrong way round are swapped, as on statistics.
  - *Which filters.* Bookmaker, sport, competition, market, tipster, tag, bet type and the
    date range, as the task lists. Team and "include free bets" (statistics has both)
    came with 6.7, as URL-only filters for its links.
  - *Layout.* Search field and a "Filters" button on the first row, the tabs on the
    second, then one sideways-scrolling row with the order, the active-filter chips and
    "Clear …". Bookmaker and sport moved from that row into the Filters sheet with the
    others (a flyout from the right on desktop, full width on phones). Filters apply as
    they are chosen; the sheet's button says how many bets match ("Show 12 bets").
  - *Search.* Matches the notes and any selection's event name, pick, team or competition
    containing the text, ignoring case; `%`, `_` and `\` are literal. At most 100
    characters are used. SQLite (local and tests) only folds ASCII letters, so "ø" and
    "Ø" only match each other on Postgres (production).
  - *"n bets".* Shown above the cards only while a search or filter is in use (on the
    Settled and All tabs the totals line of 8.7 takes its place). The empty
    state says what is in use ("No open bets match this search and these filters").
    "Clear filters" in the sheet keeps the search; the button on the page clears both.
  - *Another user's id* in the URL still filters, so no bets match, and its chip reads
    "Tipster: unknown" (the name is never looked up outside the user's own lists).
- **From a statistics row to its bets (assumed in 6.7).** See "From a row to its bets"
  under Statistics. Assumed:
  - *Same dimension filtered twice.* The list filters each dimension by one value. When
    the statistics page already filters a dimension (e.g. sport = Football) and the
    breakdown is by that dimension, a row for another value (Tennis, from accumulators
    that also have a football leg) would need "Football and Tennis", so that row is not
    linked; the row matching the filter is. Multi-value filters could lift this later.
  - *Rows without settled bets* (only open bets, or an empty odds range) are not linked:
    the Settled tab would be empty.
  - *Team, odds range, free bets and (9.1) pick on the list* have no field in the Filters sheet,
    only a chip from a link, as the task asked for the odds range. A team field could be
    added to the sheet later.
- **Reset account (assumed in 6.19).** See "Reset account". The request was "all bets
  will be deleted", so only bets go: bookmakers, list entries and bankroll deposits and
  withdrawals are kept (a user who wants those gone too can delete them on their pages,
  or delete the account). The reset asks for the password, as deleting the account does,
  so a stray click can't wipe the ledger. A "delete everything but the login" option can
  be added later if the owner wants it.
- **Chart values and more date ranges (assumed in 6.16).** See the 2.13 and 2.14 notes.
  Assumed: the label is for pointer and touch only; the chart is not a keyboard stop,
  since keyboard and screen reader users get the hidden table and a focusable chart with
  arrow keys would need its own role and announcements. The label shows the cumulative
  profit only, not the period's own profit, as the task asked. The eight range buttons
  keep the one-row group, which wraps on phones. Owner: should sighted keyboard users
  get a way to read the values (a "Show values" toggle for the table, say)?
- **Bulk actions and undoing an import (assumed in 6.15).** See "Undoing an import"
  under "Import from Sportmarket". Assumed:
  - *Select mode.* A "Select" button in the row with the order and the chips (it reads
    "Done" while selecting). Each card gets a checkbox; its result buttons and Undo are
    hidden meanwhile, so a tap can't settle a bet by mistake. A bar above the cards says
    how many are selected and offers "Select all n", where n is every bet matching the
    tab, search and filters on every page, not only the page shown. Changing the tab,
    search or a filter clears the selection (other bets are shown); changing the order
    keeps it. After an action the list leaves the Select mode and says what was done
    ("16 bets deleted.").
  - *What is counted.* "Tag value added to 3 bets" counts only the bets that changed: a
    bet that already had the tag (or, for Remove, didn't) is left alone. Ids that aren't
    the user's bets are ignored.
  - *Delete is permanent* until 6.11 (soft delete) is built; the confirmation says so
    and names the number of bets.
  - *Tag.* One dialog with a tag picker and both "Remove from n" and "Add to n", rather
    than two actions; only existing tags (new ones are made under Lists or on a bet).
  - *Import filter.* In the Filters sheet only once the user has an import with bets
    left (or the URL names one). The URL parameter is `batch`; the chip reads "Imported
    27 Nov 2026 14:03". When every bet of the filtered import is deleted, the filter is
    cleared, as that import no longer exists.
  - *Older imports.* Bets imported before 6.15 have no batch and are not backfilled
    (nothing recorded which confirm they came from); they can still be found with the
    bookmaker filter and a date range. Owner: is there an older import you want to be
    able to undo as a whole?
- **Statistics fits a phone (assumed in 8.1).** See "Layout" under Statistics → Views.
  Assumed:
  - *Phone or table.* The compact rows show below 768 px (Tailwind `md`), so phones in
    landscape get them too; tablets and desktops get the table, which fits from there.
  - *Opening a row.* A native `<details>` row: no script, and keyboard and screen
    readers know it. An opened row closes when the page redraws it (a new sort, filter
    or dimension). The row's link to its bets is inside the opened part ("View settled
    bets →"), so a tap on the name opens the row rather than leaving the page.
  - *Sort picker.* Picking a column sorts highest first, like a first click on its
    header; Highest first / Lowest first shows once a column is picked, and "Default
    order" returns to the dimension's own order.
  - *Width check.* The test suite has no browser, so `PagesFitAPhoneTest` checks every
    main page's markup for what widened Statistics: a table with `sr-only`, or a fixed
    width over 335 px (375 less the page padding) that neither scrolls nor hides on
    phones. Real widths at 375 px were measured by hand for the PR.
- **Grouped settings (assumed in 8.2).** See "Settings (8.2)" under "Screens and visual
  design". Assumed while building it:
  - *Merged pages.* "Fewer entries" is met by merging: Profile, Password and the danger
    zone are one **Account** page, and Currency and time zone and Appearance one
    **Preferences** page (where the 8.15 date format goes). Each section keeps its own
    form and Save button. Import, Export and Deleted bets stay separate pages under the
    "Your data" heading, so the menu has 6 entries instead of 8. Account, Preferences and
    API tokens are single entries without a heading of their own.
  - *Old addresses.* `/settings/profile` and `/settings/password` redirect to
    `/settings/account` (the password one to its `#password` section), and
    `/settings/currency` and `/settings/appearance` to `/settings/preferences`
    (`#appearance`). The redirects are temporary (302), so a later change isn't cached.
  - *Desktop.* The sidebar's Settings link and the profile menu open Account; `/settings`
    still shows the grouped list as its own page, which desktop users only reach by URL.
    The phone tab bar opens `/settings`.
- **Quick closing odds (assumed in 6.9).** Each selection on the bet detail page has an
  "Add closing odds" link (or "Change closing odds" once it has them) beside "Clear
  result". It opens one field in place of the closing-odds row, with the edit form's
  validation (above 1, up to 3 decimals, decimal comma accepted). Saving goes through
  `RecordBet::setClosingOdds()`, which changes only `closing_odds`: results, payout (a
  manual one included), status and dates stay as they are. Assumed:
  - *Removing.* "Remove closing odds" in the open form, or saving the field empty.
  - *One at a time.* Opening another selection's form closes the first without saving.
  - *Link, not an editable row.* The task allowed making the closing-odds row itself
    tappable; at 375 px the row with "Beat the close +3.7%" and an edit icon doesn't fit
    on one line, so the action is a link like "Clear result" and the row stays as in the
    mockup.
  - *"No closing odds" filter.* In the bets list's Filters sheet ("Closing odds: Missing
    on a selection", `?closing=missing`, chip "No closing odds"). It takes every bet with
    at least one selection without closing odds, open bets included (the Settled tab
    narrows it to what the CLV panel counts). Statistics has no such filter.
- **Cash out (assumed in 4.4a).** See "Cash out". The task asked for full and partial
  cash out; full cash out is built, partial is split off as 4.4b (below). Assumed:
  - *Its own column, not a result.* `bets.cash_out_amount` rather than a new bet status
    or selection result, so every query that counts settled bets keeps working and the
    model leaves room for a partial cash out.
  - *Results still allowed.* A cashed-out bet's selections can still get results (for
    the record and CLV), but they never change its payout. Undoing the cash out is how
    to go back to the results.
  - *Only open bets.* A bet its results already settled can't be cashed out; the user
    clears the result first.
  - *Event date.* **Changed (owner, December 2026).** 4.4a assumed that a cash out doesn't
    move `event_at`, which left a bet cashed out before its last leg out of every range
    ending today until that leg had started. Now a full cash out counts on the earlier of
    the bet's event date and the cash out (`settled_at`), never before the bet was placed;
    undoing it restores the event date, and editing start times or the placed date keeps
    the rule. A partial cash out changes nothing (below). Assumed: a Sportmarket bet
    without start times that was un-settled and cashed out after its game date counts on
    its game date. (Until 6.18 it moved to the cash out once exported and imported again,
    because the export had no game date; it now has `imported_event_at`.)
  - *Strike rate.* By the sign of the profit, as for any bet; a free bet cashed out for 0
    is neither a win nor a loss, like a void one.
  - *Export and import.* The export gets a last column `cash_out_amount` (the column
    contract allows adding at the end), and the import accepts files without it, so
    backups made before 4.4a still import. A `cash_out_amount` together with
    `payout_is_manual` = `yes` is an error.
  - *API.* Unchanged: `POST /api/v1/bets` creates open bets, and its response has no
    cash-out field, so the contract stays at its version.
- **Partial cash out (4.4b, owner, December 2026).** Asked before 4.4b was built; the owner
  answered "go with your picks" on 2026-12-16, so these are the owner's answers (see
  "Partial cash out" under "Cash out"):
  - *Bankroll balance.* "In open bets" shows the stake still on, and the balance adds
    the amounts already taken. It never goes below 0.
  - *Statistics before it settles.* The whole bet counts once, when it settles (by the
    6.1 event-date rule); nothing counts as profit on the partial cash-out date. Turnover
    is the full stake.
  - *Free bets.* A free bet can be partly cashed out, and the free stake still on is
    still not returned, as in 4.4a.
  - *Several partial cash outs.* Each is recorded (amount taken, stake portion and date),
    so undo reverses the last one and the bankroll can be dated.
  - *Input.* The user enters the amount taken and the stake still on, as the bookmaker
    shows them.
- **Partial cash out (assumed in 4.4b).**
  - *Cashing out the rest.* A full cash out after partial ones is allowed ("Cash out the
    rest"); its amount is for the stake still on, and the bet pays it plus the amounts
    taken. While it stands, partial cash outs can't be undone.
  - *Undo, not edit.* A partial cash out can't be edited; the last one is undone and
    entered again. It can be undone after the results settled the bet.
  - *Bet factor.* A partly cashed-out bet keeps the factor of its results (it only
    decides whether a free bet that paid nothing is a loss).
  - *Statistics open stake.* The statistics' open stake counts the stake still on, like
    the bankroll's "In open bets".
  - *Manual payout.* On a partly cashed-out bet settled by its results, "Bookmaker paid a
    different amount?" replaces the whole payout, amounts taken included.
  - *Bets list and API.* Unchanged: the list shows a partly cashed-out bet as open (its
    detail page shows the partial cash outs), and the API, which creates open bets, has
    no partial cash-out field.
- **Keeping the user's place (assumed in 8.4).** See "Keeping the user's place" under
  Screens and visual design. Assumed:
  - *In the URL, not remembered.* The place is a `back` parameter instead of the last list
    URL kept in the session or the referrer, so it works in several tabs, survives a
    reload, and can be tested. The cost is a longer bet URL (it carries the list's
    query).
  - *Only some pages.* Home's upcoming bets still open a bet without a `back`, so Back
    there leads to the bets list.
  - *The chip names the page, not its filters.* "Back to statistics" returns to the
    Statistics page with its range, filters, breakdown and order as they were.
- **Error pages (assumed in 8.12).** See "Error pages (8.12)" under Screens and visual
  design. Assumed:
  - *One message per code, not per record.* The 404 page says "We couldn't find that
    page" for a bet, an account or a mistyped address alike, rather than the review's
    "We couldn't find that bet".
  - *Unknown addresses.* A fallback route (outside `/api`) answers an address that
    matches no page, so the session is read and a signed-in user gets the app layout.
    The cost: a POST to an unknown address answers 405 instead of 404. The API's unknown
    addresses still answer 404 in JSON.
  - *Only 403, 404 and 500.* "Page expired" (419) and "Service unavailable" (503) keep
    the framework's pages.
- **Settled cards and list totals (assumed in 8.7).** See "Settled cards and list totals
  (8.7)" under Screens and visual design. Assumed:
  - *An accumulator's chip.* "Won" when it made a profit, "Void" when every selection was
    void, "Break even" when it paid back exactly its stake (owner, 25 December 2026; neutral
    colour), otherwise "Lost" (a loss, or a free bet that came back with nothing). A single's
    chip is its selection's result; a cashed-out bet's is "Cashed out".
  - *Totals on every Settled and All view,* not only while a search or filter is in use:
    with none, they are the all-time totals.
  - *All counts only settled bets in the figures.* Open bets add nothing to turnover,
    profit or ROI (as on Statistics), so the count says how many of the bets are settled.
  - *Just settled keeps the stake as the headline.* While the large block with Undo
    shows, the card's main number stays the stake, so the card doesn't change twice.
- **Consistent validation, bet form first (assumed in 8.10a).** See "Form validation
  (8.10)" under Screens and visual design. Assumed:
  - *Split.* The bet form is 8.10a; the other forms (and the registration points of A4)
    are 8.10b, so each PR stays reviewable.
  - *Scroll to the middle, not the top.* The first error is centred on screen rather than
    measured against the sticky bar's height.
  - *Checking on leaving the field.* Text fields that show an error are checked when you
    leave them, not on every key; stake, odds and probability already update as you type.
  - *C3 as a hint.* The payout preview shows a one-line hint instead of repeating the
    field's error.
- **Consistent validation, the other forms (assumed in 8.10b).** See "Form validation
  (8.10)" under Screens and visual design. Assumed:
  - *No registration form.* The app is private (6.12), so A4's help text and confirmation
    error are on the reset password and Settings forms.
  - *Amounts name the problem too.* The task names stake and odds; bankroll and cash-out
    amounts get the same kind of messages.
  - *Checking only while errors show.* A field is sent when you leave it only if its form
    shows an error, so filling in a form makes no extra requests.
- **Feedback banner with Undo (assumed in 8.5).** See "Feedback banner with Undo (8.5)"
  under Screens and visual design. Assumed:
  - *Undoing a save deletes the bet softly.* It goes to Settings → Deleted bets like any
    deleted bet, and the delete banner offers Undo, rather than being deleted for good.
  - *No Undo on the import filter chip.* The review (D7) also suggested "Undo this import"
    on the import-batch chip; the task names only the banner, so the chip keeps its ✕.
  - *No Undo for an edit.* "Bet updated." uses the banner without Undo; undoing an edit
    would mean keeping the bet's previous version.
  - *How long Undo is offered.* Until the next bulk action, Select or leaving the page,
    not for a fixed time.
- **First-run setup (assumed in 8.8).** See "First-run setup (8.8)" under Screens and
  visual design. Assumed:
  - *A first-run step, not registration.* The app stays private (owner, 6.12), so the
    currency and time zone are asked on Home after the first sign-in, as the setup
    card's first step, rather than on a sign-up form.
  - *Confirmed means saved once.* Step 1 is done when the user saves it on the card or
    saves either Preferences section, even without changing anything. Accounts that
    already had a bookmaker or a bet when this shipped count as confirmed.
    `user:create --currency` sets the currency but doesn't tick the step: the user
    still confirms it.
  - *Steps aren't enforced.* A user can add a bookmaker or record a bet before step 1;
    the card only points at the first step that isn't done. It goes away once there is
    a bookmaker and a bet, so an account whose currency was never confirmed (it locks
    with the first bet) loses the reminder then.
  - *The browser's zone is a suggestion.* It fills the card's time zone only while the
    account has the default UTC; nothing is saved until the user presses Save.
  - *Inactive bookmakers count as added.* The card treats step 2 as done; the bet form
    without an active bookmaker still sends the user to Accounts.
  - *Not done here:* the review's "Change" link in the Add bookmaker dialog (A1). The
    dialog already says the base currency is the one with a rate of 1.
- **Each-way and system bets (4.8, owner, December 2026).** Dropped: the owner places
  neither, and both would add work to settlement, the bet form, export/import and the API.
  A bet stays a single or an accumulator. If this changes, add a new roadmap task and first
  ask how the stake is entered (per part or line, or the total), which place terms or
  system types are needed, and what the first version must support.
- **Editable settlement date (6.18, answered by the owner, December 2026).** Build it;
  "now" stays the default; date and time; on the edit form and when settling; partial
  cash-out dates are not editable. Covering a full cash out is an assumption.
- **Settlement date (6.18).** Built as `SettleBet` (an optional date for the moment a bet
  becomes settled, and `changeSettledAt()` afterwards) and
  `App\Domain\Bets\SettlementDate` (not before `placed_at`, not in the future). The
  fields are a date in the user's format and a 24-hour time in their zone, both or
  neither when settling. On the bet page an open bet has "Set an earlier settled date",
  used by its result buttons; the cash-out form always has the two fields while the bet
  is open; each open card in the bets list has "Earlier date?". On the edit form the
  fields show while the saved bet is settled, and the bet page's "Settled" row links
  there. Assumed:
  - *Result buttons on the edit form* settle at the time of saving; the date can be
    changed once the bet is saved as settled.
  - *The minute the bet was placed* is allowed (times are typed to the minute) and is
    stored as the placed instant.
  - *Saved dates are left alone.* An edit that changes neither time keeps the saved
    instant, seconds included, even one the rules would refuse (an import's game date is
    23:59, which can still be to come on the day itself). Moving the placed time past the
    settled time is refused on the edit form; the API has no way to change either.
  - *Partial cash outs* don't limit the date: they are stamped when recorded, which for a
    bet entered after the fact is later than when it happened.
  - *Accumulators.* A date typed for a result that leaves the bet open stays in the
    fields for the next one; it is used by the result that settles the bet.
- **Result states (assumed in 8.11).** The check marks the pressed button whatever its
  result (no icon per result). The outcome badge uses the list card's chip wording (8.7),
  so an accumulator that didn't profit reads "Lost", "Void" or "Break even" (owner, 25 December 2026), not the UX review's
  "Partly won". A single's event name shows both as the title and on the selection's
  details line. An open bet keeps showing what it pays if it wins in place of a profit.
- **Charts (9.3–9.7, answered by the owner, December 2026).** The owner confirmed the five
  tasks proposed in `docs/research/charts-2026-12.md` and said yes to the suggested answer
  to each of its four questions:
  - *No break-even line* on the rolling strike rate chart; ROI is the default view.
  - *Keep both* the losing-run lengths and the profit per bet distribution.
  - *Bankroll history at today's exchange rates,* because old rates aren't stored; the
    page says so.
  - *A separate "Charts" item* in the desktop sidebar; phones reach the page from
    Statistics.
  - *Its own range and filters* (25 December 2026): the page remembers them apart from
    Statistics', and its default is All time.
- **Charts page (assumed in 9.3).** See "Charts". Assumed: the months run from the first to
  the last with settled bets in the range, so "This year" has no empty months before the
  first bet or after the last one; the ROI axis stops at ±50 % for every range, not at a
  limit that follows the data; tapping a column shows its figures and tapping the month's
  name under it opens its bets, since on a phone one tap can't do both; the figures show on
  a line above the chart, not in a label at the column, which a finger or the scrolling
  edge would hide.
- **Month × sport heatmap (assumed in 9.4).** See "Charts". Assumed: whole units in the
  cells, without the symbol (the card names the currency), as twelve columns don't hold
  cents; profit shades are relative to the biggest sport cell in the whole table, so they
  don't change while scrolling; "All bets" is a totals row without shades, as in the
  research sketch; the switch is remembered like the page's filters; a sport filter leaves
  the other sports of its accumulators unlinked, as the bets list takes one sport.
- **Losing runs (assumed in 9.5).** See "Charts". Assumed: a period shows its lowest point
  after its own bets, so a month that starts in a fall and only recovers shows the level it
  recovered to, not the one it came in with; the value after the last bet is a point of its
  own at the right edge ("Last bet"), since the last period's lowest point can be deeper;
  the drawdown starts at the first bet, not at the start of the range as profit over time
  does, because before it there is nothing to fall from; the losing run you are in counts
  as a run of its length so far.
- **Form and spread (assumed in 9.6).** See "Charts". Assumed: a range without settled bets
  shows the page's "no settled bets" message instead of the form card too, although there are
  bets before it, since a point is a bet in the range; the axis of the strike rate starts at
  0 % like every other, so a change of a few points looks as small as it is; the ±10 points
  for the strike rate are the owner's ±20 for ROI at odds of 2.00, where ROI is twice the
  strike rate minus 1; one far-off win widens the bands instead of going into an "and more"
  bar, which would hide the big win the card is about; a lost free bet counts with the void
  bets, as it made exactly 0.
- **Bankroll balance over time (assumed in 9.7).** See "Charts". Assumed: anything dated
  after today counts today, the simplest rule that keeps the last point equal to the Bankroll
  page; the line starts on the first day money moved, also when the range starts earlier;
  points are days, weeks or months as on the other charts, so a deposit and a withdrawal in
  the same month have both marks on one point; only deposits and withdrawals are marked, not
  transfers to or from an account left out of the total; a bet without a start time gets its
  money back on the day it was placed, as that is its event date, even when part of it was
  cashed out later; an account without any bets sees "No charts yet" instead of this
  chart, also when it has deposits, as the page has no date range to choose until then.
- **Possible duplicates in the Sportmarket import (assumed in 6.10).** See "Bets already
  entered by hand (6.10)" under Import from Sportmarket. Assumed: open and settled bets
  count, a bet in Settings → Deleted bets doesn't (importing the order adds nothing the
  user can see twice); only singles, as an accumulator has no one event name. Two orders
  that look like the same bet are both listed. A match is worked out again when the import
  is confirmed, so an order that became a possible duplicate since the preview is left out.
- **Polish pass (assumed in 8.13).** See "Polish pass (8.13)".
  - *The years a date can have.* 2000 to 2099, for every typed date and date URL value.
    Nothing older than the app's use is expected, and a narrower range catches more typos.
    The API and the CSV imports still accept any year.
  - *The month's link on Home* opens Statistics with that range only, so it replaces the
    filters Statistics remembered (8.14: a link with parameters wins).
  - *The month before* is compared whole, also while the current month is under way.
  - *Not done:* the import preview keeps Sportmarket's "AGAINST Under …" wording (the
    pick is saved as written).