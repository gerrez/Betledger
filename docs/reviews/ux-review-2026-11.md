# BetLedger UX review — November 2026

Reviewed on 28 Nov 2026 against `main` at `cfd20cb` (after 6.11). I used the app as a
real user would in the built-in browser: phone (375×812), tablet (768×1024) and desktop
(1280×860), in dark and light mode. I used the demo account, the second demo account
(to check isolation) and a freshly registered account (for empty states). Screenshots
are in [`img/`](img/). No application code was changed.

Severity: **blocker** (stops a task) · **major** (a task is noticeably harder or
error-prone) · **minor** (friction or inconsistency) · **polish** (visual or copy
detail).

---

## 1. Summary

### Top 5 issues

1. **Statistics doesn't fit a phone screen** (major). A hidden data table behind the
   profit chart makes the page 460 px wide on a 375 px phone. The page pans sideways,
   the bottom tab bar runs off the screen (the Settings tab is cut off), and the
   breakdown table's Profit and ROI columns sit off-screen. On desktop the breakdown is
   squeezed into two thirds of the width and still scrolls sideways. → [F1](#f1), [F2](#f2)
2. **Settings on a phone looks broken** (major). The 12-item settings menu fills the
   whole screen, and the page you picked starts below it. Tap "Currency and time zone"
   and nothing seems to happen. → [H1](#h1)
3. **The bet form puts the essentials below the fold** (major). On a phone the first
   screen shows bookmaker, date, time, sport, teams and event. Pick, odds and stake
   come after that. The sticky Save bar and the tab bar take up 26 % of the screen, and
   each accumulator leg has 7 fields. Logging a bet is the most frequent task. → [C1](#c1)
4. **The app loses your place** (major). The back arrow on a bet always goes to plain
   `/bets`, so you lose the Settled tab, your search, your filters and the date range
   you came from on Statistics. In Select mode, tapping a card opens the bet instead of
   ticking it. → [D1](#d1), [D2](#d2)
5. **New accounts fall into a currency trap** (major). The base currency defaults to
   EUR without asking, and it locks as soon as the first bet is saved. The Home empty
   state's "New bet" button leads to "Add a bookmaker first", with no setup path.
   → [A1](#a1), [A2](#a2)

### What already feels good

- **Settling is fast and forgiving.** One tap on Won/Lost/Void/½ in the list settles
  the bet in place. The card then shows payout and signed profit with an **Undo**
  button that stays until you leave the page ([img](img/bets-inline-settle-undo.jpg)).
- **Home passes the 5-second test on a phone.** A large signed profit, a ROI badge, a
  sparkline, then four tiles that are clearly labelled ([img](img/home-phone.jpg)).
- **The design tokens hold.** Geist is used, `tabular-nums` is applied globally, and the
  background, surface, accent and profit/loss colours match the spec in both themes.
  Profit and loss always carry a real minus sign (−) as well as colour.
- **Entering a bet is tolerant.** Odds and stake accept a decimal comma. Times accept
  `19.30`, `1930` or `19:30`. Sport is remembered. The team combobox finds "Arsenal"
  from "ars" and offers "Create 'ars'". The event name fills in from the teams.
- **Error messages are written for people**: "Enter odds above 1, like 1.95 (up to 3
  decimals)" ([img](img/bet-form-validation.jpg)).
- **Undoing mistakes on a bet**: Clear result, the payout override with "entered
  manually" and "Use calculated", and 30-day restore of deleted bets.
- **Reset account is a model destructive flow.** It counts what will be deleted,
  includes recently deleted bets, offers "Download your bets first" and asks for the
  password ([img](img/reset-dialog.jpg)).
- **Accessibility basics are in place.** Controls are 44 px on phones. Settle buttons
  sit in a group labelled by the bet, the pressed result has `aria-pressed`, sorted
  columns have `aria-sort`, focus rings are visible (2 px accent) and in a logical order,
  and the chart has a data table for screen readers.
- **Isolation holds.** The second demo account gets 403 on the first account's bet URL.
- **Empty states are consistent and friendly**, and each one points to a next step
  ([img](img/fresh-home-empty.jpg)).

---

## 2. Findings by area

### A. First impression, registration, empty states

<a id="a1"></a>**A1 — Base currency is chosen silently and then locks** · major · all
viewports · both themes
A new account gets EUR as its base currency without being asked. The only hint is in
the Add bookmaker dialog ("This is your base currency, so the rate is always 1",
[img](img/fresh-bookmaker-eur-default.jpg)). Once the first bet is saved the base
currency can't be changed. A Danish user who records a few DKK bets first is stuck with
EUR statistics unless they delete every bet.
*Fix:* ask for base currency and time zone during registration, or as the first step
of a first-run checklist (A2), before the first bookmaker is added. Show the base
currency in the Add bookmaker dialog with a "Change" link while it's still possible.

<a id="a2"></a>**A2 — The empty Home leads into a detour** · minor · phone · dark
On Home, the empty state's "New bet" button opens the bet form, which only says "Add a
bookmaker first" ([img](img/fresh-new-bet-needs-bookmaker.jpg)). The Bookmakers page
then has no way back to the bet form. Bets and Statistics also show "New bet" buttons
while the account has no bookmaker.
*Fix:* while the account has no bookmaker, show a 3-step setup card on Home (currency
and time zone → add a bookmaker → record your first bet), with ticks as each step is
done. Point every empty state's button at the first step that isn't done yet. After
the first bookmaker is saved, offer "Record your first bet".

**A3 — No product context before sign-up** · minor · all · both
`/` redirects straight to the login page (assumed in 3.5), and neither login nor
register says what BetLedger is. That is fine for one owner, less so for a
multi-user app.
*Fix:* one sentence under the logo on login and register ("Record your bets, settle
them, see your real ROI").

**A4 — Registration validation is uneven** · minor · phone · dark
A mismatched confirmation shows its error under **Password**, not under Confirm
password, and the password rules aren't shown until you break one
([img](img/register-error.jpg)). Empty required fields trigger the browser's own
bubbles in the browser's language (Danish here: "Udfyld dette felt"), while server
errors use the app's English style.
*Fix:* attach the confirmation error to the confirm field, show "At least 8
characters" as help text, and use the app's own required-field messages (see the
cross-cutting validation item).

### B. Home

**B1 — Month figures and "right now" figures share one grid** · minor · all · both
With October selected, Profit, Strike rate, Average odds and Closing line change, but
"Open stake" still shows today's €33.41.
*Fix:* move open stake into the "Open bets · 2" header ("€33.41 at stake"), or mark the
tile "Now".

**B2 — On desktop the KPI tiles push the profit card down** · minor · desktop · dark
At ≥ 1024 px the four tiles sit above the profit card, so the number that answers "how
am I doing?" is no longer the first thing you see ([img](img/home-desktop.jpg)). On
phone, and in the mockup, the profit card comes first.
*Fix:* put the profit card first in the row (2 columns wide) with the tiles in a 2×2
grid next to it, and open bets below.

**B3 — The profit card is a dead end** · polish · all · both
The card has no comparison with last month and doesn't link anywhere.
*Fix:* make the card link to Statistics for that month, and add a muted "vs +128.44 last
month".

**B4 — Tablet shows a stretched phone layout** · polish · tablet · dark
At 768 px the phone layout is stretched: lines are long, there is a lot of empty space,
and the tab bar's five items are spread far apart ([img](img/home-tablet.jpg)).
*Fix:* cap the content at about 720 px and centre it, or use the desktop two-column
layout from 768 px up.

### C. Recording a bet

<a id="c1"></a>**C1 — Pick, odds and stake are below the fold; legs are long** · major ·
phone · both
The first screen shows the Single/Accumulator switch, bookmaker, placed date and time,
sport, teams and event ([img](img/bet-form-phone.jpg)). Pick and odds start at about
700 px and stake at about 950 px. The sticky Save bar plus the tab bar take about
215 px of the 812 px screen. Each leg has 7 fields (sport, teams, event, pick, odds,
start date, start time), where the mockup has teams, pick and odds plus a folded
"Starts". A 2-leg accumulator form is 2,135 px tall.
*Fix:*
- In each leg, show Pick and Odds right after Teams. Show the Event only as a derived
  line ("Arsenal v Chelsea · edit") unless there are no teams.
- Replace Placed date + time with one line, "Placed now · Change", since it is almost
  always "now".
- Hide the bottom tab bar on the bet form. It is a task screen with its own × close,
  and that frees about 85 px.
- Keep sport on the leg but pre-filled, as now.

**C2 — Fixed errors stay on screen until you save again** · minor · phone · dark
After a failed save, correcting the odds to `1,95` and the stake to `10` leaves both red
errors in place until the next save ([img](img/bet-form-stale-errors.jpg)). The form
looks as if it's still wrong.
*Fix:* re-validate a field (or at least clear its error) when it changes or loses focus.

**C3 — The payout preview goes blank without saying why** · minor · phone · dark
With odds `1` or stake `10.555`, "Payout if it wins" and "Profit" show "—" and give no
hint.
*Fix:* show "Enter odds and a stake to see the payout", or the field's error inline.

**C4 — The stake error doesn't name the problem** · minor · all · both
For `10.555` the message is "Enter the stake as an amount above 0, like 25 or 25.50",
but the amount *is* above 0. The real problem is the third decimal.
*Fix:* give separate messages for "too many decimals" and "must be above 0".

**C5 — Two validation styles, partly hidden** · minor · phone · both
The first save with empty required fields shows a browser bubble on one field at a
time, in the browser's language, half hidden behind the sticky bar. The second save
shows the app's own errors. The page doesn't scroll to the first error.
*Fix:* turn off browser validation on the form (`novalidate`), let the form report
every error in the app's style, and scroll the first error into view above the sticky
bar.

**C6 — The sticky Save bar isn't flush with the tab bar** · polish · phone · both
A strip of form content (placeholder text, "closing odds") shows between the Save bar
and the tab bar. "Save and add another" fills its button edge to edge at 375 px
([img](img/bet-form-phone.jpg)).
*Fix:* anchor the bar to the tab bar's top edge (or hide the tab bar, see C1), and
give the button horizontal padding, or shorten the label to "Save + new".

**C7 — "Bet saved." doesn't say what was saved** · polish · phone · dark
After "Save and add another" a green "Bet saved." banner appears. It has no summary,
no link to the bet and no undo.
*Fix:* "Saved Arsenal @ 1.95 · €10.00 — View · Undo".

**C8 — A duplicate doesn't look like one** · polish · phone · light
"Duplicate bet" opens a form titled "New bet", pre-filled, with nothing to say it's a
copy.
*Fix:* add a subtitle: "Copy of Other Users Event — check the odds and stake".

### D. Bets list

<a id="d1"></a>**D1 — In Select mode, tapping a card opens the bet** · major · phone ·
dark
In Select mode only the small checkbox ticks a bet. A tap on the card's title (the
natural target) opens the bet detail and leaves Select mode
([img](img/bets-select-mode.jpg)).
*Fix:* while selecting, make the whole card a toggle and suspend its link and the
inline settle buttons.

<a id="d2"></a>**D2 — Back from a bet throws away the list state** · major · all · both
The bet detail's back arrow always links to `/bets`. Coming from "Settled · search
liverpool · Unibet", or from a Statistics row (`status=settled&from=…&sport=…`), you
land on the Open tab with nothing applied. Reviewing several bets in a row means
re-filtering each time. The browser's back button does keep the state.
*Fix:* point Back at the list URL the user came from (store the last list URL, or use
the referrer when it is a Bets list). After a delete, return to that same list.

**D3 — On settled cards, profit is the smallest number** · minor · phone · both
A settled card shows the stake as its headline number. The signed profit is in a small
line inside a large green or red block ([img](img/bets-settled-list.jpg)). A page of
settled bets becomes a wall of coloured slabs, which isn't the calm style the spec asks
for, and is hard to scan for P/L. The mockup only shows that block right after you
settle.
*Fix:* on settled cards, put the signed profit right-aligned as the main number (stake
@ odds beneath), and replace the block with a small result chip (Won / Lost / ½ Won).
Keep the large block for the moment just after settling, with Undo.

**D4 — Filtered lists have no total** · minor · all · both
Searching "liverpool", or following a Statistics row, shows "8 bets" but not what those
8 bets made. You can't check the row's number against the list.
*Fix:* add a summary line under the count for the Settled tab: "8 bets · turnover
€165.00 · profit +€70.25 · ROI +42.6 %".

**D5 — Active filter chips are hidden off the right edge** · minor · phone · dark
Active chips ("Bookmaker: Unibet", "Sport: Football") follow the sort and Select buttons
in a sideways-scrolling row. They are cut off ("Bookmake…", "Sport: Foo…") and a
scrollbar is visible ([img](img/bets-filter-chip-cut.jpg)). The date-range chip from
a Statistics drill-down isn't visible at all.
*Fix:* give active chips their own wrapping row under the tabs, followed by a "Clear
all" link.

**D6 — Deleting has no Undo** · minor · all · both
After a delete, the banner says "You can restore it from Settings → Deleted bets for 30
days" ([img](img/bets-delete-banner.jpg)). Settling has a one-tap Undo, deleting
doesn't.
*Fix:* "Bet deleted · Undo" in the banner, which restores it in one tap. Keep the
30-day note.

**D7 — Undoing an import is a recipe** · minor · all · both
After an import the banner reads: "To undo the import, choose Select, then Select all
and Delete; to import the file again after that, delete the bets for good in Settings →
Deleted bets."
*Fix:* an "Undo this import" button on that banner and on the import-batch filter chip,
which opens the existing bulk-delete confirmation for the batch.

**D8 — Copy and date formats vary** · polish · phone · both
- The settle prompt is "How did it go?" on singles but "Settle the last selection,
  Jannik Sinner:" on accumulators.
- Weekday-only dates ("Wed 19:00") are used for past bets on the Settled tab, where they
  are ambiguous. Older ones show "29 Oct 19:00".
- The framework's "Showing 1 to 2 of 2 results" repeats the count that is already at
  the top ("8 bets").
- The search placeholder is cut off: "Search events, pick…".

*Fix:* use one prompt ("Result?" or "How did it go?"). Use weekdays only for the next 6
days and "25 Nov 19:00" otherwise. Hide the pagination summary when there's only one
page. Shorten the placeholder to "Search bets".

**D9 — Filters sheet details** · polish · phone · dark
The "Show 8 bets" button is below the fold inside the sheet, there's no "Clear all",
and the × is 32 px wide (the rule is 44 px).
*Fix:* make the sheet footer sticky with "Clear all" and "Show n bets", and give the
close button a 44 px hit area.

**D10 — Bulk tag dialog** · polish · phone · dark
The three buttons wrap, leaving "Add to 1 bet" alone on a second row
([img](img/bets-tag-dialog.jpg)). Only existing tags can be chosen.
*Fix:* stack the buttons full width on phones. Let the tag field create a new tag, like
the bet form does.

**D11 — The sticky select toolbar is see-through** · polish · phone · dark
Cards scroll visibly behind the "1 bet selected" bar.
*Fix:* give the bar an opaque surface and a bottom border or shadow.

### E. Bet detail

**E1 — Only "Won" clearly shows as selected** · minor · phone · dark
A selected Won is green. A selected Lost is a dim red outline, and a selected Void is a
faint light border on a dark button, almost the same as an unselected one
([img](img/bet-detail-void-state.jpg)). After settling it's hard to see which result is
set.
*Fix:* give every pressed result a filled background (soft profit, loss or neutral)
plus a check icon. Don't rely on the border alone.

**E2 — The header changes with the bet type** · minor · phone · both
- A single shows a "Won" badge, "+€75.00", a title of just "Single bet" and "Clear
  result (back to open)" ([img](img/bet-detail-single-light.jpg)).
- An accumulator shows a "Settled" badge, "+65.00 kr ≈ +€8.72", the title "2-fold
  accumulator" and "Clear result".

*Fix:* use one pattern for both. Title is the event name (or "3-fold accumulator"), the
badge is the outcome (Won / Lost / Void / Partly won), then signed profit in the bet's
currency with the base currency beside it, and the same "Clear result" label throughout.

**E3 — A leg can be settled before its event starts, without a word** · polish · phone
· dark
The Jannik Sinner leg (starts 30 Nov) could be set to Lost on 28 Nov with no hint.
*Fix:* a small inline note on legs that haven't started ("Starts in 2 days"), so
settling the wrong leg by mistake is visible. No blocking dialog.

**E4 — The delete dialog has a weak backdrop** · polish · phone · dark
The page behind the dialog is barely dimmed ([img](img/bet-detail-delete-dialog.jpg)).
*Fix:* a stronger overlay on phones, or a bottom sheet, matching the Add bookmaker
dialog.

The payout override works well ([img](img/bet-detail-payout-override.jpg)): the
calculated amount is shown, the note about later changes is clear, and "Use calculated"
undoes it.

### F. Statistics

<a id="f1"></a>**F1 — The page is wider than a phone** · major · phone · both
`innerWidth` becomes 460 on a 375 px phone. The cause is the chart's screen-reader
data table ("Profit over time: Cumulative, by week of the event"). It uses `sr-only`,
but a table ignores the 1 px width, so it lays out at 364 px and pushes the page out.
What the user sees: the page pans sideways, the fixed tab bar is 460 px wide with the
Settings tab cut off, and when the page first loads the tab bar sits below the visible
area ([img](img/stats-phone-overflow.jpg)). No other page overflows (Home, Bets, the
form and Settings are all 375).
*Fix:* hide a wrapper element instead of the table (put `sr-only` on a `div` around
it), and add a browser or feature check that every main page is no wider than 375 px.

<a id="f2"></a>**F2 — The breakdown hides Profit and ROI** · major · phone and desktop
· dark
- On a phone the table is at least 640 px wide inside the card, so the first screen
  shows Sport, Bets and Turnover, with Profit cut off and ROI out of view.
- On desktop at 1280 px the breakdown shares the row with Odds ranges, still scrolls
  sideways, and Break-even and CLV are hidden ([img](img/stats-desktop-breakdown.jpg)).

The columns people come for are the ones that get cut off.
*Fix:*
- Phone: one compact row per value (name, signed profit, ROI; bets · turnover ·
  strike beneath), tap to expand to all columns, plus a sort picker.
- Desktop: the breakdown at full width. Odds ranges and CLV go in a row below it.
- Either way: order the columns Profit, ROI, Bets, Turnover, Strike, Break-even, CLV,
  and keep the first column sticky.

**F3 — The chart comes after eight risk tiles** · minor · phone · both
The order is controls, then 6 KPI tiles, then Risk (8 tiles), then Profit over time.
On a phone the chart starts about 1,150 px down. The mockup puts the chart straight
after the KPI tiles.
*Fix:* chart, then breakdown, then odds ranges and CLV, then Risk. Or collapse Risk to
one line ("Max drawdown −150.00 · current streak 1 loss · more").

**F4 — Controls take a third of the first screen** · minor · phone · dark
The 8 range options wrap onto 3 rows, then come an explanation and a sideways row of 8
filter dropdowns, of which 2 are visible ([img](img/stats-phone-top.jpg)). That's
about 330 px before the first number. Bets uses a different pattern: a Filters button
plus active chips.
*Fix:* one "90 days ▾" button that opens a sheet of ranges (with Custom), and the same
Filters sheet and chips as the Bets list, with "Include free bets" inside the sheet and
shown as a chip when it's off.

**F5 — Amounts lose their currency** · minor · all · both
KPI tiles show "+152.54" with "€ · 15 settled bets" in the line below. Risk figures
("−44.25", "+50.00", "21.93") have no currency anywhere, while Home shows "+28.62 €"
and Bankroll shows "+€162.02".
*Fix:* format the amount with its currency, as everywhere else (see the cross-cutting
money item). The page subtitle "All amounts in your base currency, EUR" can stay.

**F6 — A tile ends up alone on its own row** · polish · tablet and desktop · both
Six KPI tiles in a 5-column (desktop) or 4-column (tablet) grid leave "Open" alone on
the second row ([img](img/stats-desktop-kpis.jpg), [img](img/stats-tablet.jpg)).
*Fix:* 3 columns × 2 rows (or 6 × 1 on wide screens), or move "Open" into the line under
the page title.

**F7 — You can't tell the headers sort** · polish · desktop · dark
Headers look like plain labels until one is sorted, and then it gets an arrow. The
behaviour itself is good (`aria-sort`, three-click cycle, kept in the URL).
*Fix:* a muted ↕ on sortable headers, and the cursor and hover state of a button.

**F8 — The chart tooltip shows only the running total** · polish · all · both
The tooltip reads "Week of 16 Nov 2026 · +€154.14" and covers the line
([img](img/stats-chart-tooltip.jpg)). The 0 gridline looks the same as the others.
*Fix:* add that period's own profit and bet count ("+30.22 this week · 3 bets"),
keep the tooltip above the point, and draw the 0 line a little stronger.

**F9 — Preset ranges don't show their dates** · polish · all · both
"90 days" doesn't say it means 31 Aug – 28 Nov. You only see the dates under Custom.
*Fix:* show the resolved range under the selector ("31 Aug – 28 Nov 2026 · settled bets
count on the date of their event").

**F10 — Drill-down has no way back** · minor · all · both
A breakdown row opens the right bets: Football gives 10 bets, which matches. But the
user ends up on the Bets tab with no route back to the Statistics view they came from,
and no total to compare (see D2 and D4).
*Fix:* when the list is opened from Statistics, show a "← Back to statistics" chip.

The free-bets toggle, the "needs 44.3 % to break even" line, the CLV coverage note
("12 settled bets have no closing odds") and the odds bands with their break-even
strike rates are clear and well explained.

### G. Bankroll, Bookmakers, Lists

**G1 — Bankroll is filed under Settings on phones** · minor · phone · both
Bankroll is about money, not a setting, but on phones it's only reachable as the 10th
item in Settings (Bookmakers and Lists were placed there in 2.1).
*Fix:* a "Balance €600.13" tile or link on Home that opens Bankroll. Keep the Settings
entry as well.

**G2 — Bankroll profit doesn't match Statistics, without saying why** · minor · all ·
both
Bankroll shows Profit +€162.02 and ROI +35.6 %. Statistics' default (90 days) shows
+152.54 and Home's month shows +28.62. Bankroll is all-time and goes by settlement date,
but it isn't labelled ([img](img/bankroll-phone.jpg)).
*Fix:* label the total card "All time" and add one line: "Bets count when they were
settled".

**G3 — Bankroll is long and nests cards** · polish · phone · dark
Each bookmaker card holds 5 tile-cards, the 5th alone on its row. With 5 bookmakers the
page is 3,247 px tall.
*Fix:* one compact row per bookmaker (name, balance, profit), expanding to the figures,
the deposit and withdrawal buttons and the transactions.

**G4 — The transaction amount has no currency** · polish · phone · dark
The Add transaction dialog's Amount field has no currency suffix. The bet form's Stake
field does ("EUR").
*Fix:* add the bookmaker's currency as a suffix, and update it when the bookmaker select
changes.

**G5 — Bookmaker rows are cramped** · polish · phone · dark
"Old B…" is cut off next to the Inactive badge. "Deactivate" is plain text next to an
outlined "Edit" ([img](img/bookmakers-phone.jpg)).
*Fix:* put the name and badge on their own line with the actions below, or put
Deactivate in a ⋯ menu.

**G6 — Lists is a dead end** · polish · phone · both
Lists has no Add (entries only come from the bet form) and no back link to Settings.
*Fix:* a back arrow on Bookmakers, Bankroll and Lists on phones, and an "Add" for
tipsters and tags at least, which people set up before betting.

### H. Settings

<a id="h1"></a>**H1 — On a phone the menu hides the page you picked** · major · phone
· both
Every settings page renders the full menu (12 items × 44 px) above its content. Tap
"Currency and time zone" and the screen looks exactly as before. Only the highlighted
item changes; the form starts below the fold ([img](img/settings-phone-menu.jpg)).
*Fix:* on phones, `/settings` is the list and each item opens its own page with a ← back
and the title, with no menu above it. Desktop keeps the side menu.

**H2 — Some pages have no page title** · minor · all · both
Profile and Appearance are titled just "BetLedger" in the tab and history. Other pages
use "Import · BetLedger".
*Fix:* "Profile · BetLedger" and "Appearance · BetLedger".

**H3 — Reset and delete are on Profile, in Title Case** · minor · all · both
"Reset Account", "Delete Account" and "Log Out" come from the starter kit's Title Case.
The rest of the app uses sentence case ("Delete bet", "Add deposit"). Reset account sits
under "Profile", where few people would look for it.
*Fix:* sentence case, and a separate "Account" or "Danger zone" page holding Reset and
Delete.

**H4 — The import preview uses Sportmarket's jargon** · polish · phone · dark
Rows read "AGAINST Under 3.5/4 (Asian) @ 1.441", and there's no total for the file
([img](img/import-preview.jpg)).
*Fix:* add a summary line ("5 bets · stake €1,448.56 · profit −€234.48"). Optionally
translate "AGAINST Under" to "Over" where the import already knows it.

API tokens are good: the new token is shown once with a copy button and a clear "only
shown now" note. Export explains the file format in plain words.

### I. Errors and isolation

**I1 — Error pages are the framework defaults** · minor · all · light
Opening another user's bet gives an unbranded "403 | THIS ACTION IS UNAUTHORIZED."
page, and a missing bet gives "404 | NOT FOUND". Neither has a way back into the app
([img](img/error-403.jpg)). Isolation itself is correct.
*Fix:* branded 403, 404 and 500 pages in the app layout: "We couldn't find that bet ·
Back to your bets". The owner may also want to decide whether another user's bet should
return 404 rather than 403, so the page doesn't confirm that a bet id exists. That is a
product decision, not a UX one.

---

## 3. Cross-cutting patterns

1. **Money is written four different ways.** "+28.62 €" with the symbol after and in a
   separate span (Home card), "€33.41" with the symbol first (Home tiles), "+152.54"
   with "€" on the next line (Statistics), "−44.25" with no currency at all (Risk),
   plus "100.00 kr" (open accumulator, with no base-currency equivalent on the card). A
   single money component should fix the sign, the symbol's position (by currency),
   the base-currency "≈" and the colour, and every view should use it.
2. **Navigation drops context.** The back arrow (D2), the Select-mode tap (D1), the
   drill-down (F10) and the Settings menu (H1) each lose or hide where the user was.
   Treat "return me to exactly where I was" as a rule.
3. **Undo is inconsistent.** Settling has a one-tap Undo. Deleting, importing and "Save
   and add another" only explain where to go to reverse them. One banner pattern,
   "What happened · Undo", should cover all four.
4. **Two filter systems.** Bets has a Filters sheet with chips. Statistics has a
   sideways row of 8 dropdowns plus a range control. The same filters work differently
   on two pages, and the Statistics version takes far more space on a phone.
5. **Two validation systems.** The browser's own bubbles (in the browser's language)
   on the first submit, the app's styled messages on the next. Errors don't clear when
   fixed, and the page doesn't scroll to the first one.
6. **A tight vertical budget on phones.** The tab bar (85 px), a sticky Save bar
   (≈ 130 px) and stacked controls leave about 600 px for content. The bet form and
   Statistics both put their key content after that.
7. **Grids leave tiles alone on a row**: Statistics KPIs (5 + 1 and 4 + 2), Bankroll
   (2 + 2 + 1). Pick column counts that divide the number of tiles.
8. **Copy style drifts**: Title Case from the starter kit versus sentence case, two
   settle prompts, weekday-only past dates, "Clear result" versus "Clear result (back
   to open)", and the framework's "Showing 1 to 2 of 2 results".
9. **Empty states are good individually but don't know the setup state.** Every one
   says "New bet", even when the account has no bookmaker yet (A2).
10. **The tablet width is unaddressed.** From 768 to 1023 px the phone layout is just
    stretched. A max width or the two-column layout would fix it.

### Notes on this review

- **Not covered:** saving an accumulator end to end, the free-bets toggle's effect on
  the figures, downloading the CSV export, changing the password, email verification,
  real devices (iOS Safari / Android Chrome), and a screen-reader pass. The CSS width
  problem in F1 comes from emulation, so check it on a real phone. Real browsers handle
  overflow differently, but the page is wider than the screen either way.
- **Dev environment:** the very first page load came up unstyled because `php artisan
  serve` reset the CSS request ([img](img/dev-server-unstyled.jpg)). A reload fixed it.
  It's a local server quirk, not an app bug. The console showed only that one failed
  request. `storage/logs/laravel.log` has memory-exhaustion errors from `testing` runs
  on 27 Nov, not from this session.
- **Data changed while testing** (`php artisan db:seed` resets the demo accounts):
  - On the demo account: the demo accumulator was settled, overridden and deleted; one
    single was saved; 5 Sportmarket fixture rows were imported; a €50 deposit was added
    at Bet365; an API token named "Review script" was created.
  - A test account `ux.review@example.test` was registered. The seeder only resets the
    two demo emails, so that account stays until it's deleted.

---

## 4. Proposed roadmap tasks

For the owner to confirm. They aren't in `docs/roadmap.md`. They are written in the
style of Phase 6, as a possible **Phase 8 — From the November 2026 UX review**, in
priority order. Each one keeps the `CLAUDE.md` rules (integer money, logic in
`app/Domain/`, isolation tests for anything touching user data).

### Phone layout

- **8.1 Statistics fits a phone.** The chart's screen-reader table makes the page
  460 px wide on a 375 px phone (F1). The breakdown hides Profit and ROI off-screen on
  phones and Break-even and CLV on desktop (F2).
  *Outcome:* no page is wider than 375 px, with a browser or feature check guarding it.
  On phones the breakdown is a list of compact rows (name, profit, ROI), tap to expand,
  with a sort picker that keeps `sort`/`dir` in the URL. On desktop it is full width,
  with Odds ranges and CLV below it.
- **8.2 Settings as list → page on phones.** The settings menu hides the page you
  picked (H1). Two pages have no title (H2). Reset and delete are on Profile, in Title
  Case (H3).
  *Outcome:* below 1024 px, `/settings` is a list and each item is its own page with ←
  back. Every page has a "<Page> · BetLedger" title. "Reset account" and "Delete
  account" move to an "Account" page, in sentence case. Bookmakers, Bankroll and Lists
  get a ← back on phones.
- **8.3 A shorter bet form.** Pick, odds and stake sit below the fold, and each leg has
  7 fields (C1). The sticky bar leaks content and the button label is cramped (C6).
  *Outcome:* on a 375×812 phone, a single's pick, odds and stake are visible without
  scrolling, with the teams filled in. "Placed" becomes "Now · Change". The event is a
  derived line unless there are no teams. The tab bar is hidden on the form. A 2-leg
  accumulator is at least 30 % shorter.

### Keeping the user's place

- **8.4 Keep my place.** Back from a bet resets the list (D2). In Select mode a tap
  opens the bet (D1). A drill-down has no way back to Statistics (F10).
  *Outcome:* Back and post-delete redirects return to the exact list URL the user came
  from. In Select mode the whole card toggles. A list opened from Statistics shows a "←
  Back to statistics" chip. Feature tests cover the redirect target.
- **8.5 One feedback pattern with Undo.** Delete, import and "Save and add another"
  explain where to go instead of offering Undo (D6, D7, C7).
  *Outcome:* one banner component, "What happened · Undo", used after settle, delete,
  bulk delete, import and save. Delete-Undo restores from Deleted bets. Import-Undo
  opens the bulk-delete confirmation for the batch.

### Clarity of money and numbers

- **8.6 One money format.** Amounts are written four ways, and the Statistics risk
  figures have no currency (cross-cutting 1, F5, G4).
  *Outcome:* one Blade component or formatter in `app/Domain/` for signed amounts:
  sign, the currency's own symbol position, an optional "≈ base" amount, and the
  profit/loss colour. It is used on every page, and the transaction amount field gets
  a currency suffix. Unit tests cover the sign, rounding and the symbol for each
  supported currency.
- **8.7 Settled bets lead with profit, lists have totals.** On a settled card the
  profit is a small line inside a coloured block, and filtered lists have no total
  (D3, D4).
  *Outcome:* settled cards show signed profit as the main number, with a small result
  chip. The Settled and All tabs show "n bets · turnover · profit · ROI" for the current
  filters, worked out by the existing statistics classes so the numbers match
  Statistics exactly. Includes an isolation test.

### First run

- **8.8 First-run setup.** The base currency is EUR by default and locks after the
  first bet. Empty states send a new user in a loop (A1, A2).
  *Outcome:* registration (or a first-run step) asks for base currency and time zone.
  Home shows a 3-step setup card until there's a bookmaker and a bet. Every empty
  state's button goes to the first step that isn't done. Answers an open question in
  `docs/spec.md` about defaults.

### Statistics and forms polish

- **8.9 Statistics hierarchy and controls.** The chart sits after eight risk tiles,
  the controls take a third of a phone screen, tiles are left alone on a row, the sort
  affordance is hidden and ranges don't show their dates (F3, F4, F6, F7, F9).
  *Outcome:* the chart comes straight after the KPIs. The range is one control with a
  sheet. Filters use the same sheet and chips as Bets. The KPI grid divides evenly.
  Sortable headers show ↕. The resolved dates are shown under the range.
- **8.10 Consistent validation.** Browser bubbles and app errors are mixed, fixed
  errors stick, and there's no scroll to the first error (C2–C5, A4).
  *Outcome:* forms use `novalidate` and the app's messages only. A field's error
  clears when the field is corrected. The first error scrolls into view above the
  sticky bar. Stake and odds messages name the actual problem.
- **8.11 Clear result states on bet detail.** Lost and Void look almost unselected, and
  the header differs between singles and accumulators (E1, E2).
  *Outcome:* every pressed result has a filled background and an icon. One header
  pattern (title = event, outcome badge, signed profit with the base-currency
  amount), and the same "Clear result" label everywhere.
- **8.12 Branded error pages.** 403 and 404 are the framework defaults with no way back
  (I1).
  *Outcome:* 403, 404 and 500 views in the app layout, linking back to Bets. The owner
  decides whether another user's bet returns 404.
- **8.13 Polish pass.** Everything rated polish above: C6–C8, D8–D11, E3, E4, F8, G3,
  G5, G6, H4, B3, B4, the tablet max width.
  *Outcome:* a single PR with before and after screenshots at 375, 768 and 1280 in both
  themes.

Suggested order: **8.1, 8.2, 8.3, 8.4, 8.6, 8.8**, then 8.5, 8.7, 8.9–8.13.
