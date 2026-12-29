<?php

namespace App\Actions\Freelancers;

use App\Exceptions\DomainRuleViolation;
use App\Models\WorkspaceInvitation;
use App\Notifications\OneTimeCodeMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The one-time code that proves the person opening an invitation can read that mailbox.
 * Six digits, ten minutes, five tries, one new code a minute and ten a day.
 */
final class ConfirmInvitationEmail
{
    public const MINUTES = 10;

    private const TRIES = 5;

    private const WAIT_SECONDS = 60;

    private const PER_DAY = 10;

    public function send(WorkspaceInvitation $invitation): void
    {
        $daily = 'invitation-code:'.$invitation->id;

        if (RateLimiter::tooManyAttempts($daily, self::PER_DAY)) {
            throw new DomainRuleViolation(__('Too many codes were sent today. Please try again tomorrow or ask the agency for a new invitation.'));
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        // One statement, so two clicks at the same moment send one code.
        $claimed = WorkspaceInvitation::query()->whereKey($invitation->id)
            ->where(fn ($q) => $q->whereNull('code_sent_at')->orWhere('code_sent_at', '<=', now()->subSeconds(self::WAIT_SECONDS)))
            ->update(['code_hash' => Hash::make($code), 'code_sent_at' => now(), 'code_attempts' => 0]);

        if ($claimed === 0) {
            throw new DomainRuleViolation(__('A code was just sent. Wait a minute before asking for another one.'));
        }

        RateLimiter::hit($daily, 86400);
        Notification::route('mail', $invitation->email)->notify((new OneTimeCodeMail($code))->locale(app()->getLocale()));
    }

    /** A right code works once. */
    public function check(WorkspaceInvitation $invitation, string $code): bool
    {
        return DB::transaction(function () use ($invitation, $code): bool {
            $current = WorkspaceInvitation::query()->open()->lockForUpdate()->find($invitation->id);

            if ($current?->code_hash === null || $current->code_attempts >= self::TRIES || $current->code_sent_at->lt(now()->subMinutes(self::MINUTES))) {
                return false;
            }

            $right = Hash::check($code, $current->code_hash);
            $current->forceFill($right ? ['code_hash' => null] : ['code_attempts' => $current->code_attempts + 1])->save();

            return $right;
        });
    }
}
