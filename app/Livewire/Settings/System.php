<?php

namespace App\Livewire\Settings;

use App\Support\Settings;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Super-admin page: branding and system-wide defaults (rows per page, default sidebar layout, number format). */
class System extends Component
{
    use WithFileUploads;

    public int|string $pageSize = 15;

    public string $sidebarLayout = 'full';

    public string $numberFormat = 'international';

    public string $dashboardTab = 'financial';

    public string $appName = '';

    public $logo = null;

    public function mount(): void
    {
        $this->authorize('manage-system');
        $this->appName = Settings::appName();
        $this->pageSize = Settings::pageSize();
        $this->sidebarLayout = Settings::sidebarLayout();
        $this->numberFormat = Settings::numberFormat();
        $this->dashboardTab = Settings::dashboardDefaultTab();
    }

    public function save(): void
    {
        $this->authorize('manage-system');
        $data = $this->validate([
            'pageSize' => ['required', 'integer', Rule::in(Settings::PAGE_SIZES)],
            'sidebarLayout' => ['required', Rule::in(array_keys(Settings::SIDEBARS))],
            'numberFormat' => ['required', Rule::in(array_keys(Settings::NUMBER_FORMATS))],
            'dashboardTab' => ['required', Rule::in(array_keys(Settings::DASHBOARD_TABS))],
            'appName' => ['required', 'string', 'max:40'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,svg,webp', 'max:1024'],
        ]);
        Settings::set('app_name', $data['appName']);
        if ($this->logo) {
            $old = Settings::get('app_logo');
            Settings::set('app_logo', $this->logo->store('branding', 'public'));
            $old && Storage::disk('public')->delete($old);
            $this->logo = null;
        }
        Settings::set('page_size', (string) $data['pageSize'], 'system');
        Settings::set('sidebar_layout', $data['sidebarLayout'], 'system');
        Settings::set('number_format', $data['numberFormat'], 'system');
        Settings::set('dashboard_default_tab', $data['dashboardTab'], 'system');
        $this->dispatch('sidebar-default', layout: $data['sidebarLayout']);
        $this->dispatch('toast', type: 'success', message: 'System settings saved.');
    }

    public function removeLogo(): void
    {
        $this->authorize('manage-system');
        ($old = Settings::get('app_logo')) && Storage::disk('public')->delete($old);
        Settings::set('app_logo', '');
        $this->dispatch('toast', type: 'success', message: 'Logo removed.');
    }

    public function render()
    {
        return view('livewire.settings.system');
    }
}
