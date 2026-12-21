<?php

namespace App\Livewire\Shell;

use App\Filament\Action;
use App\Livewire\Concerns\UsesPhoneHandOff;
use App\Models\PhoneHandOff;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The app's header as a component, so the client switcher shows a client added or clients turned on at once, and the
 * Bookmarks menu a link added, edited, starred or archived. On a computer, the search box can take a scan from a phone.
 */
class Header extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use UsesPhoneHandOff;

    /** Redrawn when the navigation changes, and when a link is added, edited, starred or archived (the Bookmarks menu). */
    #[On('navigation-changed')]
    #[On('links-changed')]
    public function refresh(): void {}

    /** The search box's scan, from a phone. Phones have their own camera button. */
    public function phoneScanAction(): Action
    {
        return $this->handOffAction('phoneScan', PhoneHandOff::SCAN, null, 'search')
            ->icon('heroicon-o-device-phone-mobile')->iconButton()->size('lg')->tooltip('Scan with your phone');
    }

    /** A scanned value is searched for, as if typed in the box; one of our own QR labels opens its equipment. */
    protected function handOffScanned(string $field, string $value): void
    {
        $this->closeHandOff();
        $this->redirect(self::destination($value) ?? route('assets.lookup', ['code' => $value]));
    }

    /** As destination() in resources/js/scanner.js: only our own label and search links open, never another site. */
    public static function destination(string $value): ?string
    {
        $url = parse_url($value);
        if (! is_array($url) || ($url['scheme'] ?? null) !== 'https' || isset($url['port']) || isset($url['user'])
            || ! in_array($url['host'] ?? null, [config('tenancy.app_domain'), request()->getHost()], true)) {
            return null;
        }
        $path = $url['path'] ?? '';

        return preg_match('#^/q/[A-Za-z0-9]{10}$#', $path) || $path === '/lookup' ? $value : null;
    }

    public function render(): View
    {
        return view('livewire.shell.header');
    }
}
