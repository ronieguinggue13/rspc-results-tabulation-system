<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">Academy certificates of participation</h2></x-slot>
    <div class="py-8"><div class="mx-auto max-w-3xl space-y-4 px-4">
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">Certificates from activity attendance</h3>
            <p class="mt-2 text-sm text-gray-600">Automatically includes current activity attendees marked present on every day.</p>
            <ul class="mt-3 space-y-2">
                @forelse ($activities as $activity)
                    <li><a class="text-indigo-700" href="{{ route('academy.certificates.activity', $activity) }}">{{ $activity->name }} · {{ $activity->start_date->format('M j, Y') }} – {{ $activity->end_date->format('M j, Y') }}</a></li>
                @empty
                    <li class="text-sm text-gray-600">No activities yet. Create one from Academy activities.</li>
                @endforelse
            </ul>
        </section>
        <p class="text-sm text-gray-600">For a manual batch, enter up to 100 names, one per line. Each batch uses the same role and event details. Names and details are not saved as academy enrollment.</p>
        @if ($errors->any())<div class="rounded-md bg-red-50 p-4 text-red-800"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ route('academy.certificates.print') }}" class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
            @csrf
            <label class="block text-sm">Participants, one name per line
                <textarea name="participants" required rows="5" maxlength="15000" class="mt-1 block w-full rounded-md border-gray-300">{{ old('participants') }}</textarea>
            </label>
            <label class="block text-sm">Role
                <select name="role" required class="mt-1 block w-full rounded-md border-gray-300">
                    <option value="">Select a role</option>
                    @foreach ($roles as $role)<option value="{{ $role }}" @selected(old('role') === $role)>{{ $role }}</option>@endforeach
                </select>
            </label>
            <label class="block text-sm">Activity
                <input name="activity" required maxlength="200" value="{{ old('activity', 'Caraga Regional Journalism Academy') }}" class="mt-1 block w-full rounded-md border-gray-300">
            </label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block text-sm">Start date<input type="date" name="start_date" required value="{{ old('start_date') }}" class="mt-1 block w-full rounded-md border-gray-300"></label>
                <label class="block text-sm">End date<input type="date" name="end_date" required value="{{ old('end_date') }}" class="mt-1 block w-full rounded-md border-gray-300"></label>
            </div>
            <label class="block text-sm">Venue<input name="venue" required maxlength="200" value="{{ old('venue') }}" class="mt-1 block w-full rounded-md border-gray-300"></label>
            <label class="block text-sm">Certificate wording
                <textarea name="wording" required rows="3" maxlength="1000" class="mt-1 block w-full rounded-md border-gray-300">{{ old('wording', 'In recognition of participation in') }}</textarea>
            </label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block text-sm">Signatory name<input name="signatory_name" required maxlength="150" value="{{ old('signatory_name') }}" class="mt-1 block w-full rounded-md border-gray-300"></label>
                <label class="block text-sm">Signatory title<input name="signatory_title" required maxlength="150" value="{{ old('signatory_title') }}" class="mt-1 block w-full rounded-md border-gray-300"></label>
                <label class="block text-sm">Second signatory name (optional)<input name="second_signatory_name" maxlength="150" value="{{ old('second_signatory_name') }}" class="mt-1 block w-full rounded-md border-gray-300"></label>
                <label class="block text-sm">Second signatory title (optional)<input name="second_signatory_title" maxlength="150" value="{{ old('second_signatory_title') }}" class="mt-1 block w-full rounded-md border-gray-300"></label>
            </div>
            <button type="submit" class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">Preview certificates</button>
        </form>
    </div></div>
</x-app-layout>
