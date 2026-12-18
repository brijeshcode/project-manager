<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full" data-sidebar="{{ \App\Support\Settings::sidebarLayout() }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        @include('layouts._theme-script')

        <title>{{ \App\Support\Settings::appName() }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="h-full font-sans antialiased">
        @php
            $u = auth()->user();
            $client = $u && $u->hasRole('client');
            $money = $u && $u->can('manage-money');
            // [label, route, active pattern, icon, visible]
            $nav = collect([
                ['Dashboard',     'dashboard',             'dashboard',                            'home',        $u && ! $client],
                ['Dashboard',     'portal.dashboard',      'portal.dashboard',                     'home',        $client],
                ['Projects',      'portal.projects',       ['portal.projects', 'portal.project'],  'folder',      $client],
                ['Clients',       'clients.index',         'clients.*',                            'users',       $u && $u->can('manage-clients')],
                ['Projects',      'projects.index',        'projects.*',                           'folder',      $u && ! $client],
                ['Recurring',     'billing.recurring',     ['billing.recurring', 'billing.recurring.*'], 'refresh',     $money],
                ['Invoices',      'invoices.index',        'invoices.*',                           'document',    $money],
                ['Invoices',      'portal.invoices',       ['portal.invoices', 'portal.invoice'],  'document',    $client],
                ['Payments',      'payments.index',        'payments.*',                           'credit-card', $money],
                ['Expenses',      'expenses.index',        'expenses.*',                           'tag',         $money],
                ['Tax',           'tax.index',             'tax.*',                                'document',    $money],
                ['Payments',      'portal.payments',       ['portal.payments', 'portal.payment'],  'credit-card', $client && $u->client?->portalShows('payments')],
                ['Statement',     'portal.statement',      'portal.statement',                     'document',    $client && $u->client?->portalShows('statement')],
                ['Subscriptions', 'portal.subscriptions',  ['portal.subscriptions', 'portal.subscription'], 'refresh', $client],
            ])->filter(fn ($i) => $i[4]);
            $workNav = collect([
                ['My sprint',     'sprints.mine',          'sprints.mine',                         'zap',         $u && ! $client],
                ['Modules',       'work.modules',          'work.modules',                         'folder',      $u && ! $client],
                ['Tasks',         'work.tasks',            'work.tasks',                           'check',       $u && ! $client],
            ])->filter(fn ($i) => $i[4]);
            $settingsNav = collect([
                ['Currencies',    'currencies.index',      'currencies.*',                         'coins',              $money, 'Financial'],
                ['Bank accounts', 'billing.bank-accounts', 'billing.bank-accounts',                'landmark',           $money, 'Financial'],
                ['Expense categories', 'settings.expense-categories', 'settings.expense-categories', 'tags',          $money, 'Financial'],
                ['Task types',    'settings.task-types',   'settings.task-types',                  'sliders-horizontal', $u && $u->can('manage-taxonomy'), 'Project'],
                ['Labels',        'settings.labels',       'settings.labels',                      'tags',               $u && $u->can('manage-taxonomy'), 'Project'],
                ['Team',          'team.index',            'team.*',                               'users',              $u && $u->hasRole('super_admin'), 'General'],
                ['System',        'settings.system',       'settings.system',                      'settings',           $u && $u->can('manage-system'), 'General'],
                ['Profile',       'profile',               'profile',                              'user',               (bool) $u, 'General'],
            ])->filter(fn ($i) => $i[4]);

            $initials = $u ? collect(explode(' ', trim($u->name)))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('') : '?';
        @endphp

        <div x-data="{ open: false, tip: { on: false, text: '', y: 0 },
                    showTip(e) {
                        const el = e.target.closest('[data-tip]');
                        if (! el || document.documentElement.dataset.sidebar !== 'half' || window.innerWidth < 1024) { this.tip.on = false; return; }
                        const r = el.getBoundingClientRect();
                        this.tip = { on: true, text: el.dataset.tip, y: r.top + r.height / 2 };
                    } }" @keydown.escape.window="open = false" class="min-h-full">
            <!-- Mobile backdrop -->
            <div x-show="open" x-transition.opacity @click="open = false"
                 class="sb-backdrop fixed inset-0 z-30 bg-gray-600/75" style="display:none"></div>

            <!-- Sidebar -->
            <aside :class="open && 'sb-open'" @mouseover="showTip($event)" @focusin="showTip($event)" @mouseleave="tip.on = false" @focusout="tip.on = false"
                   class="sb-aside fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r border-slate-200 bg-white dark:border-gray-700 dark:bg-gray-800">
                <!-- Brand -->
                <div class="sb-brand flex h-16 shrink-0 items-center justify-between border-b border-slate-200 px-5 dark:border-gray-700">
                    <div class="flex items-center gap-2.5">
                        @if ($logo = \App\Support\Settings::appLogoUrl())
                            <img src="{{ $logo }}" alt="" class="h-8 w-8 rounded-lg object-contain" data-test="app-logo">
                        @else
                            <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-600 text-white shadow-sm">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v18M3 12h18M5.6 5.6l12.8 12.8M18.4 5.6 5.6 18.4"/>
                                </svg>
                            </span>
                        @endif
                        <span class="sb-label font-display text-lg font-bold tracking-tight text-slate-900 dark:text-white">{{ \App\Support\Settings::appName() }}</span>
                    </div>
                    <button type="button" @click="open = false" class="text-slate-500 lg:hidden dark:text-gray-400" aria-label="Close menu">
                        <x-nav.icon name="x" class="h-6 w-6" />
                    </button>
                    <button type="button" @click="open = false; $store.sidebar.cycle()" class="sb-toggle-head hidden rounded-md p-1.5 text-slate-500 hover:bg-slate-100 lg:inline-flex dark:text-gray-400 dark:hover:bg-gray-700"
                            :title="'Sidebar: ' + $store.sidebar.label[$store.sidebar.mode] + ' (click for ' + $store.sidebar.label[$store.sidebar.next()] + ')'"
                            :aria-label="'Sidebar layout: ' + $store.sidebar.label[$store.sidebar.mode] + '. Switch to ' + $store.sidebar.label[$store.sidebar.next()]" data-test="sidebar-toggle">
                        <x-icon name="panel-left" class="h-5 w-5" />
                    </button>
                </div>

                <!-- Nav -->
                <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-4">
                    <div class="space-y-1">
                        <p class="sb-heading px-3 pb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">Workspace</p>
                        @foreach ($nav as [$label, $route, $pattern, $icon])
                            <x-nav.item :route="$route" :pattern="$pattern" :icon="$icon">{{ $label }}</x-nav.item>
                        @endforeach
                    </div>
                    @if ($workNav->isNotEmpty())
                        <div class="space-y-1" data-test="work-nav">
                            <p class="sb-heading px-3 pb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">Work</p>
                            @foreach ($workNav as [$label, $route, $pattern, $icon])
                                <x-nav.item :route="$route" :pattern="$pattern" :icon="$icon">{{ $label }}</x-nav.item>
                            @endforeach
                        </div>
                    @endif
                    @php $sOpen = $settingsNav->contains(fn ($i) => request()->routeIs($i[2])); @endphp
                    <div class="space-y-1" data-test="settings-nav" x-data="{ s: @js($sOpen) }">
                        <button type="button" @click="s = !s" :aria-expanded="s" class="sb-heading flex w-full items-center justify-between px-3 pb-2 text-xs font-semibold uppercase tracking-wider text-slate-400 hover:text-slate-600">
                            Settings <span class="text-[10px] transition" :class="s && 'rotate-90'">&#9656;</span>
                        </button>
                        <div x-show="s" x-cloak class="space-y-1">
                            @foreach ($settingsNav->values()->groupBy(5) as $grp => $items)
                                <div x-data="{ g: @js($items->contains(fn ($i) => request()->routeIs($i[2]))) }" class="space-y-1">
                                    <button type="button" @click="g = !g" :aria-expanded="g" class="sb-heading flex w-full items-center justify-between px-3 pt-2 text-[11px] font-medium text-slate-400 hover:text-slate-600" data-test="settings-group-{{ Str::slug($grp) }}">
                                        {{ $grp }} <span class="text-[10px] transition" :class="g && 'rotate-90'">&#9656;</span>
                                    </button>
                                    <div x-show="g" x-cloak class="space-y-1">
                                        @foreach ($items as [$label, $route, $pattern, $icon])
                                            <x-nav.item :route="$route" :pattern="$pattern" :icon="$icon">{{ $label }}</x-nav.item>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </nav>

                <!-- User -->
                <div class="border-t border-slate-200 p-3 dark:border-gray-700">
                    <button type="button" @click="$store.sidebar.cycle()" class="sb-toggle-foot mb-2 hidden w-full items-center justify-center rounded-md p-1.5 text-slate-500 hover:bg-slate-100 lg:flex dark:text-gray-400 dark:hover:bg-gray-700"
                            data-tip="Sidebar: Half (click for Mini)" aria-label="Sidebar layout: Half. Switch to Mini" data-test="sidebar-toggle-foot">
                        <x-icon name="panel-left" class="h-5 w-5" />
                    </button>
                    <div x-data="{ menu: false }" class="relative">
                        <button @click="menu = !menu" data-tip="{{ $u?->name }}" aria-label="Account menu" class="sb-user flex w-full items-center gap-3 rounded-lg p-2 text-left hover:bg-slate-100 dark:hover:bg-gray-700">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-100 text-sm font-semibold text-brand-700 dark:bg-blue-900/40 dark:text-blue-300">{{ $initials }}</span>
                            <span class="sb-label min-w-0 flex-1">
                                <span class="block truncate text-sm font-semibold text-slate-900 dark:text-white">{{ $u?->name }}</span>
                                <span class="block truncate text-xs text-slate-500 dark:text-gray-400">{{ $u?->email }}</span>
                            </span>
                        </button>
                        <div x-show="menu" @click.outside="menu = false" x-transition style="display:none"
                             class="sb-usermenu absolute bottom-full left-0 mb-2 w-full rounded-lg border border-slate-200 bg-white p-1 shadow-lg dark:border-gray-700 dark:bg-gray-800">
                            <a href="{{ route('profile') }}" wire:navigate @click="open = false"
                               class="flex items-center gap-2 rounded-md px-3 py-2 text-sm text-slate-700 hover:bg-slate-100 dark:text-gray-300 dark:hover:bg-gray-700">
                                <x-nav.icon name="user" class="h-4 w-4" /> Your profile
                            </a>
                            <button type="button" @click="$store.theme.toggle()" role="switch" :aria-checked="$store.theme.dark"
                                    class="flex w-full items-center justify-between gap-2 rounded-md px-3 py-2 text-sm text-slate-700 hover:bg-slate-100 dark:text-gray-300 dark:hover:bg-gray-700">
                                <span class="flex items-center gap-2">
                                    <x-nav.icon name="moon" class="h-4 w-4" /> Dark mode
                                </span>
                                <span :class="$store.theme.dark ? 'bg-brand-600' : 'bg-slate-300'" class="relative inline-flex h-5 w-9 items-center rounded-full transition">
                                    <span :class="$store.theme.dark ? 'translate-x-4' : 'translate-x-0.5'" class="inline-block h-4 w-4 rounded-full bg-gray-50 shadow transition"></span>
                                </span>
                            </button>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-sm text-slate-700 hover:bg-slate-100 dark:text-gray-300 dark:hover:bg-gray-700">
                                    <x-nav.icon name="logout" class="h-4 w-4" /> Sign out
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                <!-- Half-mode name flyout (fixed so the nav's scroll area cannot clip it) -->
                <div x-show="tip.on" style="display:none" :style="'top:' + tip.y + 'px'" role="tooltip" data-test="sidebar-tip"
                     class="pointer-events-none fixed left-[4.25rem] z-50 -translate-y-1/2 whitespace-nowrap rounded-md bg-slate-900 px-2.5 py-1 text-xs font-medium text-white shadow-lg dark:bg-gray-100 dark:text-gray-900" x-text="tip.text"></div>
            </aside>

            <!-- Main column -->
            <div class="sb-main">
                <!-- Mobile top bar -->
                <header class="sb-topbar sticky top-0 z-20 flex h-16 items-center gap-4 border-b border-slate-200 bg-white px-4 dark:border-gray-700 dark:bg-gray-800">
                    <button @click="open = true" class="btn btn-ghost -ml-2 p-2" aria-label="Open menu">
                        <x-nav.icon name="menu" class="h-6 w-6" />
                    </button>
                    <div class="min-w-0 flex-1 truncate font-display text-lg font-semibold text-slate-900 dark:text-white">
                        @isset($header){{ $header }}@else {{ \App\Support\Settings::appName() }} @endisset
                    </div>
                    <button type="button" @click="$store.sidebar.cycle()" class="hidden rounded-md p-1.5 text-slate-500 hover:bg-slate-100 lg:inline-flex dark:text-gray-400 dark:hover:bg-gray-700"
                            :title="'Sidebar: ' + $store.sidebar.label[$store.sidebar.mode] + ' (click for ' + $store.sidebar.label[$store.sidebar.next()] + ')'"
                            :aria-label="'Sidebar layout: ' + $store.sidebar.label[$store.sidebar.mode] + '. Switch to ' + $store.sidebar.label[$store.sidebar.next()]" data-test="sidebar-toggle-top">
                        <x-icon name="panel-left" class="h-5 w-5" />
                    </button>
                </header>

                <!-- Page -->
                <main class="p-6">
                    <div class="mx-auto max-w-7xl">
                        {{ $slot }}
                    </div>
                </main>
            </div>
        </div>

        <x-ui.toast />

        @livewireScripts
    </body>
</html>
