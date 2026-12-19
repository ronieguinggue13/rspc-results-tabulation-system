<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">Certificates from attendance</h2></x-slot>
    <div class="py-8"><div class="mx-auto max-w-3xl space-y-4 px-4">
        <a href="{{ route('academy.activities.show', $activity) }}" class="text-sm text-indigo-700">Back to activity</a>
        @if ($errors->any())<div class="rounded-md bg-red-50 p-4 text-red-800"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">{{ $activity->name }}</h3>
            <p class="mt-2 text-sm">{{ $activity->start_date->format('F j, Y') }} – {{ $activity->end_date->format('F j, Y') }} · {{ $activity->venue }}</p>
            <p class="mt-2 text-sm text-gray-600">Only attendees currently included in this activity and marked present on every calendar day are included. Roles are drawn from the Academy roster. The list is checked again when certificates are previewed.</p>
            <p class="mt-2 font-medium">{{ $participants->count() }} eligible attendees</p>
            <ul class="mt-2 list-inside list-disc text-sm">
                @forelse ($participants as $participant)
                    <li>{{ $participant['name'] }} · {{ $participant['participant_type'] }}</li>
                @empty
                    <li>No eligible attendees. Record attendance for every day first.</li>
                @endforelse
            </ul>
        </section>
        <form method="POST" action="{{ route('academy.certificates.activity.print', $activity) }}" class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
            @csrf
            <label class="block text-sm">Certificate wording<textarea name="wording" required rows="3" maxlength="1000" class="mt-1 block w-full rounded-md border-gray-300">{{ old('wording', 'In recognition of participation in') }}</textarea></label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block text-sm">Signatory name<input name="signatory_name" required maxlength="150" value="{{ old('signatory_name') }}" class="mt-1 block w-full rounded-md border-gray-300"></label>
                <label class="block text-sm">Signatory title<input name="signatory_title" required maxlength="150" value="{{ old('signatory_title') }}" class="mt-1 block w-full rounded-md border-gray-300"></label>
                <label class="block text-sm">Second signatory name (optional)<input name="second_signatory_name" maxlength="150" value="{{ old('second_signatory_name') }}" class="mt-1 block w-full rounded-md border-gray-300"></label>
                <label class="block text-sm">Second signatory title (optional)<input name="second_signatory_title" maxlength="150" value="{{ old('second_signatory_title') }}" class="mt-1 block w-full rounded-md border-gray-300"></label>
            </div>
            <button type="submit" class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white" @disabled($participants->isEmpty())>Preview certificates</button>
        </form>
    </div></div>
</x-app-layout>
