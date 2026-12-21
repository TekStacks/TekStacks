<?php

namespace App\Livewire\Inbox;

use App\Filament\Action;
use App\Inbox\InboxMessages;
use App\Mail\MailSwitch;
use App\Models\InboxMessage;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The Inbox, from Mosaic's inbox layout: the person's own messages beside the open one. Opening a message
 * marks it read; Delete removes it, both through App\Inbox\InboxMessages. With mail on, a banner says nothing new is
 * delivered here. It holds no model or id: the open message is its public id.
 */
#[Layout('layouts::tenant')]
#[Title('Inbox')]
class InboxPage extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** The open message's public id. */
    #[Url(as: 'message', except: null)]
    public ?string $opened = null;

    public function mount(): void
    {
        if ($this->opened !== null) {
            $this->open($this->opened);
        }
    }

    public function open(string $message): void
    {
        app(InboxMessages::class)->markRead(auth()->user(), InboxMessage::query()->where('public_id', $message)->firstOrFail());
        $this->opened = $message;
        $this->dispatch('inbox-changed');
    }

    /** Back to the list, on a phone. */
    public function close(): void
    {
        $this->opened = null;
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')->label('Delete')->color('danger')->outlined()
            ->visible(fn () => $this->current() !== null)
            ->requiresConfirmation()->modalHeading('Delete this message?')
            ->modalDescription('It is removed from your Inbox for good.')->modalSubmitActionLabel('Delete')
            ->action(function () {
                app(InboxMessages::class)->delete(auth()->user(), InboxMessage::query()->where('public_id', $this->opened)->firstOrFail());
                $this->opened = null;
                $this->dispatch('inbox-changed');
                Notification::make()->title('Message deleted')->success()->send();
            });
    }

    /** The open message, when it is still the person's own. */
    private function current(): ?InboxMessage
    {
        return $this->opened === null ? null
            : InboxMessage::query()->where('user_id', auth()->id())->where('public_id', $this->opened)->first();
    }

    public function render(): View
    {
        return view('livewire.inbox.page', [
            'messages' => InboxMessage::query()->where('user_id', auth()->id())->latest()->latest('id')->get(),
            'current' => $this->current(),
            'mailOn' => MailSwitch::on(),
        ]);
    }
}
