<?php

namespace App\Actions\Users;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Auth\PlatformStaff;
use App\Auth\SignIn\SecurityMail;
use App\Mail\MailSwitch;
use App\Models\User;
use App\Notifications\Auth\EmailChangeLink;
use App\Notifications\Security\SecurityNotice;
use App\Notifications\UserInvited;
use App\Notifications\Users\EmailCorrectedWithoutMail;
use App\Support\LinkToken;
use App\Tenancy\TenantScope;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * An admin, or TekStacks support, corrects a person's name or email. A new email waits for a link sent to it, and the
 * person is told at their current address; support's requests are also told to the company's other Admins.
 * With the install's mail off the new email applies at once and the person is told in their Inbox.
 */
class UpdateUserDetails
{
    use ManagesOtherUsers;

    public function __construct(private readonly SecurityMail $mail) {}

    public function __invoke(Actor $by, User $user, string $name, string $email): void
    {
        $this->ensureMayManage($by, $user);
        $email = Str::lower(trim($email));
        $name = trim($name);
        $emailChanged = $email !== Str::lower($user->email);

        if ($emailChanged && User::withoutGlobalScope(TenantScope::class)->where('tenant_id', $user->tenant_id)->where('email', $email)->whereKeyNot($user->getKey())->exists()) {
            throw ValidationException::withMessages(['email' => 'Someone with that email is already a user here.']);
        }

        if (! $emailChanged) {
            $user->forceFill(['name' => $name])->save();

            return;
        }
        if ($user->isInvitationPending() && $by instanceof PlatformStaff) {
            throw ValidationException::withMessages(['email' => 'They have not accepted their invitation. One of the company\'s Admins corrects the address and invites them again.']);
        }
        if ($user->isInvitationPending()) {
            // Nobody has signed in to it yet: the invitation itself goes to the corrected address. With mail off the
            // caller shows a fresh join link instead (MakeInvitationLink), which voids the one given before.
            $old = $user->email;
            $user->forceFill(['name' => $name, 'email' => $email, 'email_verified_at' => null])->save();
            Audit::record('user', 'details_changed', $user, ['email' => $old.' to '.$email]);
            if (MailSwitch::on()) {
                $user->notify(new UserInvited($by));
            }

            return;
        }

        if (MailSwitch::off()) {
            $this->applyWithoutMail($by, $user, $name, $email);

            return;
        }

        // Waits for the new address: until the link sent there is clicked, sign in codes, resets and everything else
        // still go to the current address.
        $secret = Str::random(40);
        $user->forceFill(['name' => $name, 'pending_email' => $email, 'pending_email_code' => Hash::make($secret), 'pending_email_attempts' => 0,
            'pending_email_expires_at' => now()->addDays(EmailChangeLink::VALID_DAYS), 'pending_email_by' => $by instanceof PlatformStaff ? 'support' : 'admin'])->save();
        Audit::record('user', 'email_change_requested', $user, ['email' => $user->email.' to '.$email, 'by' => $by->email]);

        $company = $user->tenant->name;
        $url = $user->tenant->route('email.confirm', ['token' => LinkToken::for(LinkToken::CONFIRM_EMAIL, $user, now()->addDays(EmailChangeLink::VALID_DAYS), $secret)]);
        Notification::route('mail', $email)->notify(new EmailChangeLink($url, $company));
        $who = $by instanceof PlatformStaff ? 'TekStacks support' : 'An administrator';
        $this->mail->send($user, new SecurityNotice('A change to your email was requested', "{$who} asked to change your TekStacks email to {$email}. It changes only when that address confirms. Until then everything still comes here.", 'If that is wrong, cancel it on your Security page or contact your administrator.'));
        if ($by instanceof PlatformStaff) {
            $user->tenant->admins()->whereKeyNot($user->getKey())->get()->each(fn (User $admin) => $this->mail->send($admin, new SecurityNotice('TekStacks support asked to change an email',
                "TekStacks support asked to change {$user->name}'s email from {$user->email} to {$email}. It changes only when that address confirms. Any Admin can cancel it under Users.")));
        }
    }

    /**
     * With the install's mail off no link can reach the new address, so the correction applies at once: audited, no
     * pending change left, and the person told in their Inbox by the mail gate.
     */
    private function applyWithoutMail(Actor $by, User $user, string $name, string $email): void
    {
        $was = $user->email;
        $user->forceFill(['name' => $name, 'email' => $email, 'pending_email' => null, 'pending_email_code' => null, 'pending_email_expires_at' => null,
            'pending_email_attempts' => 0, 'pending_email_by' => null])->save();
        Audit::record('user', 'email_changed', $user, ['from' => $was, 'to' => $email, 'by' => $by->email]);

        $support = $by instanceof PlatformStaff;
        $this->mail->send($user->fresh(), new EmailCorrectedWithoutMail($was, $email, $support ? 'TekStacks support' : "{$by->name}, an administrator,"));
        if ($support) {
            $user->tenant->admins()->whereKeyNot($user->getKey())->get()->each(fn (User $admin) => $this->mail->send($admin, new SecurityNotice('TekStacks support changed an email',
                "TekStacks support changed {$user->name}'s email from {$was} to {$email}.")));
        }
    }
}
