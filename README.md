# BaladiPick

Local delivery management for independent Lebanese shops — their own courier
network instead of an international app's commission.

A shop posts a delivery, a nearby driver with the right vehicle takes it, and
the handover is verified twice: the shop scans the driver's code at pickup, and
the client's code closes the delivery at the door. Neither side can move an
order on its own.

Built as a senior project, now run as a real product. **Shops pay with prepaid
order points**, which is the part that turns it from coursework into something
that can take money.

---

## Running it locally

No MySQL, no Docker, no services. SQLite and two commands.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm install && npm run build
php artisan serve
```

Then open http://127.0.0.1:8000.

### Signing in

The seeded accounts all use the password `password123`:

| Role | Email |
|---|---|
| Operator | `admin@baladipick.com` |
| Shop | `beirut.cafe@baladipick.com` (also `tripoli.market@`, `sidon.bakery@`, `tyre.store@`) |
| Driver — bike | `ahmed.bike@baladipick.com` |
| Driver — car | `fatima.car@baladipick.com` |
| Driver — pickup | `hassan.pickup@baladipick.com` |

The seeded shops are given deliberately uneven balances — one healthy, one
nearly empty, one blocked — because the operator's overview exists to surface
exactly those cases.

### Looking around without an account

The landing page has **three read-only demo accounts**, one per role. They can
open every screen and change nothing: a middleware rejects any write a demo
account attempts, which is what makes them safe to share. `php artisan
demo:reset` puts them back if they ever drift.

---

## What it does

### The order lifecycle

```
available ──▶ pending ──▶ in_transit ──▶ delivered
     │            │
     └────────────┴──▶ cancelled
```

1. **The shop creates an order.** The client is pinned on a map; the distance
   from the shop sets the delivery fee; the fee is charged in points there and
   then.
2. **A driver accepts it.** Only drivers whose vehicle matches, within the range
   that vehicle is priced for, and not serving a cancellation cooldown.
   Accepting mints a QR code.
3. **The shop scans the driver's QR code.** This is what moves the order into
   transit — there is no driver-side confirmation, deliberately. It also mints
   a six-digit code, shown to the shop once, which the shop gives to the client.
4. **The driver enters the client's code.** The order is delivered.

### Order points

One point covers one dollar of delivery fee, rounded up to the next whole
point. The shop buys points up front; the operator credits them against an
external transfer reference.

- `shops.point_balance` is a **cache**. `point_transactions` is the truth.
- A balance only ever moves by appending a ledger row, inside the same
  transaction, under a row lock — so two orders placed at the same instant
  cannot both spend the last point.
- A mistake is corrected by writing an opposing row. Nothing is edited or
  deleted, so any balance can be explained and recomputed.
- Cancelling an order that was never collected returns its points. The refund
  nets off what was already returned, so it cannot pay out twice.
- The driver still collects the **value of the goods** in cash. Points cover the
  delivery fee only.

### The operator's side

Organised around what needs a decision, not around browsing history:

- **Overview** — points sold vs used for a chosen period, accounts at or near
  zero, the verification queue, orders stuck past their threshold, drivers on
  cooldown.
- **Accounts** — one row per shop with its balance, with top-ups, corrections
  and the full ledger behind it.
- **Drivers** — one list with a vehicle filter, plus cooldown release.
- **Money** — the global points ledger, and driver payouts for fees owed out.
- **Trust** — an audit log of every operator action, with old and new values.

Orders are *searched*, not browsed: a list of everything that ever happened is a
log, not something to act on.

---

## How it is built

| Layer | Choice |
|---|---|
| Framework | **Laravel 12**, PHP 8.4 |
| Views | **Blade** with a small component library (`resources/views/components`) |
| Styling | **Tailwind 4** via Vite — 33 kB of CSS, 2 kB of JS, no UI framework |
| Database | **SQLite** by default; MariaDB in the production that was |
| Maps | **Leaflet** + OpenStreetMap tiles, Nominatim for search, OSRM for routes |
| Realtime | **Pusher** for order state changes, skipped entirely when no key is set |
| PDF / QR | `barryvdh/laravel-dompdf`, `simplesoftwareio/simple-qrcode` |
| Tests | **PHPUnit** for the server, **Playwright** for the screens |

### Where the logic lives

- `app/Services/PointsService.php` — the only thing allowed to move a balance.
- `app/Services/DeliveryCostCalculator.php` — the only place a fee is computed.
- `app/Services/OperationsSnapshot.php` — the questions the overview answers.
- `app/Services/AuditLogger.php` — what the operator did, with before and after.
- `app/Http/Middleware/` — role gating, demo read-only, re-authentication for
  money actions.

Pricing settings come from the settings migration, never from a seeder. The
rules are in `CLAUDE.md`, which is the working document for anyone — human or
otherwise — changing this code.

### Design

The interface follows one direction, "Souk": a deep cedar-green navigation
rail, saffron as a single highlight, Archivo at 800 for headings, 12px radii, a
limestone ground. The rules it obeys are not negotiable and are worth stating
because they are unusual:

- Mobile-first with **discrete breakpoints**, never fluid text scaling. Desktop
  reads as a website; a phone reads as an app.
- Mobile navigation is a **side drawer** over the content.
- **No scroll-triggered anything.** Every component renders the moment the page
  arrives.
- **No hover motion.** Hover and focus feedback is an instant colour change.
- Animation is one-shot, user-triggered, ≤250 ms, and limited to `transform`,
  `opacity` and colour. In practice: the drawer, and a live-status dot.
- Touch targets ≥44 px; wide tables scroll in their own container and become
  stacked rows on a phone.

---

## Security

What was found and fixed, because a delivery app holds identity documents,
handover credentials and money:

- **Delivery codes are hashed** with a deadline, and compared with
  `Hash::check`. They used to be six plain-text digits with no expiry, readable
  in any copy of the database, and they travelled in an API response.
- **Identity documents are private.** They are stored off the public disk and
  served through a route that only their owner or the operator can use. The
  route this replaced took a free-form path and read it straight out of
  storage, unauthenticated — `..` segments walked out of the storage directory.
- **No driver-side pickup confirmation.** The route that allowed it moved an
  order into transit without the shop and never minted a client code, so an
  order taking that path could never be delivered.
- **Rate limits** on sign-in (per address *and* per account, cleared by a
  successful sign-in), on registration, and on both handover endpoints.
- **Re-authentication** for every action that moves money or closes an account.
- **Upload limits** — explicit mime list, 4 MB ceiling, and a dimension cap, so
  an image that passes the first two checks cannot be a decompression bomb.

## Testing

```bash
php artisan test        # 217 tests
npm run e2e             # Playwright, three flows plus the responsive rules
./vendor/bin/pint       # formatting
```

The PHPUnit suite covers role boundaries, the order lifecycle, the points
ledger (including concurrency and double-refund), operator actions and their
audit trail, the demo guard, and each closed vulnerability — a test per fix, so
a regression is loud.

`ScreenRendersTest` walks every screen in the application as the role that owns
it. A Blade error only appears when a view is actually compiled, and that is the
cheapest guard there is against a page nobody opened being broken.

Playwright drives the three flows that matter end to end in a browser, plus the
two parts of the design that only exist at phone width: the drawer, and the
promise that the page never scrolls sideways.

CI runs all three on every push.

---

## Where it stands

| Phase | Scope | Status |
|---|---|---|
| 0–2 | Local setup, repo hygiene, PHPUnit suite | Done |
| 2b | Close the open security and correctness findings | Done |
| 3 | Playwright end-to-end coverage | Done |
| 4 | GitHub Actions CI — Pint, PHPUnit, Playwright | Done |
| 5 | Read-only demo accounts | Done |
| 6 | Rate limits, upload limits, demo reset | Done |
| 7 | This documentation | Done |
| 9 | Order points — balance, ledger, spend, refund | Done |
| 10 | Admin area rebuilt around accounts and money | Done |
| 11 | UI redesign — Tailwind, direction "Souk" | Done |
| 8 | Cloud hosting | Deferred — Sevalla was stopped on cost |

Still open, and worth saying plainly:

- **The client never receives their code automatically.** The shop reads it out.
  WhatsApp delivery is the obvious next step and is not built.
- **Top-ups are manual.** No payment gateway; the operator credits points after
  an external transfer. That is a deliberate launch decision, not an oversight.
- **One operator account.** No second admin, no roles within admin.
- **The queue runs synchronously** by default, so nothing ever reaches the
  failed-jobs table locally. A deployed installation needs a real queue.

## Licence

MIT — see [LICENSE](LICENSE).
