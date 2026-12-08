@extends('layouts.app')

@section('title', 'Privacy policy')

@section('content')
{{--
    A description of what the application genuinely stores and who can read it,
    traceable to the schema and the controllers. Keep it that way: if a column
    is added that holds something about a person, it belongs on this page.
--}}
<div class="mx-auto w-full max-w-3xl flex flex-col gap-4">
    <x-ui.page-header title="Privacy policy"
                      sub="What BaladiPick stores, why, and who can see it. Last updated 7 December 2026." />

    <x-ui.panel title="What we collect from you">
        <div class="flex flex-col gap-3 text-sm text-ink-2 leading-relaxed">
            <p>When you register, we store your name, email address, phone number, the timezone you
                chose, whether you are a shop or a driver, and — for drivers — your vehicle type. Your
                password is stored only as a cryptographic hash; nobody, including the operator, can
                read it.</p>
            <p>We also store the photograph of the identity document you upload, because verifying who
                is sending and carrying goods is the point of the check.</p>
            <p><strong class="text-ink">Shops</strong> additionally give a shop name, an address and a
                map pin. <strong class="text-ink">Drivers</strong> may add a licence number, and the
                application records the last map position you set on the driver screens so nearby orders
                can be shown.</p>
        </div>
    </x-ui.panel>

    <x-ui.panel title="What we collect about your clients">
        <div class="flex flex-col gap-3 text-sm text-ink-2 leading-relaxed">
            <p>
                A shop creating an order enters the client's name, their phone number, a map pin for the
                delivery address, a description of the goods and their value. Clients do not have
                accounts and never sign in.
            </p>
            <p>
                A shop entering a client's details is responsible for having that client's agreement to
                share them. The driver who accepts the order can see the name, the phone number and the
                pin, because they cannot deliver without them. Nobody else can — not other drivers, not
                other shops.
            </p>
        </div>
    </x-ui.panel>

    <x-ui.panel title="What the application records as you use it">
        <div class="flex flex-col gap-3 text-sm text-ink-2 leading-relaxed">
            <p>
                Each order keeps its distance, delivery fee, vehicle, status and the times it changed
                hands. Each change of status is logged with who made it. Every movement of points is a
                ledger entry. Every action the operator takes on an account is written to an audit log
                with the old value and a reason.
            </p>
            <p>
                The handover codes — the pickup QR and the client's delivery code — are stored only as
                hashes with an expiry, so a copy of the database does not hand over a working code.
            </p>
            <p>
                Your sign-in session is stored on the server with the IP address and browser it came
                from. Cancellation counts and cooldown times are stored on your account.
            </p>
        </div>
    </x-ui.panel>

    <x-ui.panel title="Who can see your identity document">
        <div class="flex flex-col gap-3 text-sm text-ink-2 leading-relaxed">
            <p>
                Identity documents are kept on private storage, never on a public web path. They are
                served only through an authorised route, and only two people can open one:
                <strong class="text-ink">you, and the operator</strong>. A link to your document cannot
                be used by anyone else, even if they have it.
            </p>
        </div>
    </x-ui.panel>

    <x-ui.panel title="Registrations that are never confirmed">
        <div class="flex flex-col gap-3 text-sm text-ink-2 leading-relaxed">
            <p>
                When you start registering, your details wait in a temporary record — not an account —
                until the code we email you comes back. No identity document is uploaded at that stage.
            </p>
            <p>
                If the code is never confirmed, that temporary record is deleted automatically within a
                day and nothing remains. This also means an email address someone else typed by mistake
                never becomes an account.
            </p>
        </div>
    </x-ui.panel>

    <x-ui.panel title="Services we send data to">
        <div class="flex flex-col gap-3 text-sm text-ink-2 leading-relaxed">
            <p>BaladiPick does not sell data and does not run advertising or analytics trackers. It
                relies on a small number of services to work:</p>
            <ul class="list-disc ps-5 space-y-2">
                <li><strong class="text-ink">Resend</strong> delivers our email, so it handles your
                    address and the contents of the messages we send you.</li>
                <li><strong class="text-ink">Cloudflare Turnstile</strong> runs the "confirm you are
                    human" check on the registration and sign-in forms. It sees your IP address.</li>
                <li><strong class="text-ink">OpenStreetMap</strong> and its Nominatim search provide the
                    map tiles and address lookups. A map you open requests tiles from them, and an
                    address you search is sent to them.</li>
                <li><strong class="text-ink">Pusher</strong> carries the live updates that make an order
                    change on screen without reloading. It carries order identifiers and statuses.</li>
                <li><strong class="text-ink">Laravel Cloud</strong> hosts the application and its
                    database.</li>
            </ul>
        </div>
    </x-ui.panel>

    <x-ui.panel title="How long we keep it">
        <div class="flex flex-col gap-3 text-sm text-ink-2 leading-relaxed">
            <p>
                Account details and your identity document are kept while the account exists. Orders,
                point ledger entries, payout records and audit logs are kept after an account closes,
                because they are the record of deliveries that actually happened and money that actually
                moved.
            </p>
            <p>
                Unconfirmed registrations are deleted within a day. Handover codes expire and stop being
                usable well before that.
            </p>
        </div>
    </x-ui.panel>

    <x-ui.panel title="What you can ask for">
        <div class="flex flex-col gap-3 text-sm text-ink-2 leading-relaxed">
            <p>
                You can ask the operator what is held about you, ask for something inaccurate to be
                corrected, ask for a copy of your own data, or ask for your account to be closed. Write
                to
                <a href="mailto:{{ config('mail.from.address') }}"
                   class="font-semibold text-brand">{{ config('mail.from.address') }}</a>
                from the address on the account.
            </p>
            <p>
                Some records cannot be deleted on request — an order that was delivered and the points
                it consumed are the business record of a real transaction, and the audit log exists
                precisely so that it cannot be rewritten.
            </p>
        </div>
    </x-ui.panel>

    <p class="text-sm text-ink-2">
        See also the <a href="{{ route('terms') }}" class="font-semibold text-brand">terms of service</a>.
    </p>
</div>
@endsection
