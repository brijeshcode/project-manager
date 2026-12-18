<?php

namespace App\Livewire\Work;

use App\Enums\TaskScope;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Services\ProgressService;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Every open task across the user's projects. */
class Tasks extends Component
{
    /** mine | all */
    #[Url]
    public string $show = 'all';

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
        $tasks = Task::where('is_idea', false)->where('scope', TaskScope::In->value)->approved()->visibleTo($user)
            ->whereHas('module', fn ($m) => $m->whereHas('project', fn ($p) => $user->hasRole('super_admin') ? $p : $p->whereHas('members', fn ($x) => $x->where('users.id', $user->id)->where('project_members.active', true))))
            ->whereDoesntHave('column', fn ($c) => $c->where('stage', 'done'))
            ->when($this->show === 'mine', fn ($q) => $q->whereHas('assignees', fn ($a) => $a->whereKey($user->id)))
            ->with(['column', 'subtasks', 'checklistItems', 'assignees', 'module.project'])
            ->get()
            ->sortBy([fn ($a, $b) => strcmp($a->module->project->name, $b->module->project->name), fn ($a, $b) => $a->module->position <=> $b->module->position, ['position', 'asc']])
            ->values();

        $counts = ['all' => $tasks->count(), 'published' => $tasks->where('status', TaskStatus::Published)->count(), 'draft' => $tasks->where('status', TaskStatus::Draft)->count()];
        $tasks = $this->status === 'all' ? $tasks : $tasks->filter(fn ($t) => $t->status->value === $this->status)->values();

        return view('livewire.work.tasks', ['tasks' => $tasks, 'counts' => $counts, 'progress' => $progress]);
    }
}
