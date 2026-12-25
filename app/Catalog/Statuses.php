<?php

namespace App\Catalog;

use App\Auth\Actor;
use App\Models\Asset;
use App\Models\Status;
use App\Tenancy\OrganizationScope;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The company's equipment statuses: names, colors, order, and which status carries each role. Each needs
 * catalog.manage.
 */
final class Statuses
{
    /** @param  array{name?: string, color?: string}  $data */
    public function save(?Actor $actor, ?Status $status, array $data): Status
    {
        Authorize::to($actor, 'catalog.manage');

        $data = Arr::only($data, ['name', 'color']);
        if (array_key_exists('name', $data)) {
            $data['name'] = trim((string) $data['name']);
        }
        $sometimes = $status === null ? [] : ['sometimes'];
        Validator::make($data, [
            'name' => [...$sometimes, 'required', 'string', 'max:60', fn (string $attribute, mixed $value, \Closure $fail) => ! Status::where('name', $value)->whereKeyNot($status?->getKey() ?? 0)->exists()
                || $fail('There is already a status with that name.')],
            'color' => [...$sometimes, 'required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ])->validate();

        if ($status !== null) {
            $status->update($data);

            return $status;
        }

        return Status::create([...$data, 'sort' => (int) Status::max('sort') + 1]);
    }

    /**
     * Puts the statuses given in this order, first to last. Not audited.
     *
     * @param  iterable<Status>  $statuses
     */
    public function reorder(?Actor $actor, iterable $statuses): void
    {
        Authorize::to($actor, 'catalog.manage');

        DB::transaction(function () use ($statuses) {
            foreach (array_values([...$statuses]) as $i => $status) {
                Status::whereKey($status->getKey())->update(['sort' => $i + 1]);
            }
        });
    }

    /**
     * Gives a role to another status. Equipment keeps the status it is in; the role it carries follows, so the status
     * column of each asset is updated.
     */
    public function moveRole(?Actor $actor, Status $to, string $role): void
    {
        Authorize::to($actor, 'catalog.manage');
        Validator::make(['role' => $role], ['role' => ['required', Rule::in(array_keys(Status::ROLES))]])->validate();

        if ($to->role === $role) {
            return;
        }
        if ($to->role !== null) {
            throw ValidationException::withMessages(['role' => "{$to->name} is already used for ".mb_strtolower(Status::ROLES[$to->role]).'. Give that to another status first.']);
        }
        if ($to->archived_at !== null) {
            throw new Conflict('An archived status cannot carry a role.');
        }

        DB::transaction(function () use ($to, $role) {
            $from = Status::where('role', $role)->first();
            $from?->forceFill(['role' => null])->save();
            $to->forceFill(['role' => $role])->save();

            // Each asset's stored role follows its status.
            foreach (array_filter([$from, $to]) as $status) {
                Asset::withoutGlobalScope(OrganizationScope::class)->where('status_id', $status->getKey())
                    ->update(['status' => $status->behavior()->value]);
            }
        });
    }

    public function archive(?Actor $actor, Status $status, bool $archived = true): void
    {
        Authorize::to($actor, 'catalog.manage');
        if ($archived && $status->role !== null) {
            throw new Conflict("{$status->name} is the status for ".mb_strtolower(Status::ROLES[$status->role]).' and cannot be archived.');
        }

        $status->forceFill(['archived_at' => $archived ? now() : null])->save();
    }

    /** Removes a status, for an import undone before anything used it. One carrying a role is never removed. */
    public function delete(?Actor $actor, Status $status): void
    {
        Authorize::to($actor, 'catalog.manage');
        if ($status->role !== null) {
            throw new Conflict("{$status->name} is the status for ".mb_strtolower(Status::ROLES[$status->role]).' and cannot be deleted.');
        }

        $status->delete();
    }
}
