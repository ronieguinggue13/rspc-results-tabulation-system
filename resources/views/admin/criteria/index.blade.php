<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Scoring criteria</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8" x-data="{ contestType: '' }">
            @if (session('status'))
                <div class="rounded-md bg-green-50 p-4 text-sm text-green-800" role="status">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="rounded-md bg-red-50 p-4 text-sm text-red-800">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="rounded-lg bg-white p-4 shadow-sm">
                <x-contest-type-filter x-model="contestType" />
            </div>
            @foreach ($categories as $category)
                <form method="POST" action="{{ route('admin.criteria.update', $category) }}"
                      data-contest-type="{{ $category->type }}" x-show="!contestType || contestType === $el.dataset.contestType"
                      class="rounded-lg bg-white p-6 shadow-sm">
                    @csrf
                    <div class="mb-4">
                        <h3 class="font-semibold text-gray-900">{{ $category->name }}</h3>
                        <p class="text-sm text-gray-600">{{ ucfirst(str_replace('_', ' ', $category->type)) }} · Criteria must total 100%</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead>
                                <tr class="text-left text-gray-700">
                                    <th class="px-2 py-2">Group</th>
                                    <th class="px-2 py-2">Criterion</th>
                                    <th class="px-2 py-2">Weight %</th>
                                    <th class="px-2 py-2">Max points</th>
                                    <th class="px-2 py-2">Sort</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($category->criteria as $criterion)
                                    <tr>
                                        <td class="px-2 py-2">
                                            <input type="hidden" name="criteria[{{ $loop->index }}][id]" value="{{ $criterion->id }}">
                                            <input type="text" name="criteria[{{ $loop->index }}][group_name]" value="{{ $criterion->group_name }}"
                                                   required class="w-36 rounded-md border-gray-300">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="text" name="criteria[{{ $loop->index }}][name]" value="{{ $criterion->name }}"
                                                   required class="w-52 rounded-md border-gray-300">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" name="criteria[{{ $loop->index }}][weight_percent]" value="{{ $criterion->weight_percent }}"
                                                   min="0" max="100" step="0.01" required class="w-24 rounded-md border-gray-300">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" name="criteria[{{ $loop->index }}][max_points]" value="{{ $criterion->max_points }}"
                                                   min="0.01" max="100000" step="0.01" required class="w-24 rounded-md border-gray-300">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" name="criteria[{{ $loop->index }}][sort]" value="{{ $criterion->sort }}"
                                                   min="0" required class="w-20 rounded-md border-gray-300">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <button type="submit" class="mt-4 rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white">
                        Save criteria
                    </button>
                </form>
            @endforeach
        </div>
    </div>
</x-app-layout>
