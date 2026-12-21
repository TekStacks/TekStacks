<?php

namespace App\Auth\SignIn;

use App\Audit\Audit;
use App\Auth\Devices\KnownDevices;
use App\Auth\Devices\NewSignIns;
use App\Auth\PasskeyRejected;
use App\Auth\Passkeys;
use App\Auth\StepUp;
use App\Auth\TwoFactor\TwoFactorManager;
use App\Models\User;
use App\Notifications\SignInCodeNotification;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The only code that starts an interactive session. A front door
 * proves one factor and calls start(); the policy decides whether the session
 * begins now or a pending sign in waits for the second step at the verify page.
 * Guard aware: platform admins and company users go through the same rules.
 */
class SignInGate
{
    public const MAX_SECOND_STEP_ATTEMPTS = 5;

    public const SECOND_STEP_DECAY_SECONDS = 60;

    /** Wrong second step codes allowed per account in a day, so a slow steady guesser is stopped too. */
    public const MAX_DAILY_SECOND_STEP_FAILURES = 30;

    public const METHOD_SESSION_KEY = 'auth.method';

    public const SIGNED_IN_AT_SESSION_KEY = 'auth.signed_in_at';

    public const METHOD_ATTRIBUTE = 'signin.method';

    public const SECOND_STEP_ATTRIBUTE = 'signin.second_step';

    public function __construct(
        private readonly Request $request,
        private readonly SecondStepPolicy $policy,
        private readonly SignInCodes $codes,
        private readonly SecurityMail $mail,
    ) {}

    /** The session key holding this guard's stamped session generation. */
    public static function generationKey(string $guard): string
    {
        return "auth.session_generation.{$guard}";
    }

    public function start(Authenticatable $account, string $guard, SignInMethod $method, string $origin = 'login'): SignInOutcome
    {
        // Every way in passes here, so a turned off account is refused whichever method proved it.
        if (method_exists($account, 'isActive') && ! $account->isActive()) {
            throw new SignInRefused('This account is turned off. Ask your administrator.');
        }
        $this->refuseClosedMethod($account, $method);

        $session = $this->session();
        PendingSignIn::forget($session);

        $step = $this->policy->for($account, $method);

        if ($step === SecondStep::None) {
            $this->complete($account, $guard, $method, SecondStep::None, $session->get('url.intended'));

            return SignInOutcome::Completed;
        }

        $pending = PendingSignIn::begin($guard, $account->getAuthIdentifier(), $method, $origin, $step, $session->get('url.intended'));

        if ($step === SecondStep::EmailedCode) {
            $pending = $pending->withCode($this->sendCode($account), 0);
        }

        $pending->store($session);

        return SignInOutcome::NeedsSecondStep;
    }

    public function verify(string $code): SignInOutcome
    {
        $pending = $this->pending() ?? throw new SignInRefused('Your sign in has expired. Please sign in again.');
        $account = $this->account($pending);

        // Password sign in paused while this sign in waited for its second step.
        if ($pending->method === SignInMethod::password() && $account instanceof User && $account->refusesPasswordSignIn(KnownDevices::current($account) !== null)) {
            $this->refuse('Reset your password to sign in.');
        }

        foreach ($this->limiterKeys($pending) as $key) {
            if (RateLimiter::tooManyAttempts($key, self::MAX_SECOND_STEP_ATTEMPTS)) {
                throw new SecondStepFailed('Too many attempts. Please try again in '.RateLimiter::availableIn($key).' seconds.');
            }
        }
        if (RateLimiter::tooManyAttempts($this->dailyKey($pending), self::MAX_DAILY_SECOND_STEP_FAILURES)) {
            throw new SecondStepFailed('Too many wrong codes today. Try again tomorrow, or sign in with a passkey.');
        }

        if ($pending->step === SecondStep::Passkey) {
            throw new SecondStepFailed('Sign in with your passkey.');
        }

        if ($pending->step === SecondStep::Totp) {
            return $this->verifyTotp($pending, $account, $code);
        }

        $result = trim($code) === '' ? SignInCodeCheck::Failed : $this->codes->check($pending->codeId, $account, $code);

        if ($result !== SignInCodeCheck::Passed) {
            Audit::record('auth', 'sign_in_code_failed', $account, ['result' => $result->value]);
            foreach ($this->limiterKeys($pending) as $key) {
                RateLimiter::hit($key, self::SECOND_STEP_DECAY_SECONDS);
            }
            RateLimiter::hit($this->dailyKey($pending), 86400);

            match ($result) {
                SignInCodeCheck::Burned, SignInCodeCheck::Unavailable => $this->refuse('Too many wrong codes. Please sign in again.'),
                SignInCodeCheck::Expired => throw new SecondStepFailed('That code has expired. Send a new code and try again.'),
                default => throw new SecondStepFailed('That code is not valid.'),
            };
        }

        Audit::record('auth', 'sign_in_code_passed', $account);
        $this->markInboxProven($account, $pending);
        foreach ($this->limiterKeys($pending) as $key) {
            RateLimiter::clear($key);
        }

        $this->complete($account, $pending->guard, $pending->method, SecondStep::EmailedCode, $pending->intendedUrl);

        return SignInOutcome::Completed;
    }

    /** Six digits are checked against the app; anything else as a recovery code. */
    private function verifyTotp(PendingSignIn $pending, Authenticatable&Model $account, string $code): SignInOutcome
    {
        $code = preg_replace('/\s+/', '', $code);
        $twoFactor = app(TwoFactorManager::class);
        $isTotp = preg_match('/^\d{6}$/', $code) === 1;
        $passed = $code !== '' && ($isTotp ? $twoFactor->verifyCode($account, $code) : $twoFactor->consumeRecoveryCode($account, $code));

        if (! $passed) {
            Audit::record('auth', 'two_factor_failed', $account);
            foreach ($this->limiterKeys($pending) as $key) {
                RateLimiter::hit($key, self::SECOND_STEP_DECAY_SECONDS);
            }
            RateLimiter::hit($this->dailyKey($pending), 86400);

            throw new SecondStepFailed('That code is not valid.');
        }

        foreach ($this->limiterKeys($pending) as $key) {
            RateLimiter::clear($key);
        }

        $this->complete($account, $pending->guard, $pending->method, SecondStep::Totp, $pending->intendedUrl, $isTotp ? 'totp' : 'recovery_code');

        return SignInOutcome::Completed;
    }

    /** The passkey second step: the account's own passkey finishes the sign in (SecondStepPolicy). */
    public function verifyPasskey(array $credential): SignInOutcome
    {
        $pending = $this->pending() ?? throw new SignInRefused('Your sign in has expired. Please sign in again.');
        if ($pending->step !== SecondStep::Passkey) {
            throw new SignInRefused('Your sign in has expired. Please sign in again.');
        }
        $account = $this->account($pending);
        if (RateLimiter::tooManyAttempts($this->dailyKey($pending), self::MAX_DAILY_SECOND_STEP_FAILURES)) {
            throw new SecondStepFailed('Too many failed tries today. Try again tomorrow.');
        }

        try {
            app(Passkeys::class)->verify($credential, $account, $pending->guard);
        } catch (PasskeyRejected $e) {
            RateLimiter::hit($this->dailyKey($pending), 86400);
            throw new SecondStepFailed($e->getMessage());
        }
        StepUp::stampPasskey($pending->guard);
        $this->complete($account, $pending->guard, $pending->method, SecondStep::Passkey, $pending->intendedUrl);

        return SignInOutcome::Completed;
    }

    public function resend(): void
    {
        $pending = $this->pending();

        if ($pending === null || $pending->step !== SecondStep::EmailedCode) {
            throw new SignInRefused('Your sign in has expired. Please sign in again.');
        }

        if ($pending->resends >= SignInCodes::MAX_RESENDS) {
            throw new SecondStepFailed('No more codes can be sent for this sign in. Please sign in again.');
        }

        $wait = $this->codes->secondsUntilResend($this->codes->find($pending->codeId));

        if ($wait > 0) {
            throw new SecondStepFailed("Please wait {$wait} seconds before asking for a new code.");
        }

        $pending->withCode($this->sendCode($this->account($pending), $pending->codeId), $pending->resends + 1)->store($this->session());
    }

    public function pending(?string $guard = null): ?PendingSignIn
    {
        $pending = PendingSignIn::fromSession($this->session());

        if ($pending === null || ($guard !== null && $pending->guard !== $guard)) {
            return null;
        }

        if ($pending->isExpired()) {
            PendingSignIn::forget($this->session());

            return null;
        }

        return $pending;
    }

    public function cancel(): void
    {
        PendingSignIn::forget($this->session());
    }

    public function codeSentTo(PendingSignIn $pending): ?string
    {
        return $pending->step === SecondStep::EmailedCode ? SignInCodes::mask((string) $this->account($pending)->email) : null;
    }

    private function complete(Authenticatable $account, string $guard, SignInMethod $method, SecondStep $step, ?string $intendedUrl, ?string $stepLabel = null): void
    {
        // Checked again here: a sign in waiting for its second step may have started before a provider became the only way in.
        $this->refuseClosedMethod($account, $method);
        $this->request->attributes->set(self::METHOD_ATTRIBUTE, $method->value);
        $this->request->attributes->set(self::SECOND_STEP_ATTRIBUTE, $stepLabel ?? $step->value);

        if ($account instanceof User) {
            app(NewSignIns::class)->record($account, $method);
        }

        Auth::guard($guard)->login($account);

        $session = $this->session();
        $session->regenerate();
        PendingSignIn::forget($session);
        $session->put(self::METHOD_SESSION_KEY, $method->value);
        $session->put(self::SIGNED_IN_AT_SESSION_KEY, now()->getTimestamp());
        $session->put(self::generationKey($guard), (int) ($account->session_generation ?? 1));

        if ($intendedUrl !== null) {
            $session->put('url.intended', $intendedUrl);
        }
    }

    /** Issues and mails a code, spending $previousId. A failed send refuses the sign in. */
    private function sendCode(Authenticatable&Model $account, ?string $previousId = null): string
    {
        [$row, $code] = $this->codes->issue($account, $previousId, $this->request->ip(), $this->request->userAgent());

        if (! $this->mail->send($account, new SignInCodeNotification($code, KnownDevices::label($this->request->userAgent()), $this->request->ip(), $this->securityUrl($account)))) {
            $this->codes->invalidate((string) $row->getKey());
            $this->refuse('We could not send your sign in code. Please try again in a few minutes.');
        }

        Audit::record('auth', 'sign_in_code_sent', $account);

        return (string) $row->getKey();
    }

    /** Where the account adds a passkey or an authenticator app, so the next sign in skips the email. */
    private function securityUrl(Authenticatable&Model $account): string
    {
        return $account instanceof User ? $account->tenant->route('security') : route('admin.security');
    }

    /** A passed code proves the inbox it was sent to. */
    private function markInboxProven(Authenticatable $account, PendingSignIn $pending): void
    {
        $row = $this->codes->find($pending->codeId);

        if ($account instanceof MustVerifyEmail && ! $account->hasVerifiedEmail() && $row !== null && strcasecmp($row->sent_to, (string) $account->email) === 0) {
            $account->markEmailAsVerified();
            event(new Verified($account));
        }
    }

    /** The account a pending sign in is for, for the passkey step's options. */
    public function accountFor(PendingSignIn $pending): Authenticatable&Model
    {
        return $this->account($pending);
    }

    private function account(PendingSignIn $pending): Authenticatable&Model
    {
        $account = Auth::guard($pending->guard)->getProvider()->retrieveById($pending->accountId);

        return $account ?? $this->refuse('Your sign in has expired. Please sign in again.');
    }

    private function refuseClosedMethod(Authenticatable $account, SignInMethod $method): void
    {
        if (! $account instanceof User || ! in_array($method, [SignInMethod::password(), SignInMethod::passkey()], true)) {
            return;
        }
        if ($only = app(SignInProviders::class)->onlyWayIn($account->tenant)) {
            $this->refuse("This company signs in with {$only->label()}.");
        }
    }

    private function refuse(string $message): never
    {
        PendingSignIn::forget($this->session());

        throw new SignInRefused($message);
    }

    private function dailyKey(PendingSignIn $pending): string
    {
        return "signin-second-step-daily|{$pending->guard}|{$pending->accountId}";
    }

    /** @return list<string> */
    private function limiterKeys(PendingSignIn $pending): array
    {
        return [
            "signin-second-step|pending|{$pending->id}",
            "signin-second-step|{$pending->guard}|{$pending->accountId}",
        ];
    }

    /** The request's session, or the app's store when the request has none attached (a Livewire test call). */
    private function session(): Session
    {
        return $this->request->hasSession() ? $this->request->session() : app('session.store');
    }
}
