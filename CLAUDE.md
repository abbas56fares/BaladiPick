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
  Production previously ran MariaDB on Sevalla.
- **Leaflet.js + OpenStreetMap + Nominatim** for maps and geocoding.
- **Pusher** for real-time order state transitions.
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

No MySQL required. All seeded accounts use password `password123`:

| Role | Email |
|---|---|
| Admin | `admin@baladipick.com` |
| Shop | `beirut.cafe@baladipick.com` (also `tripoli.market@`, `sidon.bakery@`, `tyre.store@`) |
| Delivery — bike | `ahmed.bike@baladipick.com` |
| Delivery — car | `fatima.car@baladipick.com` |
| Delivery — pickup | `hassan.pickup@baladipick.com` |

## Domain model

`users` (role: admin/shop/delivery, `vehicle_type`: bike/car/pickup, `verified`,
`cancellation_count`, `cooldown_all_until`, `id_document_path`) → `shops`
(lat/lng pin) → `orders` → `payments`, `order_logs`, `notifications`, `settings`.

Shops pay with prepaid **order points**: `shops.point_balance` plus an append-only
`point_transactions` ledger. One point = one dollar of delivery fee; an order
debits `ceil($deliveryCost)` from `DeliveryCostCalculator`. `payments` keeps its
job — the goods value, cash on delivery. A balance is only ever changed by
writing a ledger row, never by editing the number.

**Order lifecycle:** `available` → `pending` → `in_transit` → `delivered`
(or `cancelled`).

Two-factor handover:
1. Driver accepts an order; a **QR code** is generated and the shop scans it to
   confirm the driver collected the goods (`qr_verified`).
2. The client receives an **OTP**, which the driver enters to confirm delivery
   (`delivery_verified`). How the client receives this OTP is still unresolved —
   WhatsApp integration is on the roadmap but not built.

Anti-abuse already present: per-order cancellation counting plus a
`cooldown_all_until` lockout on the user.

## Conventions

- Role gating goes through `App\Http\Middleware\RoleMiddleware` and the
  `OrderPolicy` / `ShopPolicy` policies. Add authorization there, not inline in
  controllers.
- Delivery pricing is centralised in `App\Services\DeliveryCostCalculator`.
  Never recompute a fee inline in a controller or Blade view.
- Real-time events live in `app/Events/` (`OrderAccepted`, `OrderCancelled`,
  `OrderVerified`) and broadcast over Pusher.
- Screenshots live in `docs/screenshots/{landing,shop,delivery,admin}/`.
  Never put images in the repo root.

## Pricing settings — read this before touching prices

The keys `DeliveryCostCalculator` reads (`*_base_fee`, `*_rate_per_km`,
`*_min_charge`, `*_max_distance`, `fuel_adjustment`) are inserted by the
**settings migration** (`2025_01_03_000001_create_settings_table.php`), not by
`SettingsSeeder`. Bike is $2.00 + $0.30/km, min $3.00, capped at 10 km; car and
pickup are capped at 90 km.

`SettingsSeeder` writes a second, parallel set (`*_base_cost`, `*_per_km_cost`,
`shop_profit_percentage`, `max_cancellation_count`, `cooldown_duration_hours`,
`app_timezone`) that **no code reads**. It is dead configuration and misleads
anyone who reads the seeder to understand pricing. `OrderPricingTest` fails
loudly if either set is renamed.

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
| 8 | Cloud hosting — go live (Sevalla was stopped, it was too expensive) | Deferred — last, gated on 9–11 |

**The UI is in scope.** An earlier rule froze the styling; it was withdrawn on
2026-12-03 and Phase 11 redesigned it under the design system below. Hosting
(Phase 8) is the only phase left, and is deliberately deferred.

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

- All work happens on the `feature/maintenance` branch and is merged to `main`
  only after CI passes.
- Only this folder is pushed. The parent `ISD/` folder holds academic material
  (ERDs, use cases, Balsamiq wireframes, Jira screenshots, the original SQL
  dump) and **must never be pushed**. Planning detail — per-phase scope, open
  questions and acceptance criteria — lives in `../project-docs/`, a local-only
  repo with no remote; the table above is a summary of its `ROADMAP.md`, which
  is authoritative if the two disagree.
