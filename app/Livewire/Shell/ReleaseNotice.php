<?php

namespace App\Livewire\Shell;

use App\Install\DismissReleaseNotice;
use App\Install\ReleaseCheck;
use App\Modules\CoreVersion;
use App\Support\HelpSite;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class ReleaseNotice extends Component
{
    public function dismiss(ReleaseCheck $check, DismissReleaseNotice $writes): void
    {
        $version = $check->newer();
        if ($version !== null) {
            $writes->dismiss(auth()->user(), $version);
        }
    }

    public function render(ReleaseCheck $check): View
    {
        $version = auth()->user()?->can('settings.manage') ? $check->newer() : null;

        return view('livewire.shell.release-notice', [
            'version' => $version,
            'notes' => $version === null ? null : (new CoreVersion($version))->releaseUrl(),
            'guide' => HelpSite::url('self-hosting/updating.html'),
        ]);
    }
}
