@extends('layouts.app')

@section('title', 'Terms of service')

@section('content')
{{--
    Written from what the application actually does, so that it stays true as
    long as the code it describes does. Anything that changes the rules below —
    the points arithmetic, the driver fee, the cooldown — should change this
    page in the same commit.

    The contact address is read from the mail configuration rather than typed in,
    so it is always the address BaladiPick actually sends from.
--}}
<div class="mx-auto w-full max-w-3xl flex flex-col gap-4">
    <x-ui.page-header title="Terms of service"
                      sub="The agreement between you and BaladiPick. Last updated 7 December 2026." />

    <x-ui.panel title="Who this is between">
        <div class="flex flex-col gap-3 text-sm text-ink-2 leading-relaxed">
            <p>
                BaladiPick is a delivery-management platform operated by a single operator. It connects
                shops that need something delivered with independent drivers who deliver it. We are not
                a party to the delivery itself: the shop decides what is sent, the driver decides which
                orders to accept, and the client receives the goods.
            </p>
            <p>
                Using the platform as a shop or as a driver means you accept these terms. If you do not
                accept them, do not register.
            </p>
        </div>
    </x-ui.panel>

    <x-ui.panel title="Your account">
        <div class="flex flex-col gap-3 text-sm text-ink-2 leading-relaxed">
            <p>
                You must give a real email address, which we confirm with a code before an account is
                created, and a real phone number. You must upload a photograph of an identity document;
                the operator checks it against the name you gave and verifies the account, usually
                within two days. Until the account is verified, a shop cannot create orders and a driver
                cannot accept them.
            </p>
            <p>
                One person, one account. Keep your password to yourself: anything done from your account
                is treated as done by you.
            </p>
            <p>
                The operator may disable or close an account that abuses the platform, gives false
                identity details, or does not pay what it owes. A reason is recorded every time this
                happens.
            </p>
        </div>
    </x-ui.panel>

    <x-ui.panel title="What shops pay — order points">
        <div class="flex flex-col gap-3 text-sm text-ink-2 leading-relaxed">
            <p>
                Shops pay for the platform with prepaid <strong class="text-ink">order points</strong>.
                Creating one order costs one point, whatever the distance, the vehicle or the delivery
                fee.
            </p>
            <p>
                Every shop gets <strong class="text-ink">ten free points a day</strong>. Free points are
                a daily allowance, not a balance: whatever is left at the end of your day is not carried
                over, and the next day starts at ten again. The day is measured in the timezone set on
                your account. Once the ten are used, each further order that day costs one bought point.
            </p>
            <p>
                Bought points are credit for using this platform. They are not money, they do not earn
                interest, and they cannot be exchanged back for cash. If an order is cancelled before a
                driver has collected the goods, its point is returned — a free use returns to that day's
                allowance, and a bought point returns to your balance.
            </p>
            <p>
                Every movement of points is recorded in a ledger the operator cannot edit. A mistake is
                corrected by recording an opposing entry, so the history of your balance always explains
                itself.
            </p>
        </div>
    </x-ui.panel>

    <x-ui.panel title="What drivers pay">
        <div class="flex flex-col gap-3 text-sm text-ink-2 leading-relaxed">
            <p>
                Drivers pay <strong class="text-ink">$10 a month</strong> to keep an active account. The
                first payment is due thirty days after the operator verifies your identity document, so
                your first month of work is free.
            </p>
            <p>
                If the month's $10 is not paid, the account stops being able to accept new orders until
                it is. Orders you have already accepted are unaffected — finish them. Your verification
                is not withdrawn: paying restores the account immediately, with no second identity check.
            </p>
            <p>
                Payment is arranged with the operator and recorded by hand. In-app payment is planned but
                does not exist yet.
            </p>
        </div>
    </x-ui.panel>

    <x-ui.panel title="The delivery fee">
        <div class="flex flex-col gap-3 text-sm text-ink-2 leading-relaxed">
            <p>
                Each order shows a delivery fee, calculated from the vehicle and the distance between the
                shop and the client. <strong class="text-ink">The client pays that fee to the driver in
                cash, on delivery.</strong> It does not pass through BaladiPick, and it is not taken from
                a shop's points.
            </p>
            <p>
                The value of the goods is also collected from the client in cash and belongs to the shop.
                BaladiPick does not hold, transfer or guarantee either amount. A dispute about cash is
                between the shop, the driver and the client.
            </p>
            <p>
                The fee is shown to the shop when the order is created and to the driver before they
                accept it, so neither is agreeing to a number they have not seen.
            </p>
        </div>
    </x-ui.panel>

    <x-ui.panel title="Deliveries and the handover">
        <div class="flex flex-col gap-3 text-sm text-ink-2 leading-relaxed">
            <p>
                A driver who accepts an order is shown a QR code; the shop scans it to confirm the goods
                were collected. The client is then given a six-digit code, which the driver enters to
                confirm the delivery. Neither code is stored in a readable form, and a driver cannot
                confirm their own collection.
            </p>
            <p>
                A driver who accepts an order and then cancels it is put on a cooldown during which they
                cannot accept new orders. The cooldown gets longer with each cancellation, because an
                order dropped late is an order the shop has to start again.
            </p>
            <p>
                Shops must describe what is being sent honestly. Do not send anything illegal, anything
                dangerous, or anything a driver on the chosen vehicle cannot reasonably carry. Drivers
                may refuse or return goods that do not match the order.
            </p>
        </div>
    </x-ui.panel>

    <x-ui.panel title="What we do not promise">
        <div class="flex flex-col gap-3 text-sm text-ink-2 leading-relaxed">
            <p>
                The platform is provided as it is. We do not promise that a driver will be available for
                any given order, that a delivery will arrive within any particular time, or that the
                service will be uninterrupted. Maps and distances come from OpenStreetMap and are
                estimates.
            </p>
            <p>
                BaladiPick is not liable for loss, damage or delay to goods, for cash handled between a
                shop, a driver and a client, or for the conduct of a shop or a driver. Our
                responsibility is the platform: keeping the record of orders, points and verifications
                accurate.
            </p>
        </div>
    </x-ui.panel>

    <x-ui.panel title="Closing your account, and changes to these terms">
        <div class="flex flex-col gap-3 text-sm text-ink-2 leading-relaxed">
            <p>
                You can ask the operator to close your account at any time. A shop holding bought points
                must settle the balance first, because closing an account does not convert points to
                cash. Order and ledger history is kept after closure as the business record of deliveries
                that happened.
            </p>
            <p>
                These terms may change as the platform does. The date at the top of this page is when it
                was last updated; continuing to use BaladiPick after a change means accepting it.
            </p>
            <p>
                Questions about these terms go to the operator at
                <a href="mailto:{{ config('mail.from.address') }}"
                   class="font-semibold text-brand">{{ config('mail.from.address') }}</a>.
            </p>
        </div>
    </x-ui.panel>

    <p class="text-sm text-ink-2">
        See also the <a href="{{ route('privacy') }}" class="font-semibold text-brand">privacy policy</a>.
    </p>
</div>
@endsection
