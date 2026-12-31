<?php

namespace App\Livewire\Network\Concerns;

use App\Filament\Action;
use App\Models\Circuit;
use App\Network\Circuits;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;

/** For a page that writes circuits: once one is active, offers to mark the circuit it replaces disconnected. */
trait OffersToDisconnectReplaced
{
    /** Opens the offer in place of the action that saved $circuit, when it replaces a circuit not yet disconnected. */
    private function offerToDisconnectReplaced(Circuit $circuit): void
    {
        if ($circuit->replacedInService() !== null) {
            $this->replaceMountedAction('disconnectReplaced', ['circuit' => $circuit->public_id]);
        }
    }

    public function disconnectReplacedAction(): Action
    {
        // The replaced circuit, read through the one the offer is for.
        $replaced = fn (array $arguments): ?Circuit => Circuit::where('public_id', (string) ($arguments['circuit'] ?? ''))->first()?->replacedInService();

        return Action::make('disconnectReplaced')
            ->visible(fn (array $arguments) => auth()->user()->can('network.manage') && $replaced($arguments) !== null)
            ->requiresConfirmation()
            ->modalIcon('heroicon-o-arrows-right-left')
            ->modalHeading(fn (array $arguments) => 'Mark '.$replaced($arguments)?->label().' disconnected?')
            ->modalDescription('The new circuit is active and replaces it. If both stay in service for a while, leave it as it is and edit it when it ends.')
            ->schema([DatePicker::make('disconnected_on')->label('Disconnected')->required()->default(fn () => now()->local()->toDateString())])
            ->modalSubmitActionLabel('Mark disconnected')
            ->modalCancelActionLabel('Leave it as it is')
            ->action(function (array $data, array $arguments) use ($replaced) {
                $old = app(Circuits::class)->disconnect(auth()->user(), $replaced($arguments), $data['disconnected_on']);
                Notification::make()->title($old->label().' marked disconnected')->success()->send();
            });
    }
}
