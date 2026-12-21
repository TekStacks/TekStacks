<?php

namespace App\Auth\SignIn;

use App\Models\SignInCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Emailed one-time codes: six digits, ten minutes, five attempts
 * (the fifth miss burns the code), stored only as an HMAC under a derived key
 * and checked under a row lock. A code belongs to one account of one type.
 */
class SignInCodes
{
    public const DIGITS = 6;

    public const LIFETIME_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public const MAX_RESENDS = 3;

    /** @return array{0: SignInCode, 1: string} the row and the plain code to mail */
    public function issue(Model $owner, ?string $previousId = null, ?string $ip = null, ?string $userAgent = null): array
    {
        return DB::transaction(function () use ($owner, $previousId, $ip, $userAgent) {
            if ($previousId !== null) {
                $this->invalidate($previousId);
            }

            $code = str_pad((string) random_int(0, 999999), self::DIGITS, '0', STR_PAD_LEFT);

            $row = SignInCode::create([
                'owner_type' => $owner->getMorphClass(),
                'owner_id' => $owner->getKey(),
                'code_hash' => self::hash($owner, $code),
                'sent_to' => $owner->email,
                'attempts' => 0,
                'expires_at' => now()->addMinutes(self::LIFETIME_MINUTES),
                'ip' => $ip,
                'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
            ]);

            return [$row, $code];
        });
    }

    public function check(?string $codeId, Model $owner, string $code): SignInCodeCheck
    {
        $code = preg_replace('/[\s-]+/', '', $code);

        return DB::transaction(function () use ($codeId, $owner, $code) {
            $row = $codeId === null ? null : SignInCode::whereKey($codeId)
                ->where('owner_type', $owner->getMorphClass())->where('owner_id', $owner->getKey())
                ->lockForUpdate()->first();

            if ($row === null || $row->consumed_at !== null) {
                return SignInCodeCheck::Unavailable;
            }

            if ($row->expires_at->lte(now())) {
                return SignInCodeCheck::Expired;
            }

            $row->attempts++;

            if (hash_equals($row->code_hash, self::hash($owner, $code))) {
                $row->consumed_at = now();
                $row->save();

                return SignInCodeCheck::Passed;
            }

            if ($row->attempts >= self::MAX_ATTEMPTS) {
                $row->consumed_at = now();
                $row->save();

                return SignInCodeCheck::Burned;
            }

            $row->save();

            return SignInCodeCheck::Failed;
        });
    }

    public function invalidate(string $codeId): void
    {
        SignInCode::whereKey($codeId)->whereNull('consumed_at')->update(['consumed_at' => now()]);
    }

    public function find(?string $codeId): ?SignInCode
    {
        return $codeId === null ? null : SignInCode::find($codeId);
    }

    public function secondsUntilResend(?SignInCode $code): int
    {
        return $code === null ? 0 : max(0, self::RESEND_COOLDOWN_SECONDS - (int) $code->created_at->diffInSeconds(now()));
    }

    public static function hash(Model $owner, string $code): string
    {
        $key = hash_hmac('sha256', 'sign-in-code', (string) config('app.key'), true);

        return hash_hmac('sha256', $owner->getMorphClass().'|'.$owner->getKey().'|'.$code, $key);
    }

    /** j***@example.com */
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domain;
    }
}
