{{--
    The Cloudflare Turnstile widget.

    Renders nothing at all when no site key is configured, so a local clone and
    CI get working forms without Cloudflare credentials. `App\Rules\Turnstile`
    makes the matching decision on the server: no secret, no check.

    The widget is usually invisible — most people never see anything here, which
    is why there is no heading or explanation around it.
--}}
@if (filled(config('services.turnstile.site_key')))
    <div>
        <div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.site_key') }}" data-theme="light"></div>

        @error('cf-turnstile-response')
            <p class="mt-1.5 text-xs text-crit font-medium">{{ $message }}</p>
        @enderror
    </div>

    @once
        @push('scripts')
            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
        @endpush
    @endonce
@endif
