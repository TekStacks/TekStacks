<?php

namespace App\Renewals;

use App\Mail\MailSwitch;
use App\Models\Organization;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Collection;

/**
 * A Who is reminded list: users and plain email addresses reminded of every service and license renewal, on top of
 * each record's own subscribers. The company has one, and a client of a company that manages clients may have its own,
 * which replaces the company's for that client's records. Read each time, never copied onto records.
 */
final class ReminderList
{
    /** @var Collection<int, User>|null */
    private ?Collection $users = null;

    /**
     * @param  list<string>  $userIds  public ids of users in the company
     * @param  list<string>  $emails  plain addresses, lowercased
     */
    private function __construct(private readonly Tenant $tenant, private readonly array $userIds, private readonly array $emails, private readonly ?Organization $client = null) {}

    /** The company's own list. */
    public static function of(Tenant $tenant): self
    {
        $settings = $tenant->settings ?? [];

        return new self($tenant, array_values($settings['reminder_users'] ?? []), array_values($settings['reminder_emails'] ?? []));
    }

    /**
     * The list for records in $organization: the client's own when the company manages clients and that list reaches
     * anyone, else the company's.
     */
    public static function for(Organization $organization): self
    {
        $tenant = $organization->tenant;
        if ($tenant->managesClients() && ! $organization->isTheTenantItself()) {
            $own = self::client($organization);
            if (! $own->reachesNobody()) {
                return $own;
            }
        }

        return self::of($tenant);
    }

    /** A client's own list as it was set, empty when it has none. */
    public static function client(Organization $organization): self
    {
        $list = $organization->reminder_list ?? [];

        return new self($organization->tenant, array_values($list['users'] ?? []), array_values($list['emails'] ?? []), $organization);
    }

    /** Whose list it is, told to someone on it: "your company's", or the client's name with "'s" for a client's own. */
    public function yours(): string
    {
        return $this->client === null ? "your company's" : $this->client->name."'s";
    }

    /** Whose list it is, for a sentence: "the company's", or the client's name with "'s" for a client's own. */
    public function whose(): string
    {
        return $this->client === null ? "the company's" : $this->client->name."'s";
    }

    /**
     * Whether the list has no active user and no address that is mailed, in which case adding a record puts its adder
     * on that record's list.
     */
    public function reachesNobody(): bool
    {
        return $this->mailedEmails() === [] && $this->users()->isEmpty();
    }

    /** Whether $user is reminded of every record by the list, as a listed user or by a listed address. */
    public function includes(User $user): bool
    {
        return $this->users()->contains($user) || in_array(mb_strtolower((string) $user->email), $this->mailedEmails(), true);
    }

    /** @return list<string> the listed addresses that are mailed: none while mail is off, as they have no Inbox */
    private function mailedEmails(): array
    {
        return MailSwitch::on() ? $this->emails : [];
    }

    /** @return Collection<int, User> the active users on the list */
    public function users(): Collection
    {
        if ($this->userIds === []) {
            return collect();
        }

        return $this->users ??= User::query()->where('tenant_id', $this->tenant->getKey())->whereIn('public_id', $this->userIds)
            ->whereNull('deactivated_at')->orderBy('name')->get();
    }

    /** @return list<string> */
    public function emails(): array
    {
        return $this->emails;
    }

    /**
     * Who a record with these subscribers reminds, by name, for its page: the list's people and addresses, then its
     * own active subscribers who are not already on the list.
     *
     * @param  Collection<int, User>  $subscribers
     * @return array{listed: list<string>, extra: list<string>}
     */
    public function names(Collection $subscribers): array
    {
        $listed = $this->users();
        $emails = collect($this->mailedEmails())->reject(fn (string $email) => $listed->contains(fn (User $user) => mb_strtolower((string) $user->email) === $email));

        return [
            'listed' => [...$listed->pluck('name')->all(), ...$emails->values()->all()],
            'extra' => $subscribers->filter->isActive()->reject(fn (User $user) => $this->includes($user))->pluck('name')->values()->all(),
        ];
    }

    /**
     * Who a record with these subscribers reminds: the list's active users, its own active subscribers, then the
     * list's addresses, each address once. Plain addresses are left out while mail is off, as they have no Inbox.
     *
     * @param  Collection<int, User>  $subscribers
     * @return list<array{0: object, 1: bool}> each recipient, and whether they are reminded because of the list
     */
    public function recipients(Collection $subscribers): array
    {
        $seen = [];
        $out = [];
        $add = function (object $to, string $email, bool $listed) use (&$seen, &$out) {
            $key = mb_strtolower(trim($email));
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = [$to, $listed];
            }
        };

        foreach ($this->users() as $user) {
            $add($user, (string) $user->email, true);
        }
        foreach ($subscribers->filter->isActive() as $user) {
            $add($user, (string) $user->email, $this->includes($user));
        }
        foreach ($this->mailedEmails() as $email) {
            $add((new AnonymousNotifiable)->route('mail', $email), $email, true);
        }

        return $out;
    }
}
