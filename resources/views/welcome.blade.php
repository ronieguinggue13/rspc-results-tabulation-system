<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>RSPC Tabulation</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-gray-900">
    <main class="mx-auto flex min-h-screen max-w-5xl items-center px-6 py-12">
        <section class="w-full overflow-hidden rounded-2xl bg-white shadow-xl">
            <div class="grid md:grid-cols-2">
                <div class="p-8 sm:p-12">
                    <p class="text-sm font-semibold uppercase tracking-widest text-indigo-700">
                        Regional Schools Press Conference
                    </p>
                    <h1 class="mt-3 text-4xl font-bold tracking-tight text-gray-950">RSPC Tabulation</h1>
                    <p class="mt-5 max-w-md text-base leading-7 text-gray-600">
                        Registration, scoring, validation, results, and official tabulation for the RSPC event.
                    </p>

                    <div class="mt-8 flex flex-wrap gap-3">
                        @auth
                            <a href="{{ route('dashboard') }}"
                               class="rounded-md bg-indigo-700 px-5 py-3 text-sm font-semibold text-white shadow-sm hover:bg-indigo-800">
                                Open dashboard
                            </a>
                        @else
                            <a href="{{ route('login') }}"
                               class="rounded-md bg-indigo-700 px-5 py-3 text-sm font-semibold text-white shadow-sm hover:bg-indigo-800">
                                Log in
                            </a>
                        @endauth
                        <a href="{{ route('public.results.index') }}"
                           class="rounded-md border border-gray-300 px-5 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                            View public results
                        </a>
                        @role('presenter')
                            <a href="{{ route('public.results.presentation') }}"
                               class="rounded-md border border-gray-300 px-5 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                                Winners presentation
                            </a>
                        @endrole
                    </div>
                </div>
                <div class="flex min-h-72 items-center justify-center bg-indigo-700 p-10 text-white md:min-h-full">
                    <div class="text-center">
                        <div class="mx-auto flex h-28 w-28 items-center justify-center rounded-full border-4 border-white/40 text-5xl font-bold">
                            RSPC
                        </div>
                        <p class="mt-6 text-sm font-medium uppercase tracking-widest text-indigo-100">Results Tabulation System</p>
                    </div>
                </div>
            </div>
        </section>
    </main>
</body>
</html>
