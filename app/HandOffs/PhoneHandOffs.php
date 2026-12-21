<?php

namespace App\HandOffs;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Features\Feature;
use App\Files\RecordPhotos;
use App\Files\SaveFile;
use App\Locations\LocationImage;
use App\Models\Asset;
use App\Models\Location;
use App\Models\PhoneHandOff;
use App\Models\Rack;
use App\Models\User;
use App\Support\PublicId;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The phone as the computer's camera. A person on a computer lends one task to their phone through a link that works
 * for ten minutes, for the first phone that opens it: photos of a rack, a location's image, or scans into the add
 * equipment form's tag or serial or into the search box. Starting one needs what the task itself needs; each photo is
 * saved through RecordPhotos as that person, so the plan, permission and storage limit are checked again.
 */
class PhoneHandOffs
{
    /** The link's secret: ten characters a person can type, about 58 bits, alive ten minutes for one phone. */
    public const TOKEN_LENGTH = 10;

    /** Fields a scan can fill, as the phone names them. */
    public const FIELDS = ['asset_tag' => 'Asset tag', 'serial_number' => 'Serial number', 'search' => 'Search', 'rack_u' => 'the rack walkthrough'];

    public function __construct(private readonly RecordPhotos $photos, private readonly LocationImage $images) {}

    /**
     * A new hand off, with its token, which is shown once in the QR code and never stored.
     *
     * @return array{0: PhoneHandOff, 1: string}
     */
    public function start(Actor $actor, User $by, string $kind, ?Model $subject = null, ?string $field = null): array
    {
        self::authorize($actor, $kind, $subject, $field);

        $tenancy = app(Tenancy::class);
        $token = PublicId::characters(self::TOKEN_LENGTH);
        $handOff = new PhoneHandOff;
        $handOff->forceFill([
            'organization_id' => $subject?->getAttribute('organization_id') ?? ($tenancy->viewingAllOrganizations() ? null : $tenancy->organization()->getKey()),
            'user_id' => $by->getKey(),
            'kind' => $kind,
            'field' => $kind === PhoneHandOff::SCAN ? $field : null,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'token_hash' => self::hash($token),
            'expires_at' => now()->addMinutes(PhoneHandOff::MINUTES),
        ])->save();
        $handOff->setRelation('subject', $subject);

        Audit::record('phone_hand_off', 'started', $subject, ['task' => self::task($handOff)]);

        return [$handOff, $token];
    }

    /**
     * What a task needs: photos, and a location's image, need what adding a photo needs (files.manage and the plan's
     * Files, in one client); a scan into the equipment form needs adding or editing equipment; a scan into the rack
     * walkthrough needs managing the network; a scan into the search box needs only a person.
     *
     * @throws AuthorizationException
     */
    public static function authorize(?Actor $actor, string $kind, ?Model $subject, ?string $field): void
    {
        if ($kind === PhoneHandOff::PHOTOS && $subject instanceof Rack) {
            SaveFile::authorize($actor);
            Authorize::to($actor, 'files.view');

            return;
        }

        if ($kind === PhoneHandOff::IMAGE && $subject instanceof Location) {
            LocationImage::authorize($actor);
            Authorize::to($actor, 'files.view');

            return;
        }

        if ($kind === PhoneHandOff::SCAN && in_array($field, ['asset_tag', 'serial_number'], true) && ($subject === null || $subject instanceof Asset)) {
            Authorize::to($actor, $subject instanceof Asset ? 'assets.update' : 'assets.create');

            return;
        }

        if ($kind === PhoneHandOff::SCAN && $field === 'rack_u' && $subject instanceof Rack) {
            Authorize::to($actor, 'network.manage', Feature::Network);

            return;
        }

        if ($kind === PhoneHandOff::SCAN && $field === 'search' && $subject === null) {
            return;
        }

        throw new InvalidArgumentException('A phone cannot do that.');
    }

    public static function allowed(?Actor $actor, string $kind, ?Model $subject = null, ?string $field = null): bool
    {
        try {
            self::authorize($actor, $kind, $subject, $field);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    /** The open hand off a token names, on this company's host (the tenant scope finds no other company's). */
    public function find(string $token): ?PhoneHandOff
    {
        if (! preg_match('/^[A-Za-z0-9]{'.self::TOKEN_LENGTH.'}$/', $token)) {
            return null;
        }

        $handOff = PhoneHandOff::where('token_hash', self::hash($token))->with('user')->first();

        return $handOff?->isOpen() && $handOff->user?->isActive() ? $handOff : null;
    }

    /**
     * The first phone to open the link holds it. Returns the secret to give a phone that has just claimed it, true for
     * the phone that already holds it (its $secret matches), and false for any other.
     */
    public function claim(PhoneHandOff $handOff, ?string $secret, ?string $agent): string|bool
    {
        if ($handOff->claimed_at !== null) {
            return $secret !== null && hash_equals((string) $handOff->claim_hash, self::hash($secret));
        }

        $new = Str::random(40);
        $won = PhoneHandOff::whereKey($handOff->getKey())->whereNull('claimed_at')
            ->update(['claimed_at' => now(), 'claim_hash' => self::hash($new), 'claim_agent' => Str::limit((string) $agent, 250, ''), 'updated_at' => now()]);
        if ($won === 0) {
            return false;
        }

        $handOff->refresh();
        Audit::record('phone_hand_off', 'phone_connected', $handOff->subject, ['task' => self::task($handOff)]);

        return $new;
    }

    /**
     * A photo from the phone, saved to the record as the person who started the hand off. For a location's image, each
     * photo replaces the one before.
     */
    public function photo(PhoneHandOff $handOff, UploadedFile $upload): void
    {
        abort_unless(in_array($handOff->kind, [PhoneHandOff::PHOTOS, PhoneHandOff::IMAGE], true) && $handOff->isOpen(), 410);
        $this->assertRoom($handOff);
        $subject = $handOff->subject ?? abort(410);

        $file = $handOff->kind === PhoneHandOff::IMAGE && $subject instanceof Location
            ? $this->images->set($handOff->user, $subject, $upload, $handOff->user, 'their phone')
            : $this->photos->add($handOff->user, $subject, $upload, $handOff->user, self::name($subject).' '.now()->format('Y-m-d H.i.s'), ['from' => 'their phone']);
        $this->remember($handOff, 'photo', $file->public_id);
    }

    /** One scanned value, for the computer to put in its field. */
    public function scan(PhoneHandOff $handOff, string $value): void
    {
        abort_unless($handOff->kind === PhoneHandOff::SCAN && $handOff->isOpen(), 410);
        $value = trim($value);
        throw_if($value === '' || mb_strlen($value) > 255, ValidationException::withMessages(['value' => 'That code could not be read. Scan it again.']));
        $this->assertRoom($handOff);
        self::authorize($handOff->user, $handOff->kind, $handOff->subject, $handOff->field);

        $this->remember($handOff, 'scan', $value);
    }

    /** Ends the hand off: the computer's dialog closed, or the phone tapped Done. */
    public function close(PhoneHandOff $handOff): void
    {
        if ($handOff->closed_at === null) {
            $handOff->forceFill(['closed_at' => now()])->save();
        }
    }

    /** What the phone is doing, in words: "Take photos for rack OPS-R1", "Scan into Asset tag". */
    public static function task(PhoneHandOff $handOff): string
    {
        if ($handOff->kind === PhoneHandOff::PHOTOS) {
            return 'Take photos for rack '.self::name($handOff->subject);
        }
        if ($handOff->kind === PhoneHandOff::IMAGE) {
            return 'Take the image for location '.self::name($handOff->subject);
        }

        return match ($handOff->field) {
            'search' => 'Scan a tag, serial or label to search for',
            'rack_u' => 'Scan equipment into rack '.self::name($handOff->subject),
            default => 'Scan into '.(self::FIELDS[$handOff->field] ?? 'the field'),
        };
    }

    /** The record's name, the only thing about it the phone page shows. */
    public static function name(?Model $subject): string
    {
        return match (true) {
            $subject instanceof Rack, $subject instanceof Location => $subject->name,
            $subject instanceof Asset => $subject->networkName(),
            default => '',
        };
    }

    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    private function assertRoom(PhoneHandOff $handOff): void
    {
        throw_if(count($handOff->resultList()) >= PhoneHandOff::MAX_RESULTS,
            ValidationException::withMessages(['value' => 'That is as many as one link takes. Start again from your computer.']));
    }

    /** Adds to the list under a row lock, so two uploads finishing together both count. */
    private function remember(PhoneHandOff $handOff, string $type, string $value): void
    {
        DB::transaction(function () use ($handOff, $type, $value) {
            $locked = PhoneHandOff::whereKey($handOff->getKey())->lockForUpdate()->firstOrFail();
            $locked->forceFill(['results' => [...$locked->resultList(), ['type' => $type, 'value' => $value, 'at' => now()->toIso8601String()]]])->save();
            $handOff->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
