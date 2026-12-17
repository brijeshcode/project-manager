<?php

use App\Livewire\Settings\System;
use App\Livewire\Team\Index as Team;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

function brUser(string $role): User
{
    $u = User::factory()->create();
    $u->assignRole($role);

    return $u;
}

it('saves the system title and logo and shows them in the sidebar', function () {
    Storage::fake('public');
    $admin = brUser('super_admin');

    Livewire::actingAs($admin)->test(System::class)
        ->set('appName', 'Acme PM')
        ->set('logo', UploadedFile::fake()->image('logo.png', 64, 64))
        ->call('save')->assertHasNoErrors();

    expect(Settings::appName())->toBe('Acme PM');
    Storage::disk('public')->assertExists(Settings::get('app_logo'));
    actingAs($admin)->get('/dashboard')->assertSee('Acme PM')->assertSee('data-test="app-logo"', false);

    $path = Settings::get('app_logo');
    Livewire::actingAs($admin)->test(System::class)->call('removeLogo');
    Storage::disk('public')->assertMissing($path);
    expect(Settings::appLogoUrl())->toBeNull();
});

it('lets a super admin grant a permission to a role', function () {
    $dev = brUser('developer');
    expect($dev->can('manage-money'))->toBeFalse();
    actingAs($dev)->get(route('invoices.index'))->assertForbidden();

    Livewire::actingAs(brUser('super_admin'))->test(Team::class)->call('togglePermission', 'developer', 'manage-money');

    expect($dev->fresh()->can('manage-money'))->toBeTrue();
    actingAs($dev->fresh())->get(route('invoices.index'))->assertOk();
    actingAs($dev->fresh())->get(route('team.index'))->assertForbidden();
});

it('changes a member role but not the own super admin role', function () {
    $admin = brUser('super_admin');
    $dev = brUser('developer');

    Livewire::actingAs($admin)->test(Team::class)->call('edit', $dev->id)->set('role', 'tester')->call('save')->assertHasNoErrors();
    expect($dev->fresh()->getRoleNames()->all())->toBe(['tester']);

    Livewire::actingAs($admin)->test(Team::class)->call('edit', $admin->id)->set('role', 'developer')->call('save')->assertHasErrors('role');
    expect($admin->fresh()->hasRole('super_admin'))->toBeTrue();
});

it('blocks non-admins from the team component', function () {
    Livewire::actingAs(brUser('project_manager'))->test(Team::class)->assertForbidden();
});
