<?php

namespace App\Files;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Models\File;
use App\Models\FileShare;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Str;

/**
 * Public links to files. A link is found by its token's hash; the token is also kept encrypted so the file page can
 * show and copy the link again. Making and turning off a link needs files.manage and the plan's files.
 */
class ShareLinks
{
    /** A file has one link at a time: making a new one turns the old one off. Returns the address. */
    public function create(?Actor $actor, File $file, User $by, ?DateTimeInterface $expires = null): string
    {
        SaveFile::authorize($actor);
        abort_if($file->isDeleted(), 422);
        $replaced = $file->shares()->get()->filter(fn (FileShare $old) => $old->isLive())
            ->each(fn (FileShare $old) => $old->forceFill(['revoked_at' => now()])->save())->count();
        $token = Str::random(40);

        $share = new FileShare;
        $share->forceFill([
            'tenant_id' => $file->tenant_id,
            'file_id' => $file->getKey(),
            'token_hash' => self::hash($token),
            'token' => $token,
            'expires_at' => $expires,
            'created_by_user_id' => $by->getKey(),
        ])->save();

        Audit::record('file', 'shared', $file, array_filter([
            'file' => $file->name,
            'works until' => $expires ? $expires->format('M j, Y g:i A T') : 'turned off',
            'replaced the earlier link' => $replaced ? 'yes' : null,
        ]));

        return $file->tenant->route('files.shared', ['token' => $token]);
    }

    public function turnOff(?Actor $actor, FileShare $share, User $by): void
    {
        SaveFile::authorize($actor);
        $share->forceFill(['revoked_at' => now()])->save();

        Audit::record('file', 'share_turned_off', $share->file, [
            'file' => $share->file->name,
            'made by' => $share->createdBy?->name ?? 'someone',
            'made on' => $share->created_at->format('M j, Y g:i A T'),
            'opened' => $share->downloads,
        ]);
    }

    /** The live share for a token on this company's host, or null. */
    public function find(string $token): ?FileShare
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return null;
        }

        $share = FileShare::where('token_hash', self::hash($token))->with('file.currentVersion')->first();

        return $share?->isLive() && $share->file && $share->file->archived_at === null ? $share : null;
    }

    /** The link that works now, if any. */
    public function current(File $file): ?FileShare
    {
        return $file->shares()->with('createdBy')->get()->first(fn (FileShare $share) => $share->isLive());
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
