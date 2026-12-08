@extends('layouts.app')

@section('title', 'Your identity document')

@section('content')
<div class="mx-auto w-full max-w-xl flex flex-col gap-4">
    <x-ui.page-header title="Your identity document"
                      sub="Step 3 of 3. This creates the account for {{ $pending->email }}." />

    <form action="{{ route('register.document') }}" method="POST" enctype="multipart/form-data"
          class="flex flex-col gap-4">
        @csrf

        <x-ui.panel title="Identity document">
            <x-ui.field label="A photo of your ID" name="id_document" required
                        hint="JPEG, PNG or WebP, up to 4 MB. Only you and the operator can ever see this file.">
                <input type="file" name="id_document" id="id_document" required
                       accept="image/jpeg,image/png,image/webp"
                       class="w-full text-sm text-ink-2 border border-line rounded-control p-2.5
                              file:me-3 file:rounded-control file:border-0 file:bg-brand file:text-brand-ink
                              file:px-3 file:py-2 file:text-sm file:font-semibold">
            </x-ui.field>

            <p class="mt-3 text-xs text-ink-3">
                The operator checks it against the name you gave, then verifies the account — usually
                within two days. You can sign in before then, but
                {{ $pending->role === 'shop' ? 'not create orders' : 'not accept orders' }} until it is done.
            </p>
        </x-ui.panel>

        <div class="flex flex-wrap items-center gap-3">
            <x-ui.button>Finish and create my account</x-ui.button>
        </div>
    </form>
</div>
@endsection
