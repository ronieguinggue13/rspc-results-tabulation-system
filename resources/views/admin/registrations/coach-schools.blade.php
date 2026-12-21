<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Team coach schools</h2>
    </x-slot>
    <div class="py-8">
        <div class="mx-auto max-w-3xl space-y-4 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="rounded-md bg-green-50 p-4 text-sm text-green-800" role="status">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-md bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
            @endif
            <section class="rounded-lg bg-white p-6 shadow-sm">
                <p class="text-sm text-gray-600">Each coach has one school across all registrations. Changing it does not change team members' schools.</p>
                @forelse ($names as $name)
                    @php($coach = $schools->get(\App\Models\CoachSchool::key($name)))
                    <form method="POST" action="{{ route('admin.registrations.coach-schools.update', [$contest, $contestant]) }}" class="mt-4 flex flex-wrap items-end gap-3 border-t border-gray-100 pt-4">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="name" value="{{ $name }}">
                        <input type="hidden" name="expected_school" value="{{ $coach?->school }}">
                        <label class="flex-1 text-sm font-medium text-gray-700">{{ $name }} — school
                            <input name="school" value="{{ $coach?->school }}" maxlength="255" class="mt-1 block w-full rounded-md border-gray-300">
                        </label>
                        <button class="rounded-md bg-indigo-700 px-4 py-2 text-sm text-white">Keep this school</button>
                        <button type="submit" name="school" value="" class="rounded-md border border-red-700 px-4 py-2 text-sm text-red-700">Remove school</button>
                    </form>
                @empty
                    <p class="mt-4 text-sm text-gray-500">No team coaches found.</p>
                @endforelse
                <a href="{{ route('admin.registrations.edit', [$contest, $contestant]) }}" class="mt-5 inline-block text-sm font-medium text-indigo-700">Back to team registration</a>
            </section>
        </div>
    </div>
</x-app-layout>
