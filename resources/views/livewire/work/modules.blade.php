<div data-test="work-modules">
    <x-ui.page-header title="Modules" subtitle="Open modules across your projects.">
        <x-slot name="actions">
            <div class="inline-flex rounded-lg border border-slate-200 text-sm dark:border-gray-700" role="group" aria-label="Status">
                @foreach (['all' => 'Any status', 'published' => 'Published', 'draft' => 'Draft'] as $key => $label)
                    <button type="button" wire:click="$set('status', '{{ $key }}')" aria-pressed="{{ $status === $key ? 'true' : 'false' }}" data-test="status-{{ $key }}"
                        @class(['px-3 py-1.5 font-medium first:rounded-l-lg last:rounded-r-lg', 'bg-brand-600 text-white' => $status === $key, 'text-slate-600 hover:bg-slate-50 dark:text-gray-300 dark:hover:bg-gray-700' => $status !== $key])>{{ $label }} <span class="ml-1 tabular-nums opacity-70" data-test="count-{{ $key }}">{{ $counts[$key] }}</span></button>
                @endforeach
            </div>
        </x-slot>
    </x-ui.page-header>

    @forelse ($modules as $m)
        @php $open = $m->tasks->filter(fn ($t) => $t->column?->stage !== 'done')->count(); @endphp
        <x-ui.card padding="p-0" class="mb-3" wire:key="module-{{ $m->id }}" data-test="module-row">
            <div x-data="{ open: false }">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
                    <button type="button" @click="open = !open" :aria-expanded="open" class="text-slate-400 hover:text-slate-600" aria-label="Toggle tasks">
                        <svg class="h-4 w-4 transition-transform" :class="open && 'rotate-90'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" /></svg>
                    </button>
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('modules.show', [$m->project, $m]) }}" wire:navigate class="font-semibold text-slate-900 hover:text-brand-600 dark:text-white">{{ $m->name }}</a>
                        <p class="text-xs text-slate-500 dark:text-gray-400">{{ $m->project->name }}</p>
                    </div>
                    <x-ui.badge :color="\App\Models\Module::STATUS_COLORS[$m->work_status] ?? 'slate'">{{ \App\Models\Module::STATUS_LABELS[$m->work_status] ?? $m->work_status }}</x-ui.badge>
                    <x-ui.progress :pct="$progress->forModule($m)" class="w-40" />
                    <span class="text-xs tabular-nums text-slate-500 dark:text-gray-400">{{ $open }} open {{ \Illuminate\Support\Str::plural('task', $open) }}</span>
                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs tabular-nums text-slate-600 dark:bg-gray-700 dark:text-gray-300" title="Tasks shown for this filter" data-test="module-count">{{ $m->tasks->count() }} {{ ['all' => '', 'published' => 'published', 'draft' => 'draft'][$status] }} {{ \Illuminate\Support\Str::plural('task', $m->tasks->count()) }}</span>
                </div>
                <div x-show="open" x-cloak class="space-y-2 border-t border-slate-100 px-4 py-3 dark:border-gray-700">
                    @forelse ($m->tasks as $t)
                        <div data-test="task-row">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                                <x-ui.task-code :task="$t" />
                                <a href="{{ route('tasks.show', $t) }}" wire:navigate class="min-w-0 flex-1 truncate text-slate-800 hover:text-brand-600 dark:text-gray-100">{{ $t->title }}</a>
                                @if ($t->status === \App\Enums\TaskStatus::Draft)<x-ui.badge color="amber">Draft</x-ui.badge>@endif
                                <x-ui.stage-badge :column="$t->column" />
                                <x-ui.progress :pct="$progress->forTask($t)" class="w-32" />
                            </div>
                            @foreach ($t->subtasks as $s)
                                <a href="{{ route('subtasks.show', $s) }}" wire:navigate class="ml-8 mt-1 flex items-center gap-2 text-xs hover:text-brand-600" data-test="subtask-row">
                                    <span @class(['text-emerald-500' => $s->is_done, 'text-slate-300' => ! $s->is_done])><x-nav.icon name="check" class="h-4 w-4" /></span>
                                    <span @class(['text-slate-400 line-through' => $s->is_done, 'text-slate-600 dark:text-gray-300' => ! $s->is_done])>{{ $s->title }}</span>
                                </a>
                            @endforeach
                        </div>
                    @empty
                        <p class="text-xs text-slate-400">No tasks yet.</p>
                    @endforelse
                </div>
            </div>
        </x-ui.card>
    @empty
        <x-ui.empty-state title="No open modules" message="Nothing is in progress across your projects." name="check" />
    @endforelse
</div>
