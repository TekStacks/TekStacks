<?php

namespace App\Livewire\Concerns;

use App\Features\Feature;
use App\Files\RecordPhotos;
use App\Tenancy\Tenancy;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Livewire\WithFileUploads;

/** A page that takes photos of one record through Files (rack photos): needs the Files feature, files.manage to add. */
trait TakesRecordPhotos
{
    use WithFileUploads;

    /** A photo picked or taken on this page; saved as soon as it arrives. */
    public $photo = null;

    abstract protected function photoSubject(): Model;

    abstract protected function photoName(): string;

    /** Saves the photo: turned upright, location and camera details removed, linked to the record. */
    public function updatedPhoto(RecordPhotos $photos): void
    {
        abort_unless($this->canAddPhotos(), 403);
        $this->validate(['photo' => ['required', 'file', 'max:25600', 'mimes:jpg,jpeg,png,webp,heic,heif']], [], ['photo' => 'photo']);
        $photos->add(auth()->user(), $this->photoSubject(), $this->photo, auth()->user(), $this->photoName().' '.now()->format('Y-m-d H.i'));
        $this->photo = null;
        Notification::make()->title('Photo added')->success()->send();
    }

    protected function canSeePhotos(): bool
    {
        return app(Tenancy::class)->tenant()->hasFeature(Feature::Files) && auth()->user()->can('files.view');
    }

    protected function canAddPhotos(): bool
    {
        return $this->canSeePhotos() && auth()->user()->can('files.manage') && ! app(Tenancy::class)->viewingAllOrganizations();
    }
}
