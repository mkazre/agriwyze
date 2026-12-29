# Agriwyze: brief for the redesign

Paste this into Claude Design. Everything listed here already works and only needs a new look.

## The product

Agriwyze helps people in Zimbabwe farm well and make a profit: what to do today, what to feed, what is wrong with a plant or animal, what it costs and what it earns. It must also make sense outside Zimbabwe.

It is one product in three places:

1. **Website**, public, for people who have not joined
2. **Farm panel**, on a computer or a phone browser, for running the farm
3. **Phone app**, Android and iPhone, used outside with one hand

## The people

| Person | Needs |
|---|---|
| Family farmer with 20 chickens and a maize field | Plain words, one clear next step, cheap options, small data use |
| New farmer starting broilers | To be told what, how much, when and why |
| Commercial farmer with 100 cows and staff | Dense tables, fast entry, real accounts, comparison between batches |
| Farm worker | Today's jobs and quick recording. Never sees money |
| Vet or accountant | Only their own section |

Farmers choose "To feed my family", "To sell" or "Both", and "New" or "Experienced". New farmers see explanations open. Experienced farmers see them folded.

## What must be true of the design

- Readable in bright sun: text contrast of at least 4.5 to 1, body text 16 px or larger on phones
- Touch targets of at least 44 px, main actions within thumb reach
- Status is never shown by colour alone. Use a word or an icon too
- Works on a small, cheap Android phone 360 px wide, and on a 1440 px screen
- Light on data: few large images, no video backgrounds, no heavy effects
- Room for longer Shona and Ndebele words later
- Every screen has its empty, loading, error and offline look
- Numbers line up in tables. Money looks like `$1,234.50`
- Charts always have a table version

## Design these first

If these eight are right, the rest follow.

1. Website home
2. Farm panel: Today
3. Farm panel: one batch or herd
4. Farm panel: feeding plan
5. Farm panel: a report with a large table
6. Phone: Today
7. Phone: Doctor, taking the photo and reading the result
8. Phone: a community and a post

## Website

| Screen | What is on it |
|---|---|
| Home | Promise, main button, what you can farm (36 types in 6 groups), free calculators, join form |
| Feeding guides | Choose an animal, then the same plan as below with a button to join |
| Farming year | 12 months, with jobs for each |
| Calculator | Boxes to fill in, result, short explanation |
| Features | 100 features marked ready or planned |
| Batch passport | Public page for buyers: batch, treatments, safe-to-sell date, harvests. Never money |
| Sign in, create farm | Name, farm, district, why you farm, experience, email, password |

## Farm panel

| Section | Screens and content |
|---|---|
| Today | Alerts, cash, income, costs, profit, owed; reminders with time and Done; this month's season jobs; next 7 days; income and cost chart; low or expiring stock; running batches with 4 or 5 figures each |
| My enterprises | All farm types; start a new batch; compare batches side by side |
| Batch or herd | Safe-to-sell warning, key figures with on target / watch / act, today's record form, growth chart, task calendar, budget against actual, treatments, scans, settings, last records |
| Feeding guides | Choose an animal; how many, milk per cow, season; cost, water; table of group, feed, each, all; times; safety rules; why; shopping list with own prices and bags; home-mix recipe and steps; "Save and remind me" |
| Farming year | 12 months, weather, jobs, "Add to my tasks" |
| Reminders | List and form: what, details, time, repeat, from, until, batch, on or off |
| Doctor | Upload up to 4 photos; waiting; result: diagnosis, how sure, severity, urgency, legal reporting warning, actions now / today / this week, treatments with withdrawal, what else it could be, prevention; human check; retake photo advice |
| Profit adviser | Question and answer; a costed plan with assumptions |
| Community | Your name; communities; feed; start a community; one community with post form, search and filter; one post with photos, helpful, comments, report, block; moderator's list of reported items |
| Production | Tasks, animal register, animal events, treatments, harvests, fields and houses, market prices. All use one list and one form pattern |
| Stock and recipes | Stock on hand and movements; items; recipe with ingredients, cost and "mix"; cheapest feed mix |
| Money | Overview; sales and purchases list, form and document; journal; profit and loss, balance sheet, trial balance and other reports; reconcile; assets and wages; budgets; customers and suppliers; chart of accounts; tax and exchange rates |
| People and devices | Workers, work log; devices with latest readings, device chart, alert rules |
| Calculators, Settings | As on the website; farm details, people and roles, AI use |

There are about 35 menu links now, which is too many to show at once. Please design a better menu.

## Phone app

Tabs now: Today, Doctor, Community, Money, Devices. You may change them.

| Screen | What is on it |
|---|---|
| Sign in, create farm | As on the website |
| Today | Alerts, find an animal, calculators, reminders with Done and "Ring my phone", season jobs, tasks, running batches |
| Batch | Key figures, feeding plan, today's record with only the boxes that batch needs, scan |
| Feeding plan | As in the farm panel, one column |
| Doctor, Result | Camera or gallery, up to 4 photos, notes; then the result |
| Community, one community, one post | Feed, search, join, post with photos, comment, helpful, report, block |
| Money | Money in or out in a few taps, month so far |
| Devices | Find Bluetooth sensors, live reading, save to a batch or animal, type a reading |
| Find an animal | Scan or type a tag; history, safe-to-sell date, add weight or event |
| Calculators, Adviser | List, form, result; question and answer |

Always possible, on any screen: "Working offline", "3 saved on this phone, waiting to send", "Not saved, because…".

## Shared pieces to design once

Buttons (main, second, danger, busy, disabled), text box, number box with unit, choice chips, dropdown, date and time, photo picker, card, key figure with status, status label, table (computer and phone versions), list row, message (good, warning, urgent), tabs and menu, confirm box, empty state, bar chart, line chart, post, comment.

## What to send back

- The Claude Design link, or its exported HTML files
- Colours, fonts and spacing as named values
- The logo, if you make one, as SVG
- Computer and phone versions of the eight main screens

Please keep the labels of form boxes and buttons recognisable, so each one can be matched to what it does. New ideas for screens are welcome: mark them as new, because they need building as well as styling.
