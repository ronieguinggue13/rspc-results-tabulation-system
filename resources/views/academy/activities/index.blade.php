<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">Academy activities</h2></x-slot>
    <div class="py-8"><div class="mx-auto max-w-4xl space-y-4 px-4">
        <a href="{{ route('academy.index') }}" class="text-sm text-indigo-700">Caraga Regional Journalism Academy</a>
        @if (session('status'))<p class="rounded-md bg-green-50 p-4 text-green-800">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="rounded-md bg-red-50 p-4 text-red-800"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">Current activity</h3>
            @php
                $current = $activities->firstWhere('id', $currentId);
            @endphp
            @if ($current)
                <a class="mt-2 inline-block text-indigo-700" href="{{ route('academy.activities.show', $current) }}">{{ $current->name }} · {{ $current->start_date->format('M j, Y') }} – {{ $current->end_date->format('M j, Y') }}</a>
            @else
                <p class="mt-2 text-sm text-gray-600">No current activity. Create an activity to begin.</p>
            @endif
        </section>
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">Create activity, seminar, event or cliniquing</h3>
            <p class="mt-2 text-sm text-gray-600">New activities become current and include the live Academy cliniquing and TWG roster. Each calendar day in the date range is an attendance day.</p>
            <form method="POST" action="{{ route('academy.activities.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2">
                @csrf
                <label class="text-sm">Activity name<input name="name" required maxlength="200" value="{{ old('name') }}" class="mt-1 block w-full rounded-md border-gray-300"></label>
                <label class="text-sm">Venue<input name="venue" required maxlength="200" value="{{ old('venue') }}" class="mt-1 block w-full rounded-md border-gray-300"></label>
                <label class="text-sm">Start date<input type="date" name="start_date" required value="{{ old('start_date') }}" class="mt-1 block w-full rounded-md border-gray-300"></label>
                <label class="text-sm">End date<input type="date" name="end_date" required value="{{ old('end_date') }}" class="mt-1 block w-full rounded-md border-gray-300"></label>
                <div><button class="rounded-md bg-indigo-700 px-4 py-2 text-sm text-white">Create activity</button></div>
            </form>
        </section>
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h3 class="font-semibold">All activities</h3>
            <ul class="mt-3 space-y-2">
                @forelse ($activities as $activity)
                    <li><a class="text-indigo-700" href="{{ route('academy.activities.show', $activity) }}">{{ $activity->name }} · {{ $activity->start_date->format('M j, Y') }} – {{ $activity->end_date->format('M j, Y') }}</a>@if ($currentId === $activity->id) <span class="text-sm text-gray-600">(current)</span>@endif</li>
                @empty
                    <li class="text-sm text-gray-600">No activities yet.</li>
                @endforelse
            </ul>
        </section>
    </div></div>
</x-app-layout>
