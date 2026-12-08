# BaladiPick — Project Context

Local delivery-management platform for the Lebanese market. Connects independent
shop owners with delivery drivers (bike / car / pickup), avoiding the high
commissions of international delivery apps.

Author: Abbas Fares. Originally a senior project; now being prepared as a
portfolio piece.

## Stack (verified, not from the old docs)

- **Laravel 12**, PHP ^8.2 — the older documentation says Laravel 11; that is wrong.
- **Blade + Tailwind 4** for all views, compiled by Vite through
  `@tailwindcss/vite`. Bootstrap was removed in Phase 11 — no CSS framework is
  loaded from a CDN, and the only webfont is Archivo from Google Fonts.
- **SQLite** by default (`config/database.php` → `env('DB_CONNECTION', 'sqlite')`).
  Sevalla previously ran MariaDB; the Laravel Cloud deployment uses its managed
  database.
- **Leaflet.js + OpenStreetMap + Nominatim** for maps and geocoding.
- **Pusher** for real-time order state transitions.
- **Resend over plain SMTP** for mail (`smtp.resend.com`) — no composer package;
  Laravel's built-in `smtp` mailer. Defaults to `log` locally, which is how you
  read a registration code without a mailbox.
- **Cloudflare Turnstile** for the bot check on registration and sign-in —
  hand-rolled as `App\Rules\Turnstile`, no package. The rule passes when
  `TURNSTILE_SECRET_KEY` is unset, so a fresh clone and CI need no keys.
- **Deployed on Laravel Cloud** since 2026-12-07. The old note that there is "no
  deployment for now" is obsolete.
- `barryvdh/laravel-dompdf` for PDF reports, `simplesoftwareio/simple-qrcode` for
  pickup QR codes.
- Icons are inline SVG through `<x-icon>`; there is no icon webfont. Read the
  design-system section below before touching any view.

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm install && npm run build
php artisan serve
```

No MySQL required.

**`migrate --seed` now creates only the three read-only demo accounts.**
`UserSeeder` and `ShopSeeder` are commented out of `DatabaseSeeder`: they ship
eight accounts sharing `password123`, which is unacceptable on a public
deployment. With them off, `OrderSeeder` and `PointsSeeder` are no-ops rather
than failures — `Shop::all()` is empty and there is no non-demo admin — and they
stay in the list so re-enabling the two restores everything in one edit.

For writable local accounts, and for Playwright (which creates orders and spends
points), seed the full chain instead:

```bash
php artisan db:seed --class=E2ESeeder
```

`E2ESeeder` calls the old chain in the old order. **The order is load-bearing:**
`ShopSeeder` attaches its shops to `user_id` 2–5, which only lines up when
`UserSeeder` writes first to an empty `users` table, so `DemoSeeder` must run
last.

| Role | Email (all `password123`, via `E2ESeeder`) |
|---|---|
| Admin | `admin@baladipick.com` |
| Shop | `beirut.cafe@baladipick.com` (also `tripoli.market@`, `sidon.bakery@`, `tyre.store@`) |
| Delivery — bike | `ahmed.bike@baladipick.com` |
| Delivery — car | `fatima.car@baladipick.com` |
| Delivery — pickup | `hassan.pickup@baladipick.com` |

Demo accounts (always seeded): `demo.admin@`, `demo.shop@`, `demo.driver@baladipick.com`.

Optional env, both no-ops when unset: `MAIL_*` (Resend; `log` otherwise) and
`TURNSTILE_SITE_KEY` / `TURNSTILE_SECRET_KEY`. A deployment also needs
`schedule:run` every minute for the two daily jobs below.

## Domain model

`users` (role: admin/shop/delivery, `vehicle_type`: bike/car/pickup, `verified`,
`terms_accepted_at`, `subscription_due_at`, `subscription_disabled_at`,
`cancellation_count`, `cooldown_all_until`, `id_document_path`) → `shops`
(lat/lng pin) → `orders` → `payments`, `order_logs`, `notifications`, `settings`.
Alongside: `pending_registrations`, `point_transactions`, `free_point_uses`,
`driver_subscriptions`, `driver_payouts`, `audit_logs`.

### Registration — three steps, and only the last one writes

`pending_registrations` holds the details (hashed password, hashed six-digit
code, 15-minute expiry, 5 attempts) until the code comes back. **No `users` row
and no file on disk exist before that.** The identity document is taken on step
three, which is the only write to `users`. The model is `MassPrunable`; the
daily `model:prune` in `routes/console.php` clears rows older than a day.

`email_verified_at` and `terms_accepted_at` are deliberately **not** fillable —
`AuthController::storeDocument()` stamps them with `forceFill`, for the same
reason `shops.point_balance` is not fillable. They are facts the application
establishes, never something a request may assert about itself.

### What an order costs — flat, with a daily free allowance

**One order costs one point**, whatever it is worth and however far it goes
(`PointsService::POINTS_PER_ORDER`). The old rule — one point per dollar of
delivery fee, `ceil($deliveryCost)` — is **gone**, along with `costOf()`. The
delivery fee no longer passes through the platform, so there is nothing for a
point to be a dollar of. Editing an order therefore never changes its charge;
`updateOrder` has no delta logic any more.

On top of that, **ten free orders a day** per shop (`free_points_per_day`),
through `App\Services\FreePointAllowance`:

- An **allowance, not a balance**. Unused free orders are discarded at the end
  of the shop's day — a stored, accumulating number would let a shop bank
  seventy over a fortnight, and the free tier exists to let a small shop trade.
- Nothing is stored as a count. `free_point_uses` records the orders that *were*
  free (`order_id` unique, `refunded_at` nullable) and "how many are left" is a
  count of today's unrefunded rows.
- The day is the **shop owner's own** — `SetTimezoneMiddleware` has already
  pinned the app timezone to theirs, so `now()->toDateString()` is their date.
- `ShopController::storeOrder` takes the **same `shops` row lock**
  `PointsService::write()` takes, *before* counting the allowance, so the free
  and paid paths serialise and two simultaneous orders cannot both take the
  tenth free use.
- A cancelled free order returns its use (`release()` marks `refunded_at`
  rather than deleting, mirroring how a refunded point is an opposing ledger
  row). A cancelled paid order returns its point as before.

Bought points are unchanged: `shops.point_balance` is a cache,
`point_transactions` is the truth, and a balance is only ever changed by
appending a ledger row, never by editing the number.

### The delivery fee is cash, not revenue

`DeliveryCostCalculator` still computes it and `orders.delivery_cost` still
stores it, but **the client pays it to the driver in cash on delivery**. It does
not pass through the platform and is not deducted from points. It is shown to
the shop at creation and to the driver before accepting. Every view that prints
it says so — `components/order-facts.blade.php` is the canonical block.

Consequence: `driver_payouts` no longer describes anything owed. It is kept as
the historical record of what was settled while the platform did sit in the
middle, and both the driver's earnings screen and the admin driver screen are
labelled "collected", not "earned" or "owed".

### Drivers pay $10 a month

`App\Services\DriverSubscriptionService` is the only thing that may move
`users.subscription_due_at` or `subscription_disabled_at`.
`driver_subscriptions` is append-only, like the point ledger.

- The clock starts at **verification**, not registration
  (`AdminAccountsController::verifyDriver()` → `start()`), so the wait for an
  operator to read an ID costs the driver nothing. `start()` is idempotent — a
  second click cannot grant a second free month.
- **`verified` is not the kill switch.** It means "the operator has seen their
  ID". A late payment sets `subscription_disabled_at` instead, checked in
  `DeliveryController::acceptOrder()`, so paying restores the account without a
  second identity check. Do not conflate the two.
- A new period starts from the later of the current due date and today, so
  paying early keeps time already held and paying late does not buy a month
  already half spent.
- `drivers:enforce-subscriptions` runs nightly, skips demo accounts, and writes
  a `Notification` with `sender_id` null — which is why
  `notifications.sender_id` was made nullable.
- Orders already accepted are never affected; only accepting new ones is blocked.

### Order lifecycle

`available` → `pending` → `in_transit` → `delivered` (or `cancelled`).

Two-factor handover:

1. Driver accepts an order; a **QR code** is generated and the shop scans it to
   confirm the driver collected the goods (`qr_verified`).
2. The client receives an **OTP**, which the driver enters to confirm delivery
   (`delivery_verified`). How the client receives this OTP is still unresolved —
   the shop reads it out; WhatsApp integration is on the roadmap, not built.

Anti-abuse: per-order cancellation counting with a `cooldown_all_until` lockout
on the user; Turnstile and rate limits on the public forms; and no `users` row
until an email address is proven.

## Conventions

- Role gating goes through `App\Http\Middleware\RoleMiddleware` and the
  `OrderPolicy` / `ShopPolicy` policies. Add authorization there, not inline in
  controllers.
- Delivery pricing is centralised in `App\Services\DeliveryCostCalculator`.
  Never recompute a fee inline in a controller or Blade view.
- Real-time events live in `app/Events/` (`OrderAccepted`, `OrderCancelled`,
  `OrderVerified`) and broadcast over Pusher.
- Screenshots live in `../project-docs/screenshots/{landing,shop,delivery,admin}/`,
  outside this repo — `npm run screenshots` writes them there. Never put images
  in the repo root, and never add a `docs/` folder back here.
- **One service owns each piece of state that must not drift.**
  `PointsService` → `shops.point_balance`; `FreePointAllowance` →
  `free_point_uses`; `DriverSubscriptionService` → the two `subscription_*`
  columns. Do not write any of them from a controller.
- **Columns that record a fact the app establishes are not fillable.**
  `point_balance`, `email_verified_at`, `terms_accepted_at`,
  `subscription_due_at`, `subscription_disabled_at` — stamp them with
  `forceFill` so no request can assert them about itself.
- Scheduled work lives in `routes/console.php`: `model:prune` for abandoned
  registrations and `drivers:enforce-subscriptions` nightly.

## The published deployment is read-only in the admin area

**Every admin write route is commented out** in the admin block of
`routes/web.php` — 19 of them, each on its own commented line with the header
above the group explaining why. The GET routes stay, so every screen renders
and the demo tour is intact. A commented route does not resolve, so those URLs
return 404 rather than depending on `auth`, `role:admin` and `DemoReadOnly` all
holding.

Three things are commented out **together** and must be uncommented together:

1. the write routes in `routes/web.php`;
2. the matching forms in `resources/views/admin/` — `route()` throws the moment
   a name stops existing, so each form is commented with an
   `<x-admin-readonly-note>` in its place naming the route to restore;
3. `tests/Feature/AdminOperationsTest.php`, whose 25 tests drive exactly those
   routes. It keeps one live skipped test as a marker. Also commented: one case
   in `DemoAccountTest`, three in `DriverSubscriptionTest`, and two specs in
   `tests/e2e/admin.spec.ts`.

`SecurityHardeningTest::the_admin_write_routes_are_not_published` asserts all 19
by name, so one resurrected by accident fails the build. Controllers, policies
and `password.confirm` are untouched — including
`AdminAccountsController::recordSubscriptionPayment()`, which exists and is
validated but has no route.

## Pricing settings — read this before touching prices

The keys `DeliveryCostCalculator` reads (`*_base_fee`, `*_rate_per_km`,
`*_min_charge`, `*_max_distance`, `fuel_adjustment`) are inserted by the
**settings migrations**, not by `SettingsSeeder`. Bike is $2.00 + $0.30/km, min
$3.00, capped at 10 km; car and pickup are capped at 90 km.

`SettingsSeeder` **creates nothing**. It asserts that every key the application
reads is present and throws if one is missing, so a forgotten migration fails
loudly at seed time instead of silently defaulting at runtime. Add a new setting
to a migration *and* to that list.

An earlier version of this file said `SettingsSeeder` writes a second, parallel
set (`*_base_cost`, `*_per_km_cost`, `shop_profit_percentage`,
`max_cancellation_count`, `cooldown_duration_hours`, `app_timezone`) that no
code reads. **That is out of date — the dead set was removed.** The only place
those names still appear is
`OrderPricingTest::the_seeder_no_longer_writes_a_parallel_set_of_pricing_keys`,
which asserts their absence.

Settings added for the money model, all live:

| Key | Default | Read by |
|---|---|---|
| `free_points_per_day` | 10 | `FreePointAllowance` |
| `driver_subscription_usd` | 10.00 | `DriverSubscriptionService` |
| `driver_subscription_days` | 30 | `DriverSubscriptionService` |
| `point_price_usd` | 1.00 | the shop and admin points screens |

## Roadmap

The project has two goals, in this order: a portfolio piece recruiters can read
and test, and a **live product** where shops buy prepaid *order points* instead
of settling cash per delivery. Phases 9–11 serve the second goal.

| Phase | Scope | Status |
|---|---|---|
| 0 | Run locally, verify all three roles | Done |
| 1 | Repo hygiene — screenshots, dev scripts, `.gitignore` | Done |
| 2 | PHPUnit tests: auth, roles, order lifecycle, QR, OTP, cooldown, pricing | Done |
| 2b | Fix open correctness findings in the delivery/OTP paths | Done |
| 3 | Playwright E2E for the three main flows | Done |
| 4 | GitHub Actions CI — Pint lint, PHPUnit, Playwright | Done |
| 5 | Guest/demo role so recruiters can explore without registering | Done |
| 6 | Abuse shields — rate limiting, upload limits, demo-data reset | Done |
| 7 | Rewrite documentation; README rewritten, screenshots captured by script | Done |
| 9 | Order points — prepaid credit, ledger, spend/refund, block at zero balance | Done |
| 10 | Admin area rework — accounts and money; 17 additions, 5 removals | Done |
| 11 | UI redesign — direction B (Souk), Bootstrap → Tailwind | Done |
| 8 | Cloud hosting — live on Laravel Cloud | Done |
| 12 | Verified registration, Turnstile, terms, flat points + daily free allowance, driver $10/month, read-only admin | Done — 2026-12-07 |
| 13 | Collecting payment for points and the driver fee | Planned — `../project-docs/phases/phase-13-payments-and-topups.md` |

**The UI is in scope.** An earlier rule froze the styling; it was withdrawn on
2026-12-03 and Phase 11 redesigned it under the design system below.

**Phase 8 is done** — the app is deployed on Laravel Cloud, which is what
prompted Phase 12: a public URL changes the threat model, and every piece of
Phase 12 is a response to that. Phase 13 is planned but no code exists; the
options and their trade-offs are written up in
`../project-docs/phases/phase-13-payments-and-topups.md`.

## Design system — read before writing any UI

Design direction **B, "Souk"**, chosen 2026-12-03 from four rendered options.
These are project brand values: apply them rather than the design skills'
defaults.

| Role | Value |
|---|---|
| Navigation rail | `#10261C` cedar · rail text `#D3E2D8` · active `#1C4231` |
| Brand accent | `#0F5132` green — buttons, links, active state |
| Highlight | `#F2C14E` saffron — one emphasis per screen, never a second brand colour |
| Page ground | `#F4F5F1` limestone · surfaces `#FFFFFF` |
| Ink | `#14241B` · secondary `#4E6356` · tertiary `#7F9387` |
| Hairlines | `#DCE3DB` |
| Semantic | good `#0F5132` · warning `#8A6100` · critical `#9E2A2A` |
| Semantic fills | good `#E7F0E9`/`#C8DCCD` · warn `#FCF3DC`/`#EEDCAD` · crit `#F8EAEA`/`#EACFCF` |
| Typeface | **Archivo** (Google Fonts, weights 400/500/600/800) — headings 800 at `-0.03em` |
| Radius | 12px panels and cards · 8px controls and chips |
| Density | comfortable — 15–18px table rows, 26px page padding, 16px on phone |

**The CSS framework is Tailwind.** Bootstrap 5.3 was removed rather than
restyled: the tokens above live in `resources/css/app.css` as Tailwind theme
variables, `public/css/bootstrap.min.css`, `public/css/mobile.css` and the CDN
tags are gone, and Bootstrap Icons was replaced by inline SVG. Do not
reintroduce either. Leaflet, Pusher and the QR/PDF packages are functional, not
styling, and stay.

Non-negotiable, from the global configuration: mobile-first with discrete
breakpoints (never fluid text scaling); mobile navigation is a **side drawer**
over the content, never a header panel expanding downward; **no**
scroll-triggered reveals or `IntersectionObserver` animation; **no** hover
motion — hover and focus are an instant colour change; animation only
one-shot, user-triggered, ≤250ms, on `transform`/`opacity`/colour, never
`transition: all`; touch targets ≥44px; wide tables scroll in their own
container and become stacked label/value rows on phones.

## Working agreement

- All work happens on the `feature/production-rework` branch and is merged to
  `main` only after CI passes.
- **Nothing here is committed or pushed by an agent.** Changes are made, the
  commit text is handed over, and Abbas reviews, stages and pushes. The one
  exception is `../project-docs/`, whose whole purpose is version history.
- **Tests run on GitHub Actions**, not on his machine. Running a focused
  `php artisan test --filter=…` and `pint` locally is fine; the full Playwright
  suite is CI's job.
- Only this folder is pushed. The parent `ISD/` folder holds academic material
  (ERDs, use cases, Balsamiq wireframes, Jira screenshots, the original SQL
  dump) and **must never be pushed**. Planning detail — per-phase scope, open
  questions and acceptance criteria — lives in `../project-docs/`, a local-only
  repo with no remote; the table above is a summary of its `ROADMAP.md`, which
  is authoritative if the two disagree.
