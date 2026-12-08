Hello {{ $registration->name }},

Here is the code that confirms this email address belongs to you:

    {{ $code }}

Enter it on the page you just left to finish setting up your {{ $registration->role === 'shop' ? 'shop' : 'driver' }} account.

The code expires in {{ \App\Models\PendingRegistration::CODE_LIFETIME_MINUTES }} minutes. If it runs out, ask for a new one on the same page.

If you did not try to register with BaladiPick, you can ignore this email — no account exists until this code is entered, and the request is deleted on its own.

--
BaladiPick — local delivery for Lebanese shops.
