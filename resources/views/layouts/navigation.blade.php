<nav x-data="{ open: false }" class="bg-white border-b border-gray-100">
    <!-- Primary Navigation Menu -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex">
                <!-- Logo -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}">
                        <x-application-logo class="block h-9 w-auto fill-current text-gray-800" />
                    </a>
                </div>

                <!-- Navigation Links -->
                <div class="hidden space-x-8 sm:-my-px sm:ms-10 sm:flex">
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                        {{ __('Dashboard') }}
                    </x-nav-link>
                    @role('presenter')
                        <x-nav-link :href="route('public.results.index')" :active="request()->routeIs('public.results.index')">
                            {{ __('Published Results') }}
                        </x-nav-link>
                        <x-nav-link :href="route('public.results.presentation')" :active="request()->routeIs('public.results.presentation')">
                            {{ __('Winners Presentation') }}
                        </x-nav-link>
                    @endrole
                    @role('judge')
                        <x-nav-link :href="route('judge.score-sheets.index')" :active="request()->routeIs('judge.score-sheets.*')">
                            {{ __('Score Sheets') }}
                        </x-nav-link>
                    @endrole
                    @hasanyrole('super_admin|RTWG_admin|tabulator')
                        <x-nav-link :href="route('dashboards.individual')" :active="request()->routeIs('dashboards.individual')">
                            {{ __('Individual Events') }}
                        </x-nav-link>
                        <x-nav-link :href="route('dashboards.group')" :active="request()->routeIs('dashboards.group')">
                            {{ __('Group Events') }}
                        </x-nav-link>
                        <x-nav-link :href="route('dashboards.combined')" :active="request()->routeIs('dashboards.combined')">
                            {{ __('Combined Standings') }}
                        </x-nav-link>
                        <x-nav-link :href="route('dashboards.broadcast-special-awards')" :active="request()->routeIs('dashboards.broadcast-special-awards')">
                            {{ __('Broadcast Special Awards') }}
                        </x-nav-link>
                        <x-nav-link :href="route('dashboards.publishing-special-awards')" :active="request()->routeIs('dashboards.publishing-special-awards')">
                            {{ __('Publishing Special Awards') }}
                        </x-nav-link>
                    @endhasanyrole
                    @hasanyrole('super_admin|RTWG_admin|validator')
                        <x-nav-link :href="route('validator.index')" :active="request()->routeIs('validator.*')">
                            {{ __('Validator') }}
                        </x-nav-link>
                    @endhasanyrole
                    @hasanyrole('super_admin|RTWG_admin')
                        <x-nav-link :href="route('admin.tabulation.index')" :active="request()->routeIs('admin.tabulation.*')">
                            {{ __('Tabulation') }}
                        </x-nav-link>
                        <x-nav-link :href="route('admin.assignments.index')" :active="request()->routeIs('admin.assignments.*') && !request()->routeIs('admin.assignments.by-event*')">
                            {{ __('Assignments') }}
                        </x-nav-link>
                        <x-nav-link :href="route('admin.assignments.by-event')" :active="request()->routeIs('admin.assignments.by-event*')">
                            {{ __('Judges by Event') }}
                        </x-nav-link>
                    @endhasanyrole
                    @hasanyrole('super_admin|RTWG_admin|tabulator')
                        <x-nav-link :href="route('dashboard.school-papers')" :active="request()->routeIs('dashboard.school-papers')">
                            {{ __('School Paper') }}
                        </x-nav-link>
                    @endhasanyrole
                    @hasanyrole('super_admin|RTWG_admin')
                        <x-nav-link :href="route('admin.reports.index')" :active="request()->routeIs('admin.reports.*')">
                            {{ __('Reports') }}
                        </x-nav-link>
                        <x-nav-link :href="route('admin.criteria.index')" :active="request()->routeIs('admin.criteria.*')">
                            {{ __('Criteria') }}
                        </x-nav-link>
                    @endhasanyrole
                    @hasanyrole('super_admin|RTWG_admin|registrar')
                        <x-nav-link :href="route('academy.index')" :active="request()->routeIs('academy.*')">
                            {{ __('Journalism Academy') }}
                        </x-nav-link>
                    @endhasanyrole
                    @role('super_admin')
                        <x-nav-link :href="route('admin.settings.index')" :active="request()->routeIs('admin.settings.*')">
                            {{ __('Settings') }}
                        </x-nav-link>
                    @endrole
                    @if (Auth::user()->hasAnyRole(['super_admin', 'RTWG_admin', 'registrar']))
                        <x-nav-link :href="route('admin.registrations.index')" :active="request()->routeIs('admin.registrations.*')">
                            {{ __('Registrations') }}
                        </x-nav-link>
                        <x-nav-link :href="route('admin.learners.index')" :active="request()->routeIs('admin.learners.*')">
                            {{ __('Learner History') }}
                        </x-nav-link>
                    @endif
                </div>
            </div>

            <!-- Settings Dropdown -->
            <div class="hidden sm:flex sm:items-center sm:ms-6">
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 bg-white hover:text-gray-700 focus:outline-none transition ease-in-out duration-150">
                            <div>{{ Auth::user()->name }}</div>

                            <div class="ms-1">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile.edit')">
                            {{ __('Profile') }}
                        </x-dropdown-link>

                        <!-- Authentication -->
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf

                            <x-dropdown-link :href="route('logout')"
                                    onclick="event.preventDefault();
                                                this.closest('form').submit();">
                                {{ __('Log Out') }}
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center sm:hidden">
                <button @click="open = ! open" class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none focus:bg-gray-100 focus:text-gray-500 transition duration-150 ease-in-out">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden sm:hidden">
        <div class="pt-2 pb-3 space-y-1">
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                {{ __('Dashboard') }}
            </x-responsive-nav-link>
            @hasanyrole('super_admin|RTWG_admin|registrar')
                <x-responsive-nav-link :href="route('academy.index')" :active="request()->routeIs('academy.*')">
                    {{ __('Journalism Academy') }}
                </x-responsive-nav-link>
            @endhasanyrole
            @role('presenter')
                <x-responsive-nav-link :href="route('public.results.index')" :active="request()->routeIs('public.results.index')">
                    {{ __('Published Results') }}
                </x-responsive-nav-link>
                <x-responsive-nav-link :href="route('public.results.presentation')" :active="request()->routeIs('public.results.presentation')">
                    {{ __('Winners Presentation') }}
                </x-responsive-nav-link>
            @endrole
            @hasanyrole('super_admin|RTWG_admin')
                <x-responsive-nav-link :href="route('admin.assignments.by-event')" :active="request()->routeIs('admin.assignments.by-event*')">
                    {{ __('Judges by Event') }}
                </x-responsive-nav-link>
            @endhasanyrole
            @if (Auth::user()->hasAnyRole(['super_admin', 'RTWG_admin', 'registrar']))
                <x-responsive-nav-link :href="route('admin.registrations.index')" :active="request()->routeIs('admin.registrations.*')">
                    {{ __('Registrations') }}
                </x-responsive-nav-link>
                <x-responsive-nav-link :href="route('admin.learners.index')" :active="request()->routeIs('admin.learners.*')">
                    {{ __('Learner History') }}
                </x-responsive-nav-link>
            @endif
            @if (Auth::user()->hasAnyRole(['super_admin', 'RTWG_admin', 'tabulator']))
                <x-responsive-nav-link :href="route('dashboards.broadcast-special-awards')" :active="request()->routeIs('dashboards.broadcast-special-awards')">
                    {{ __('Broadcast Special Awards') }}
                </x-responsive-nav-link>
                <x-responsive-nav-link :href="route('dashboards.publishing-special-awards')" :active="request()->routeIs('dashboards.publishing-special-awards')">
                    {{ __('Publishing Special Awards') }}
                </x-responsive-nav-link>
                <x-responsive-nav-link :href="route('dashboard.school-papers')" :active="request()->routeIs('dashboard.school-papers')">
                    {{ __('School Paper') }}
                </x-responsive-nav-link>
            @endif
        </div>

        <!-- Responsive Settings Options -->
        <div class="pt-4 pb-1 border-t border-gray-200">
            <div class="px-4">
                <div class="font-medium text-base text-gray-800">{{ Auth::user()->name }}</div>
                <div class="font-medium text-sm text-gray-500">{{ Auth::user()->email }}</div>
            </div>

            <div class="mt-3 space-y-1">
                <x-responsive-nav-link :href="route('profile.edit')">
                    {{ __('Profile') }}
                </x-responsive-nav-link>

                <!-- Authentication -->
                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <x-responsive-nav-link :href="route('logout')"
                            onclick="event.preventDefault();
                                        this.closest('form').submit();">
                        {{ __('Log Out') }}
                    </x-responsive-nav-link>
                </form>
            </div>
        </div>
    </div>
</nav>
