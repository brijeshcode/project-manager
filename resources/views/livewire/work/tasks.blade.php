<div data-test="work-tasks">
    <x-ui.page-header title="Tasks" subtitle="Open tasks across your projects.">
        <x-slot name="actions">
            <div class="flex flex-wrap gap-2">
            <div class="inline-flex rounded-lg border border-slate-200 text-sm dark:border-gray-700" role="group" aria-label="Status">
                @foreach (['all' => 'Any status', 'published' => 'Published', 'draft' => 'Draft'] as $key => $label)
                    <button type="button" wire:click="$set('status', '{{ $key }}')" aria-pressed="{{ $status === $key ? 'true' : 'false' }}" data-test="status-{{ $key }}"
                        @class(['px-3 py-1.5 font-medium first:rounded-l-lg last:rounded-r-lg', 'bg-brand-600 text-white' => $status === $key, 'text-slate-600 hover:bg-slate-50 dark:text-gray-300 dark:hover:bg-gray-700' => $status !== $key])>{{ $label }} <span class="ml-1 tabular-nums opacity-70" data-test="count-{{ $key }}">{{ $counts[$key] }}</span></button>
                @endforeach
            </div>
            <div class="inline-flex rounded-lg border border-slate-200 text-sm dark:border-gray-700" role="group" aria-label="Show">
                @foreach (['mine' => 'Mine', 'all' => 'All tasks'] as $key => $label)
                    <button type="button" wire:click="$set('show', '{{ $key }}')" aria-pressed="{{ $show === $key ? 'true' : 'false' }}" data-test="show-{{ $key }}"
                        @class(['px-3 py-1.5 font-medium first:rounded-l-lg last:rounded-r-lg', 'bg-brand-600 text-white' => $show === $key, 'text-slate-600 hover:bg-slate-50 dark:text-gray-300 dark:hover:bg-gray-700' => $show !== $key])>{{ $label }}</button>
                @endforeach
            </div>
            </div>
        </x-slot>
    </x-ui.page-header>

    <x-ui.card padding="p-0" data-test="task-list">
        @forelse ($tasks as $t)
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-slate-100 px-4 py-2.5 text-sm last:border-0 dark:border-gray-700" wire:key="task-{{ $t->id }}" data-test="task-row">
                <x-ui.task-code :task="$t" />
                <div class="min-w-0 flex-1">
                    <a href="{{ route('tasks.show', $t) }}" wire:navigate class="block truncate text-slate-800 hover:text-brand-600 dark:text-gray-100">{{ $t->title }}</a>
                    <p class="truncate text-xs text-slate-500 dark:text-gray-400">{{ $t->module->project->name }} &middot; {{ $t->module->name }}</p>
                </div>
                @if ($t->status === \App\Enums\TaskStatus::Draft)<x-ui.badge color="amber">Draft</x-ui.badge>@endif
                <x-ui.assignees :users="$t->assignees" />
                <x-ui.priority :value="$t->priority" />
                <x-ui.stage-badge :column="$t->column" />
                <x-ui.progress :pct="$progress->forTask($t)" class="w-32" />
            </div>
        @empty
            <x-ui.empty-state title="No open tasks" message="Nothing left to do here." name="check" />
        @endforelse
    </x-ui.card>
</div>
