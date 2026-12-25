<?php

namespace App\Livewire\Employees;

use App\Models\AssetCustody;
use App\Models\Employee;
use App\Models\FieldOrigin;
use App\Slots\Slot;
use App\Slots\SlotRegistry;
use App\Tenancy\Tenancy;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * One person: who they are and how to reach them, the equipment they hold now, and what they held
 * before. Needs employees.view.
 */
#[Layout('layouts::tenant')]
class EmployeeShow extends Component
{
    public Employee $employee;

    /** @return Collection<int, AssetCustody> */
    private function holdings(bool $current): Collection
    {
        return AssetCustody::where('employee_id', $this->employee->getKey())
            ->when($current, fn ($q) => $q->whereNull('ended_at'), fn ($q) => $q->whereNotNull('ended_at'))
            ->with(['asset.type', 'asset.manufacturer'])
            ->orderByDesc('started_at')->get();
    }

    public function render(): View
    {
        $this->employee->loadMissing(['location', 'department', 'organization']);

        return view('livewire.employees.show', [
            'current' => $this->holdings(current: true),
            'past' => $this->holdings(current: false),
            'origins' => FieldOrigin::of('employees', $this->employee),
            'sections' => app(SlotRegistry::class)->sections([Slot::EmployeePage], auth()->user(), app(Tenancy::class)->tenant()),
        ])->title($this->employee->name);
    }
}
