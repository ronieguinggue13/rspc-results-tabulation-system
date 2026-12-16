<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ $contest->category->name }} · Phase Results
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-full space-y-6 px-4 sm:px-6 lg:px-8">
            <p class="text-sm text-gray-600">{{ $contest->level }} / {{ $contest->language }}</p>
            <x-phase-results-comparison :phases="$phaseComparison" />
            <a href="{{ route('validator.phase.compare.print', $contest) }}" target="_blank" rel="noopener"
               class="inline-block rounded-md border border-indigo-700 px-4 py-2 text-sm font-medium text-indigo-700">
                Print verified phase results
            </a>
            <a href="{{ route('validator.index') }}" class="inline-block rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700">
                Back to validator dashboard
            </a>
        </div>
    </div>
</x-app-layout>
