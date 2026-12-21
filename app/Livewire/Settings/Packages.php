<?php

namespace App\Livewire\Settings;

use App\Admin\Packages as PackageWrites;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Livewire\Concerns\ManagesPackages;
use App\Models\User;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Administration, Packages: the self-hosted counterpart of the admin site's Packages page, where the one company's
 * Admin enables and configures the installed packages. Needs settings.manage. On tekstacks.com (multi-tenancy bound)
 * packages are the platform admin's, so the page is not found.
 */
#[Layout('layouts::tenant')]
#[Title('Packages')]
class Packages extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;
    use ManagesPackages;

    public function mount(PackageWrites $packages): void
    {
        abort_unless($packages->inCompanySettings(), 404);
        $this->authorize('settings.manage');
    }

    protected function actor(): User
    {
        return auth()->user() ?? abort(403);
    }

    protected function disableWarning(): string
    {
        return 'Its features stop working. Its settings are kept for when it is enabled again.';
    }

    protected function settingsReach(): string
    {
        return 'These apply to the whole company.';
    }

    public function table(Table $table): Table
    {
        return $this->packagesTable($table);
    }

    public function render(): View
    {
        return view('livewire.settings.packages');
    }
}
