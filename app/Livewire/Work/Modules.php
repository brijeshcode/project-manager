<?php

namespace App\Livewire\Work;

use App\Enums\TaskScope;
use App\Enums\TaskStatus;
use App\Models\Module;
use App\Services\ProgressService;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Open modules across the user's projects, expandable to tasks and subtasks. */
class Modules extends Component
{
    /** all | published | draft */
    #[Url]
    public string $status = 'published';

    public function mount()
    {
        if (auth()->user()->hasRole('client')) {
            return redirect()->route('portal.dashboard');
        }
    }

    public function render(ProgressService $progress)
    {
        $user = auth()->user();
        $rows = Module::approved()->with('project')
            ->whereHas('project', fn ($p) => $user->hasRole('super_admin') ? $p : $p->whereHas('members', fn ($m) => $m->where('users.id', $user->id)->where('project_members.active', true)))
            ->with(['tasks' => fn ($t) => $t->where('is_idea', false)->where('scope', TaskScope::In->value)->approved()->visibleTo($user)->orderBy('position')->orderBy('id'), 'tasks.column', 'tasks.subtasks', 'tasks.checklistItems', 'tasks.assignees'])
            ->get()
            // status from published tasks only (drafts never count), then narrow the listed tasks to the filter
            ->each(fn (Module $m) => $m->setAttribute('work_status', $m->status_override ?? Module::statusFromStages($m->tasks->where('status', TaskStatus::Published)->map(fn ($t) => $t->column?->stage))))
            ->reject(fn (Module $m) => $m->work_status === 'completed');
        $all = $rows->flatMap->tasks;
        $counts = ['all' => $all->count(), 'published' => $all->where('status', TaskStatus::Published)->count(), 'draft' => $all->where('status', TaskStatus::Draft)->count()];
        $rows = $rows->each(fn (Module $m) => $this->status === 'all' || $m->setRelation('tasks', $m->tasks->filter(fn ($t) => $t->status->value === $this->status)->values()))
            ->sortBy([fn ($a, $b) => strcmp($a->project->name, $b->project->name), ['position', 'asc']])
            ->values();

        return view('livewire.work.modules', ['modules' => $rows, 'counts' => $counts, 'progress' => $progress]);
    }
}
