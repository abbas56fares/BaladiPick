@extends('layouts.app')

@section('title', 'Settings')

@section('content')
<x-ui.page-header title="Settings" sub="Your details, your vehicle, and where you usually start from." />

<form action="{{ route('delivery.settings.update') }}" method="POST" class="flex flex-col gap-4">
    @csrf

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:items-start">
        <div class="flex flex-col gap-4">
            <x-ui.panel title="Your details">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Name" name="name" required class="sm:col-span-2">
                        <x-ui.input name="name" value="{{ old('name', $user->name) }}" required />
                    </x-ui.field>

                    <x-ui.field label="Email" name="email" required>
                        <x-ui.input type="email" name="email" value="{{ old('email', $user->email) }}" required />
                    </x-ui.field>

                    <x-ui.field label="Phone" name="phone" required hint="Shops call this number.">
                        <x-ui.input name="phone" value="{{ old('phone', $user->phone) }}" required />
                    </x-ui.field>
                </div>
            </x-ui.panel>

            <x-ui.panel title="Your vehicle">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Vehicle" name="vehicle_type" required
                                hint="Decides which orders you are offered and how far they can be.">
                        <x-ui.select name="vehicle_type" required>
                            @foreach (['bike', 'car', 'pickup'] as $type)
                                <option value="{{ $type }}" @selected(old('vehicle_type', $user->vehicle_type) === $type)>
                                    {{ ucfirst($type) }} — up to {{ \App\Services\DeliveryCostCalculator::getMaxDistance($type) }} km
                                </option>
                            @endforeach
                        </x-ui.select>
                    </x-ui.field>

                    <x-ui.field label="Licence number" name="license_number"
                                hint="The operator checks this against your document.">
                        <x-ui.input name="license_number" value="{{ old('license_number', $user->license_number) }}" />
                    </x-ui.field>
                </div>
            </x-ui.panel>

            <x-ui.panel title="Your account">
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <dt class="text-xs text-ink-3">Verification</dt>
                        <dd>
                            @if ($user->verified)
                                <x-ui.chip tone="good">Verified</x-ui.chip>
                            @else
                                <x-ui.chip tone="warn">Waiting on the operator</x-ui.chip>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-ink-3">Cancellations</dt>
                        <dd class="font-bold tnum">{{ $user->cancellation_count ?? 0 }}</dd>
                    </div>
                </dl>

                <div class="mt-4 flex flex-wrap gap-2">
                    <x-ui.button :href="route('delivery.change-password')" variant="ghost" size="sm" icon="key">
                        Change password
                    </x-ui.button>

                    @if ($user->id_document_path)
                        <x-ui.button :href="route('documents.show', $user)" variant="ghost" size="sm" icon="eye" target="_blank">
                            My ID document
                        </x-ui.button>
                    @endif
                </div>
            </x-ui.panel>
        </div>

        <x-ui.panel title="Where you usually start">
            <x-map-picker id="driver-base"
                          :lat="old('latitude', $user->latitude)"
                          :lng="old('longitude', $user->longitude)"
                          label="Your usual base"
                          hint="Optional. Used to orient the map when you open it — it does not restrict which orders you see." />
        </x-ui.panel>
    </div>

    <div>
        <x-ui.button icon="check">Save the settings</x-ui.button>
    </div>
</form>
@endsection
