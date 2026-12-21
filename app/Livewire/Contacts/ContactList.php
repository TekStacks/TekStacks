<?php

namespace App\Livewire\Contacts;

use App\Filament\Action;
use App\Models\Contact;
use App\Models\Organization;
use App\People\Contacts;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

/**
 * The contacts on a client's page. They change with organizations.manage. A vendor's
 * contacts are edited with the vendor.
 */
class ContactList extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Organization $owner;

    private function canManage(): bool
    {
        return auth()->user()->can('organizations.manage');
    }

    private function contacts(): Builder
    {
        return Contact::where('organization_id', $this->owner->getKey());
    }

    private function contact(array $arguments): Contact
    {
        return $this->contacts()->where('public_id', (string) ($arguments['contact'] ?? ''))->firstOrFail();
    }

    /** @return list<\Filament\Schemas\Components\Component> */
    private function fields(): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('role')->maxLength(120)->placeholder('Account manager, office manager, billing'),
                TextInput::make('email')->email()->maxLength(255),
                TextInput::make('phone')->tel()->maxLength(50),
                TextInput::make('mobile')->tel()->maxLength(50),
                Toggle::make('is_primary')->label('Main contact')->inline(false),
            ]),
            Textarea::make('notes')->rows(2),
        ];
    }

    public function addAction(): Action
    {
        return Action::make('add')->label('Add contact')->color('gray')->size('sm')
            ->visible(fn () => $this->canManage())
            ->schema($this->fields())
            ->action(function (array $data) {
                app(Contacts::class)->add(auth()->user(), $this->owner, $data);
                Notification::make()->title('Contact added')->success()->send();
            });
    }

    public function editAction(): Action
    {
        return Action::make('edit')->label('Edit')->iconButton()->icon('heroicon-o-pencil-square')->tooltip('Edit')->color('gray')->size('sm')
            ->visible(fn () => $this->canManage())
            ->schema($this->fields())
            ->fillForm(fn (array $arguments) => $this->contact($arguments)->only(['name', 'role', 'email', 'phone', 'mobile', 'notes', 'is_primary']))
            ->action(fn (array $data, array $arguments) => app(Contacts::class)->save(auth()->user(), $this->contact($arguments), $data));
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')->label('Remove')->iconButton()->icon('heroicon-o-trash')->tooltip('Remove')->color('gray')->size('sm')
            ->visible(fn () => $this->canManage())
            ->requiresConfirmation()->modalHeading('Remove this contact?')
            ->action(fn (array $arguments) => app(Contacts::class)->delete(auth()->user(), $this->contact($arguments)));
    }

    public function render(): View
    {
        return view('livewire.contacts.list', [
            'contacts' => $this->contacts()->orderByDesc('is_primary')->orderBy('name')->get(),
        ]);
    }
}
