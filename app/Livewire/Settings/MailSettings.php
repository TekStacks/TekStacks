<?php

namespace App\Livewire\Settings;

use App\Mail\MailEnvFile;
use App\Mail\MailSettings as InstallMail;
use App\Mail\MailSettingsVisibility;
use App\Mail\MailSwitch;
use App\Mail\SaveMailSettings;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Administration, Mail: whether this install sends mail, and the SMTP server it
 * sends through, with Send test. Needs settings.manage, and the section offered (MailSettingsVisibility). Saving writes
 * .env through SaveMailSettings; when the server's environment sets mail or .env cannot be written, the page shows mail
 * read-only as set on the server. When the mailer delivers through something other than SMTP, such as ses, only the
 * switch and the sender are shown.
 */
#[Layout('layouts::tenant')]
#[Title('Mail')]
class MailSettings extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        abort_unless(app(MailSettingsVisibility::class)->shown(), 404);
        $this->authorize('settings.manage');
        $this->fillForm();
    }

    private function fillForm(): void
    {
        $current = app(InstallMail::class)->current();
        $this->form->fill([...collect($current)->except('password_set')->all(), 'port' => $current['port'] ?? 587]);
    }

    private function onServer(): bool
    {
        return app(MailEnvFile::class)->setOnServer();
    }

    public function form(Schema $schema): Schema
    {
        $server = $this->onServer();
        $passwordSet = app(InstallMail::class)->current()['password_set'];
        $smtp = InstallMail::otherMailer() === null;

        return $schema->statePath('data')->disabled($server)->components([
            Toggle::make('enabled')->label('Send mail')->live()
                ->helperText('Off, nothing is mailed: invites become join links and notices go to the Inbox.'),
            Section::make($smtp ? 'SMTP server' : 'Sender')
                ->description($smtp ? 'The mail server TekStacks sends through, from your mail provider or your own server.' : 'Who TekStacks\' mail comes from.')
                ->visible(fn ($get) => $server || $get('enabled'))->schema([
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        TextInput::make('host')->label('Host')->required()->maxLength(255)->placeholder('smtp.example.com')->visible($smtp),
                        TextInput::make('port')->label('Port')->required()->integer()->minValue(1)->maxValue(65535)->visible($smtp),
                        Select::make('encryption')->label('Encryption')->options(InstallMail::ENCRYPTIONS)->required()->native(false)->visible($smtp)
                            ->helperText('STARTTLS on port 587, SSL/TLS on port 465. None sends in the clear, for a relay on a trusted internal network only.'),
                        TextInput::make('from_address')->label('From address')->required()->email()->maxLength(255),
                        TextInput::make('from_name')->label('From name')->required()->maxLength(255)
                            ->helperText('The name people see TekStacks\' mail come from.'),
                        TextInput::make('username')->label('Username')->maxLength(255)->visible($smtp),
                        TextInput::make('password')->label('Password')->password()->revealable(! $server)->maxLength(255)->visible($smtp)
                            ->placeholder($passwordSet ? ($server ? 'Set on the server' : 'Unchanged') : null)
                            ->dehydrateStateUsing(fn ($state) => filled($state) ? $state : null),
                    ]),
                ]),
        ]);
    }

    public function save(SaveMailSettings $writes): void
    {
        abort_if($this->onServer(), 409);
        $data = $this->form->getState();

        try {
            $writes->save(auth()->user(), $data);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["data.{$k}" => $m])->all());
        }

        $this->fillForm();
        $on = InstallMail::otherMailer() === null ? 'TekStacks sends mail through this server.' : 'TekStacks sends mail through the mailer set in .env.';
        Notification::make()->title('Saved')->body(MailSwitch::on() ? $on : 'Mail is off.')->success()->send();
    }

    public function sendTest(InstallMail $mail): void
    {
        $this->authorize('settings.manage');
        if (MailSwitch::off()) {
            Notification::make()->title('Mail is off')->body('Turn on Send mail and save before sending a test.')->warning()->send();

            return;
        }

        try {
            $mail->sendTest(auth()->user());
        } catch (TransportExceptionInterface $e) {
            Notification::make()->title('Not sent')->body($e->getMessage())->danger()->persistent()->send();

            return;
        }

        Notification::make()->title('Test sent')->body('To '.auth()->user()->email.'. If it does not arrive, check the server settings and your spam folder.')->success()->send();
    }

    public function render(): View
    {
        return view('livewire.settings.mail', ['onServer' => $this->onServer(), 'otherMailer' => InstallMail::otherMailer()]);
    }
}
