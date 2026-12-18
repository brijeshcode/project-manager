<?php

use App\Enums\AccessScope;
use App\Enums\TaskScope;
use App\Enums\TaskStatus;
use App\Models\Client;
use App\Models\Module;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Subtask;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RoleSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->withoutVite();
    $client = Client::create(['name' => 'WorkCo', 'currency' => 'USD']);
    $this->project = Project::create(['client_id' => $client->id, 'name' => 'WorkProject', 'status' => 'active']);
    $this->user = User::factory()->create();
    $this->user->assignRole('developer');
    ProjectMember::create(['project_id' => $this->project->id, 'user_id' => $this->user->id, 'role_on_project' => 'manager', 'access_scope' => AccessScope::All, 'active' => true]);
    $this->mod = fn (string $name) => Module::create(['project_id' => $this->project->id, 'name' => $name, 'position' => 1]);
    $this->task = fn (Module $m, string $title, string $col) => Task::create([
        'module_id' => $m->id, 'creator_id' => $this->user->id, 'title' => $title, 'status' => TaskStatus::Published,
        'priority' => 1, 'estimate_hours' => 0.0, 'scope' => TaskScope::In, 'position' => 1, 'board_column_id' => colId($m, $col),
    ]);
});

it('modules page lists open modules with tasks and subtasks, not completed ones', function () {
    $open = ($this->mod)('OpenMod');
    $t = ($this->task)($open, 'OpenTask', 'In progress');
    Subtask::create(['task_id' => $t->id, 'title' => 'SubOne']);
    $done = ($this->mod)('DoneMod');
    ($this->task)($done, 'FinishedTask', 'Done');

    $this->actingAs($this->user)->get(route('work.modules'))
        ->assertOk()->assertSee('OpenMod')->assertSee('OpenTask')->assertSee('SubOne')
        ->assertDontSee('DoneMod');
});

it('tasks page shows open tasks and hides done ones', function () {
    $m = ($this->mod)('Mod');
    ($this->task)($m, 'OpenTask', 'In progress');
    ($this->task)($m, 'FinishedTask', 'Done');

    $this->actingAs($this->user)->get(route('work.tasks'))
        ->assertOk()->assertSee('OpenTask')->assertDontSee('FinishedTask');
});

it('redirects clients away from both pages', function () {
    $c = User::factory()->create();
    $c->assignRole('client');

    $this->actingAs($c)->get(route('work.modules'))->assertRedirect(route('portal.dashboard'));
    $this->actingAs($c)->get(route('work.tasks'))->assertRedirect(route('portal.dashboard'));
});
