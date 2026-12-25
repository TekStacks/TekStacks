<?php

namespace App\Settings;

use App\Assets\Lifecycle;
use App\Audit\Audit;
use App\Auth\Actor;
use App\Http\Controllers\Assets\QrCodeController;
use App\Models\AssetType;
use App\Models\Organization;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Renewals\ReminderList;
use App\Support\PublicIds;
use App\Tenancy\ClientsMode;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The company's Settings page: its name and short name, time zone, equipment fields, lifecycle, loaners, found
 * equipment page, change approval, renewal reminders, checklists and clients. Needs settings.manage. A setting left out
 * of $data keeps what it was, as the page leaves out a hidden field.
 */
final class CompanySettings
{
    /**
     * Saves the settings and says whether clients were just turned on. A new or reworded reward statement needs
     * $rewardConfirmed: the Admin confirmed their team reviewed it, which is kept in the activity log.
     *
     * @param  array<string, mixed>  $data  the page's fields; lifecycle_years keyed by asset type public id
     */
    public function save(?Actor $actor, array $data, bool $rewardConfirmed = false): bool
    {
        Authorize::to($actor, 'settings.manage');
        $tenant = app(Tenancy::class)->tenant();
        $this->validate($tenant, $data);

        $rewardChanged = self::rewardChanged($tenant, $data);
        if ($rewardChanged && ! $rewardConfirmed) {
            throw ValidationException::withMessages(['qr_reward_text' => 'Confirm that your team reviewed the reward statement.']);
        }
        if ($rewardChanged) {
            Audit::record('settings', 'reward_statement_confirmed', null, ['statement' => self::rewardText($tenant, $data), 'by' => $actor instanceof User ? $actor->name : 'TekStacks']);
        }

        if (array_key_exists('manages_clients', $data) && ! $data['manages_clients'] && $tenant->manages_clients && Organization::count() > 1) {
            throw ValidationException::withMessages([
                'manages_clients' => 'You have clients. Their equipment would become unreachable, so this stays on.',
            ]);
        }

        $offered = app(ClientsMode::class)->offered($tenant);
        $turningClientsOn = ! $tenant->manages_clients && $offered && (bool) ($data['manages_clients'] ?? false);

        DB::transaction(fn () => $this->write($tenant, $data, $offered));

        return $turningClientsOn;
    }

    /** The company's own organization is the company itself, so it carries the company's name. */
    private function write(Tenant $tenant, array $data, bool $offered): void
    {
        $tenant->defaultOrganization()->update(['name' => trim($data['name'])]);

        $tenant->forceFill([
            'name' => trim($data['name']),
            'short_name' => array_key_exists('short_name', $data) ? (filled($data['short_name']) ? trim((string) $data['short_name']) : null) : $tenant->short_name,
            'timezone' => $data['timezone'],
            'manages_clients' => $offered ? (bool) ($data['manages_clients'] ?? false) : (bool) $tenant->manages_clients,
            'settings' => [
                ...collect($tenant->settings ?? [])->except('required_asset_fields')->all(),
                'asset_fields' => array_intersect_key($data['asset_fields'] ?? [], Tenant::CONFIGURABLE_ASSET_FIELDS),
                'default_asset_field' => array_key_exists('default_asset_field', $data) ? $data['default_asset_field'] : ($tenant->settings['default_asset_field'] ?? null),
                'lifecycle_years' => collect($data['lifecycle_years'] ?? [])->filter(fn ($years) => filled($years))
                    ->mapWithKeys(fn ($years, $publicId) => [PublicIds::key(AssetType::class, $publicId) => (int) $years])->filter(fn ($years, $id) => $id !== '')->all(),
                'lifecycle_warning_months' => (int) ($data['lifecycle_warning_months'] ?? Lifecycle::DEFAULT_WARNING_MONTHS),
                'loan_reminders' => (bool) ($data['loan_reminders'] ?? ($tenant->settings['loan_reminders'] ?? false)),
                'changes_need_approval' => (bool) ($data['changes_need_approval'] ?? ($tenant->settings['changes_need_approval'] ?? false)),
                ...collect(['onboard', 'offboard'])->flatMap(fn ($t) => [
                    "{$t}_auto" => (bool) ($data["{$t}_auto"] ?? ($tenant->settings["{$t}_auto"] ?? false)),
                    "{$t}_template_id" => array_key_exists("{$t}_template_id", $data) ? $data["{$t}_template_id"] : ($tenant->settings["{$t}_template_id"] ?? null),
                    "{$t}_assignee_id" => array_key_exists("{$t}_assignee_id", $data) ? $data["{$t}_assignee_id"] : ($tenant->settings["{$t}_assignee_id"] ?? null),
                ])->all(),
                'qr_found_reports' => (bool) ($data['qr_found_reports'] ?? true),
                'qr_found_recipients' => array_values(array_filter($data['qr_recipients'] ?? [])),
                'qr_public_view' => (bool) ($data['qr_public_view'] ?? false),
                'qr_reward' => (bool) ($data['qr_reward'] ?? false),
                'qr_reward_text' => array_key_exists('qr_reward_text', $data) ? trim((string) $data['qr_reward_text']) : ($tenant->settings['qr_reward_text'] ?? QrCodeController::DEFAULT_REWARD),
                'qr_public_fields' => array_values(array_intersect($data['qr_fields'] ?? ($tenant->settings['qr_public_fields'] ?? QrCodeController::DEFAULT_FIELDS), array_keys(QrCodeController::FIELDS))),
                // Hidden while details are off, so not in $data: keep what was set.
                'qr_public_message' => array_key_exists('qr_message', $data) ? (filled($data['qr_message']) ? trim($data['qr_message']) : null) : ($tenant->settings['qr_public_message'] ?? null),
                'qr_public_contact' => array_key_exists('qr_contact', $data) ? (filled($data['qr_contact']) ? trim($data['qr_contact']) : null) : ($tenant->settings['qr_public_contact'] ?? null),
                'service_reminders' => (bool) ($data['service_reminders'] ?? ($tenant->settings['service_reminders'] ?? false)),
                'service_reminder_days' => filled($data['service_reminder_days'] ?? null)
                    ? collect(explode(',', $data['service_reminder_days']))->map(fn ($d) => (int) trim($d))->filter(fn ($d) => $d > 0)->unique()->sortDesc()->values()->all()
                    : ($tenant->settings['service_reminder_days'] ?? Service::DEFAULT_REMINDER_DAYS),
                'reminder_users' => array_key_exists('reminder_users', $data) ? array_values(array_unique(array_filter($data['reminder_users'] ?? []))) : ($tenant->settings['reminder_users'] ?? []),
                'reminder_emails' => array_key_exists('reminder_emails', $data)
                    ? collect($data['reminder_emails'] ?? [])->map(fn ($email) => mb_strtolower(trim((string) $email)))->filter()->unique()->values()->all()
                    : ($tenant->settings['reminder_emails'] ?? []),
            ],
        ]);
        $listChanged = ($tenant->getOriginal('settings')['reminder_users'] ?? []) !== $tenant->settings['reminder_users']
            || ($tenant->getOriginal('settings')['reminder_emails'] ?? []) !== $tenant->settings['reminder_emails'];
        $tenant->save();

        if ($listChanged) {
            $list = ReminderList::of($tenant);
            Audit::record('settings', 'reminder_list_changed', null, ['users' => $list->users()->pluck('name')->all(), 'emails' => $list->emails()]);
        }
    }

    /**
     * Sets a client's own Who is reminded list, which replaces the company's for that client's services and licenses.
     * It replaces the whole list: users or emails left out are cleared, and an empty list puts the client back on the
     * company's. Needs settings.manage and a company that manages clients.
     *
     * @param  array<string, mixed>  $data  client: the client's public id; users: users' public ids; emails: addresses
     */
    public function saveClientReminderList(?Actor $actor, array $data): Organization
    {
        Authorize::to($actor, 'settings.manage');
        $tenant = app(Tenancy::class)->tenant();
        if (! $tenant->managesClients()) {
            throw ValidationException::withMessages(['client' => 'Your company does not manage clients.']);
        }

        $clients = $tenant->clients();
        Validator::make($data, [
            'client' => ['required', 'string', Rule::in($clients->pluck('public_id')->all())],
            'users' => ['nullable', 'array', 'max:50'],
            'users.*' => ['string', fn (string $attribute, mixed $value, \Closure $fail) => User::where('public_id', $value)->whereNull('deactivated_at')->exists() || $fail('Pick one of the listed people.')],
            'emails' => ['nullable', 'array', 'max:20'],
            'emails.*' => ['string', 'email', 'max:255'],
        ], ['client.in' => 'Pick one of your clients.', 'emails.*.email' => 'Enter a full email address, such as it@example.com.'])->validate();

        $client = $clients->firstWhere('public_id', $data['client']);
        $users = array_values(array_unique(array_filter($data['users'] ?? [])));
        $emails = collect($data['emails'] ?? [])->map(fn ($email) => mb_strtolower(trim((string) $email)))->filter()->unique()->values()->all();
        $list = $users === [] && $emails === [] ? null : ['users' => $users, 'emails' => $emails];
        if ($client->reminder_list === $list) {
            return $client;
        }

        // Recorded by hand with names, as the stored list holds public ids.
        DB::transaction(function () use ($client, $list) {
            $client->forceFill(['reminder_list' => $list])->saveQuietly();
            $names = ReminderList::client($client);
            Audit::record('settings', 'client_reminder_list_changed', $client, ['client' => $client->name, 'users' => $names->users()->pluck('name')->all(), 'emails' => $names->emails()]);
        });

        return $client;
    }

    /** Whether saving $data turns the reward statement on or rewords it, which an Admin confirms first. */
    public static function rewardChanged(Tenant $tenant, array $data): bool
    {
        return (bool) ($data['qr_reward'] ?? false)
            && (! ($tenant->settings['qr_reward'] ?? false) || self::rewardText($tenant, $data) !== ($tenant->settings['qr_reward_text'] ?? QrCodeController::DEFAULT_REWARD));
    }

    private static function rewardText(Tenant $tenant, array $data): string
    {
        return trim((string) ($data['qr_reward_text'] ?? ($tenant->settings['qr_reward_text'] ?? QrCodeController::DEFAULT_REWARD)));
    }

    /**
     * The page's own rules, so a caller without the form gets the same answers. The name is also the own
     * organization's, so it may not be one a client already uses, as Clients refuses it.
     */
    private function validate(Tenant $tenant, array $data): void
    {
        Validator::make($data, [
            'name' => ['required', 'string', 'max:255', function (string $attribute, mixed $value, \Closure $fail) use ($tenant) {
                if (is_string($value) && Organization::where('name', trim($value))->whereKeyNot($tenant->defaultOrganization()->getKey())->exists()) {
                    $fail('There is already a client with that name.');
                }
            }],
            'short_name' => ['sometimes', 'nullable', 'string', 'max:20'],
            'timezone' => ['required', Rule::in(timezone_identifiers_list())],
            'asset_fields' => ['sometimes', 'array'],
            'asset_fields.*' => ['in:hidden,optional,required'],
            'default_asset_field' => ['sometimes', 'nullable', 'bail', 'string', Rule::in(array_keys(Tenant::CONFIGURABLE_ASSET_FIELDS)),
                fn (string $attribute, mixed $value, \Closure $fail) => ($data['asset_fields'][$value] ?? null) !== 'hidden' || $fail('Pick a field that shows.')],
            'lifecycle_warning_months' => ['sometimes', 'required', 'integer', 'min:0', 'max:60'],
            'lifecycle_years' => ['sometimes', 'array'],
            'lifecycle_years.*' => ['nullable', 'integer', 'min:1', 'max:30'],
            'qr_message' => ['sometimes', 'nullable', 'string', 'max:300'],
            'qr_contact' => ['sometimes', 'nullable', 'string', 'max:120'],
            'qr_reward_text' => ['sometimes', 'nullable', 'string', 'max:200'],
            'service_reminder_days' => ['sometimes', 'nullable', 'regex:/^\s*\d{1,3}(\s*,\s*\d{1,3})*\s*$/'],
            'reminder_users' => ['sometimes', 'nullable', 'array', 'max:50'],
            'reminder_users.*' => ['string', fn (string $attribute, mixed $value, \Closure $fail) => User::where('public_id', $value)->whereNull('deactivated_at')->exists() || $fail('Pick one of the listed people.')],
            'reminder_emails' => ['sometimes', 'nullable', 'array', 'max:20'],
            'reminder_emails.*' => ['string', 'email', 'max:255'],
        ], ['service_reminder_days.regex' => 'Enter numbers of days separated by commas, such as 30, 7, 1.', 'reminder_emails.*.email' => 'Enter a full email address, such as it@example.com.'])->validate();
    }
}
