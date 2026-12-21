<?php

namespace App\Livewire\Checklists;

use App\Checklists\StartChecklist;
use App\Filament\Action;
use App\Models\Checklist;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/** The checklists on an employee's or a piece of equipment's page, and Start checklist. */
class SubjectChecklists extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Model $subject;

    public function startChecklistAction(): Action
    {
        return StartChecklist::action(fn () => $this->subject);
    }

    public function render(): View
    {
        return view('livewire.checklists.subject', [
            'checklists' => Checklist::whereMorphedTo('subject', $this->subject)
                ->withCount(['items', 'items as done_count' => fn ($q) => $q->whereNotNull('done_at')])
                ->orderByRaw('cancelled_at is not null')->orderByRaw('completed_at is not null')->latest('id')->get(),
        ]);
    }
}
