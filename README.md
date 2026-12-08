# BaladiPick

Local delivery management for independent Lebanese shops — their own courier
network instead of an international app's commission.

A shop posts a delivery, a nearby driver with the right vehicle takes it, and
the handover is verified twice: the shop scans the driver's code at pickup, and
the client's code closes the delivery at the door. Neither side can move an
order on its own.

Built as a senior project, now run as a real product and deployed on Laravel
Cloud. **Shops pay with prepaid order points** — one point per order, with ten
free orders a day — and **drivers pay \$10 a month** to keep an active account.
The delivery fee itself is cash the client hands the driver. That money model is
the part that turns it from coursework into something that can take money.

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

`migrate --seed` creates **only the three read-only demo accounts** — one per
role, reachable in one click from the landing page. They open every screen and
change nothing: a middleware rejects any write a demo account attempts, which is
what makes them safe to publish. `php artisan demo:reset` puts them back if they
ever drift.

That is deliberate. The seeder used to ship eight accounts sharing the password
`password123`, which is fine on a laptop and unacceptable on a public
deployment, so `UserSeeder` and `ShopSeeder` are commented out of
`DatabaseSeeder`.

For local development with real, writable accounts — and for the browser tests,
which create orders and spend points — seed the full set instead:

```bash
php artisan db:seed --class=E2ESeeder
```

| Role | Email | Password |
|---|---|---|
| Operator | `admin@baladipick.com` | `password123` |
| Shop | `beirut.cafe@baladipick.com` (also `tripoli.market@`, `sidon.bakery@`, `tyre.store@`) | `password123` |
| Driver — bike | `ahmed.bike@baladipick.com` | `password123` |
| Driver — car | `fatima.car@baladipick.com` | `password123` |
| Driver — pickup | `hassan.pickup@baladipick.com` | `password123` |

The seeded shops are given deliberately uneven balances — one healthy, one
nearly empty, one blocked — because the operator's overview exists to surface
exactly those cases.

### What a deployment needs that a laptop does not

Both are optional locally and the app works without them:

- **Mail**, for the registration code. Resend over plain SMTP, so no extra
  package: `MAIL_MAILER=smtp`, `MAIL_HOST=smtp.resend.com`, `MAIL_PORT=587`,
  `MAIL_USERNAME=resend`, `MAIL_PASSWORD=<Resend API key>`, `MAIL_SCHEME=tls`,
  plus `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME`. With `MAIL_MAILER` unset the
  default is `log`, and the code is written to `storage/logs/laravel.log` —
  which is how you register locally.
- **Cloudflare Turnstile**, the "confirm you are human" check on the
  registration and sign-in forms: `TURNSTILE_SITE_KEY` and
  `TURNSTILE_SECRET_KEY` from a free Cloudflare account. With no secret set the
  check passes and the widget is not rendered, so a fresh clone and CI need no
  Cloudflare keys.
- **A scheduler.** `php artisan schedule:run` every minute drives two daily
  jobs: pruning registrations that were never confirmed, and blocking drivers
  whose monthly fee is overdue.

---

## Registering

Three steps, and only the last one writes anything:

1. **Details** — name, email, phone, timezone, role, vehicle, password, and
   agreement to the terms. This writes a row to `pending_registrations`, which
   is not an account, and emails a six-digit code.
2. **The code.** Fifteen minutes, five attempts, and a resend that invalidates
   the previous code. The row keeps only a hash of it.
3. **The identity document.** This is the first and only write to `users`, and
   the first time anything is put on disk.

The reason for the arrangement is bot registrations. It used to be one POST that
created a `users` row and stored a 4 MB image, with nothing establishing that
the address existed — so anyone able to invent email addresses could fill the
database and the storage volume for free, which is the whole cost of running
this thing. Now an unconfirmed registration is a few hundred bytes that prune
themselves within a day, and a confirmed email address is the price of a row.

Turnstile sits on step one and on sign-in. Rate limits sit on all of it.

## What it does

### The order lifecycle

```
available ──▶ pending ──▶ in_transit ──▶ delivered
     │            │
     └────────────┴──▶ cancelled
```

1. **The shop creates an order.** The client is pinned on a map, and the
   distance from the shop sets the delivery fee the client will hand the driver
   in cash. The order costs the shop one point — or one of the day's ten free
   orders.
2. **A driver accepts it.** Only drivers whose vehicle matches, within the range
   that vehicle is priced for, and not serving a cancellation cooldown.
   Accepting mints a QR code.
3. **The shop scans the driver's QR code.** This is what moves the order into
   transit — there is no driver-side confirmation, deliberately. It also mints
   a six-digit code, shown to the shop once, which the shop gives to the client.
4. **The driver enters the client's code.** The order is delivered.

### Order points

**One order costs one point**, whatever it is worth and however far it goes. On
top of that every shop gets **ten free orders a day**.

A point used to be a dollar of delivery fee, so a long delivery cost more points
than a short one. It is not any more, because the delivery fee no longer passes
through the platform — there is nothing left for a point to be a dollar *of*. A
point is the right to place an order, which is also the only pricing a shop
owner can work out in their head.

The free ten are an **allowance, not a balance**. Whatever is unused at the end
of the shop's day is gone: five left on Monday does not make fifteen on Tuesday.
A balance that accumulated would let a shop bank seventy free orders over a
fortnight and spend them in an afternoon, and the free tier exists to let a
small shop trade, not to be saved up. So nothing is stored as a number —
`free_point_uses` records the orders that *were* free, and "how many are left"
is a count of today's rows, which cannot drift out of step with the orders that
answer it. The day is the shop owner's own, measured in the timezone on their
account.

For the points a shop buys:

- `shops.point_balance` is a **cache**. `point_transactions` is the truth.
- A balance only ever moves by appending a ledger row, inside the same
  transaction, under a row lock — so two orders placed at the same instant
  cannot both spend the last point, or both take the tenth free order.
- A mistake is corrected by writing an opposing row. Nothing is edited or
  deleted, so any balance can be explained and recomputed.
- Cancelling an order that was never collected returns what it cost: a free
  order returns its use to that day's allowance, a paid one returns its point.
  Neither can pay out twice.
- Editing an order never changes what it cost. The cash fee moves with the pin;
  the one point does not.

### What the delivery fee is now

Each order carries a fee calculated from the vehicle and the distance. **The
client pays it to the driver in cash, on delivery.** It does not pass through
BaladiPick, it is not taken from a shop's points, and nothing is owed to the
driver afterwards. The fee is shown to the shop when the order is created and to
the driver before they accept it, so neither agrees to a number they have not
seen. The value of the goods is collected in cash too, and belongs to the shop.

### What drivers pay

**\$10 a month**, due thirty days after the operator verifies their identity
document — so the first month of work is free. An unpaid month stops the account
accepting *new* orders; anything already collected still has to be delivered.

Verification is not withdrawn for a late payment. "The operator has seen their
ID" and "they owe money" are separate facts, kept in separate columns
(`verified` and `subscription_disabled_at`), because overloading the first to
mean the second would force a second identity check every time someone paid
late. Recording the payment lifts the block on its own.

`driver_subscriptions` is append-only, the same discipline as the point ledger.
A nightly `drivers:enforce-subscriptions` does the blocking and tells the driver
why.

### The operator's side

Organised around what needs a decision, not around browsing history:

- **Overview** — points sold vs used for a chosen period, accounts at or near
  zero, the verification queue, orders stuck past their threshold, drivers on
  cooldown.
- **Accounts** — one row per shop with its balance, with top-ups, corrections
  and the full ledger behind it.
- **Drivers** — one list with a vehicle filter, plus cooldown release.
- **Money** — the global points ledger, and the record of driver payouts from
  when the platform still settled fees.
- **Trust** — an audit log of every operator action, with old and new values.

Orders are *searched*, not browsed: a list of everything that ever happened is a
log, not something to act on.

**On the deployed copy the admin area is published read-only.** Every screen
renders and every figure is there to read, but the routes that change
something — topping up a balance, writing a correction, verifying or closing an
account, cancelling an order, changing a price — are **commented out** in the
admin block of `routes/web.php`. The operator actions are the ones with
consequences, and with the application on the open internet the safest thing a
POST route can be is absent: a commented route does not resolve at all, so those
URLs return 404 rather than depending on `auth`, `role:admin` and the demo guard
all holding.

Nothing is deleted. The controllers, policies and re-authentication middleware
are untouched, the forms in `resources/views/admin/` are commented out alongside
their routes with a note saying which route to restore, and
`tests/Feature/AdminOperationsTest.php` is commented out with them.
Uncommenting the three together brings the panel back exactly as it was.
`SecurityHardeningTest` asserts by name that all nineteen are still withheld, so
one resurrected by accident fails the build rather than shipping.

---

## How it is built

| Layer | Choice |
|---|---|
| Framework | **Laravel 12**, PHP ^8.2 (CI runs 8.4) |
| Views | **Blade** with a small component library (`resources/views/components`) |
| Styling | **Tailwind 4** via Vite — 32 kB of CSS, 2 kB of JS, no UI framework |
| Database | **SQLite** by default; a managed database on Laravel Cloud |
| Maps | **Leaflet** + OpenStreetMap tiles, Nominatim for search, OSRM for routes |
| Realtime | **Pusher** for order state changes, skipped entirely when no key is set |
| Mail | **Resend** over plain SMTP — no package, `log` driver locally |
| Bot check | **Cloudflare Turnstile**, hand-rolled validation rule, no package |
| PDF / QR | `barryvdh/laravel-dompdf`, `simplesoftwareio/simple-qrcode` |
| Tests | **PHPUnit** for the server, **Playwright** for the screens |

### Where the logic lives

- `app/Services/PointsService.php` — the only thing allowed to move a balance.
- `app/Services/FreePointAllowance.php` — the ten free orders a day.
- `app/Services/DriverSubscriptionService.php` — the only thing allowed to move
  a driver's due date or block them for non-payment.
- `app/Services/DeliveryCostCalculator.php` — the only place a fee is computed.
- `app/Services/OperationsSnapshot.php` — the questions the overview answers.
- `app/Services/AuditLogger.php` — what the operator did, with before and after.
- `app/Http/Middleware/` — role gating, demo read-only, re-authentication for
  money actions.
- `app/Rules/Turnstile.php` — the bot check, a no-op without a Cloudflare
  secret so a fresh clone still works.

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
- **No account until the email is proven.** Registration is three steps and only
  the last writes to `users` or to disk, so inventing addresses costs a bot
  nothing and gains it nothing. Unconfirmed rows prune themselves within a day.
  The mailed code is hashed with a deadline, the same treatment as the delivery
  code, and gives up after five wrong guesses.
- **Cloudflare Turnstile** on registration and sign-in. Rate limiting only slows
  a bot down; this stops one that cannot solve the challenge.
- **The published admin area has no write routes at all** — see *The operator's
  side* above.
- **No shipped password.** `migrate --seed` creates only the read-only demo
  accounts; the eight accounts that shared `password123` are commented out of
  the seeder and seeded explicitly for local work and for the browser tests.

## Testing

```bash
php artisan test        # 240 tests, 1 skipped
npm run e2e             # Playwright, three flows plus the responsive rules
./vendor/bin/pint       # formatting
```

The one skipped test is `AdminOperationsTest`, which stands as a marker: the 25
tests it held cover the admin write routes and are commented out with them.

The PHPUnit suite covers role boundaries, the order lifecycle, the three-step
registration (including that nothing is written before the code is confirmed),
the points ledger and the daily free allowance, the driver subscription and the
nightly job that enforces it, the demo guard, and each closed vulnerability — a
test per fix, so a regression is loud.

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
| 8 | Cloud hosting — live on Laravel Cloud | Done |
| 12 | Verified registration, Turnstile, flat points, driver fee, read-only admin | Done |
| 13 | Collecting payment for points and the driver fee | Planned — written up in the local planning repo |

Still open, and worth saying plainly:

- **The client never receives their code automatically.** The shop reads it out.
  WhatsApp delivery is the obvious next step and is not built.
- **Nobody can pay inside the app.** Points and the driver's \$10 are both
  arranged with the operator and recorded by hand. The options, with their fraud
  and cost trade-offs, are written up in the local planning repo
  (`../project-docs/phases/phase-13-payments-and-topups.md`, not published);
  none of it is built.
- **The admin area is published read-only** and its write routes are commented
  out, so the deployed copy cannot be operated — administration happens on a
  local checkout with the routes restored.
- **One operator account.** No second admin, no roles within admin.
- **The queue runs synchronously** by default, so nothing ever reaches the
  failed-jobs table locally. Registration mail is sent synchronously for that
  reason.
- **The terms and privacy pages are written from what the code does**, not by a
  lawyer.

## Licence

MIT — see [LICENSE](LICENSE).
