<?php

namespace App\Livewire\Concerns;

use App\Filament\Action;
use App\HandOffs\PhoneHandOffs;
use App\Labels\LabelRenderer;
use App\Models\PhoneHandOff;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

/**
 * "Use your phone" on a page: a Filament action whose modal shows the hand off's QR
 * code, the short link and a live status, polled every two seconds while it is open. Closing the modal ends the hand
 * off. When something new arrives the whole page is redrawn, so photos appear in its list; each scanned value is handed
 * to handOffScanned().
 */
trait UsesPhoneHandOff
{
    /** The hand off this page has open, by public id. */
    #[Locked]
    public ?string $handOffId = null;

    /** Its token, kept only here for the QR code; the server stores its hash. */
    #[Locked]
    public ?string $handOffToken = null;

    /** How many of its results this page has already used. */
    #[Locked]
    public int $handOffSeen = 0;

    protected function handOffAction(string $name, string $kind, ?Model $subject = null, ?string $field = null): Action
    {
        return Action::make($name)->label('Use your phone')->color('gray')
            ->visible(fn () => PhoneHandOffs::allowed(auth()->user(), $kind, $subject, $field))
            ->modalHeading('Use your phone')->modalWidth('md')
            ->modalSubmitAction(false)->modalCancelActionLabel('Close')
            ->mountUsing(fn () => $this->startHandOff($kind, $subject, $field))
            ->modalContent(fn () => view('hand-offs.modal', $this->handOffView()));
    }

    private function startHandOff(string $kind, ?Model $subject, ?string $field): void
    {
        $this->closeHandOff();
        [$handOff, $token] = app(PhoneHandOffs::class)->start(auth()->user(), auth()->user(), $kind, $subject, $field);
        [$this->handOffId, $this->handOffToken, $this->handOffSeen] = [$handOff->public_id, $token, 0];
    }

    /** Called every two seconds by the open modal: picks up scans the phone sent since the last look. */
    public function pollHandOff(): void
    {
        $handOff = $this->currentHandOff();
        if ($handOff === null) {
            return;
        }

        $results = $handOff->resultList();
        $new = array_slice($results, $this->handOffSeen);
        $this->handOffSeen = count($results);
        if ($new !== []) {
            // With a modal open, Filament redraws only the modal; a new photo or value belongs on the page too.
            $this->forceRender();
        }
        foreach ($new as $result) {
            if ($result['type'] === 'scan') {
                $this->handOffScanned((string) $handOff->field, $result['value']);
            }
        }
    }

    /** The modal closed: the link stops working. */
    public function closeHandOff(): void
    {
        if ($handOff = $this->currentHandOff()) {
            app(PhoneHandOffs::class)->close($handOff);
        }
        [$this->handOffId, $this->handOffToken, $this->handOffSeen] = [null, null, 0];
    }

    /** A value the phone scanned, for the page to put where it belongs. */
    protected function handOffScanned(string $field, string $value): void {}

    private function currentHandOff(): ?PhoneHandOff
    {
        return $this->handOffId === null ? null
            : PhoneHandOff::where('public_id', $this->handOffId)->where('user_id', auth()->id())->first();
    }

    /** @return array<string, mixed> */
    private function handOffView(): array
    {
        $handOff = $this->currentHandOff();
        if ($handOff === null || $this->handOffToken === null) {
            return ['handOff' => null];
        }

        $link = app(Tenancy::class)->tenant()->route('hand-off.show', ['token' => $this->handOffToken]);
        $results = $handOff->resultList();
        $last = end($results) ?: null;
        $photos = $handOff->photoCount();

        [$state, $status] = match (true) {
            $handOff->closed_at !== null => ['ended', 'Finished on your phone.'],
            $handOff->expires_at->isPast() => ['ended', 'This link has expired. Close this and start again.'],
            $handOff->claimed_at === null => ['waiting', 'Waiting for your phone'],
            $photos > 0 && $handOff->kind === PhoneHandOff::IMAGE => ['received', 'Image received'],
            $photos > 0 => ['received', $photos === 1 ? '1 photo received' : "{$photos} photos received"],
            $last !== null => ['received', 'Received '.$last['value']],
            default => ['connected', 'Phone connected'],
        };

        return [
            'handOff' => $handOff,
            'qr' => 'data:image/svg+xml;base64,'.base64_encode(app(LabelRenderer::class)->qrSvg($link)),
            'short' => preg_replace('#^https?://#', '', $link),
            'task' => PhoneHandOffs::task($handOff),
            'state' => $state,
            'status' => $status,
        ];
    }
}
