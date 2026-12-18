<?php

namespace Modules\Events\Support;

use App\Support\MailSettings;
use App\Support\Notifications\NotificationEvents;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Notifications\HelperLinkNotification;
use Modules\Events\Notifications\HelperShiftsNotification;

/**
 * Mails to helpers: only the personal link (after the signup and by the organizers) and later the
 * shifts at publishing (answer F22). Nothing goes out without a mail server or while
 * notifications are muted (demo data).
 */
class HelperMails
{
    /**
     * Link mails after a signup per plan and hour; above it the signup is stored without a mail.
     *
     * @var int
     */
    public const SIGNUP_MAILS_PER_HOUR = 50;

    public function __construct(private readonly MailSettings $mail) {}

    public function canSend(): bool
    {
        return $this->mail->isConfigured() && ! NotificationEvents::isMuted();
    }

    /**
     * Send the personal link. "afterSignup" counts against the limit of the plan.
     */
    public function sendLink(ShiftHelper $helper, bool $afterSignup = false): bool
    {
        if (! $this->canSend() || blank($helper->email)) {
            return false;
        }
        if ($afterSignup) {
            $key = 'shift-signup-mail:'.$helper->shift_plan_id;
            if (RateLimiter::tooManyAttempts($key, self::SIGNUP_MAILS_PER_HOUR)) {
                return false;
            }
            RateLimiter::hit($key, 3600);
        }
        Notification::route('mail', $helper->email)->notify((new HelperLinkNotification($helper))->afterCommit());

        return true;
    }

    /**
     * Send the own shifts once (mail 2): at publishing, or when somebody is assigned afterwards.
     */
    public function sendShifts(ShiftHelper $helper): bool
    {
        if (! $this->canSend() || blank($helper->email) || $helper->published_mail_at !== null) {
            return false;
        }
        $helper->forceFill(['published_mail_at' => now()])->save();
        Notification::route('mail', $helper->email)->notify((new HelperShiftsNotification($helper))->afterCommit());

        return true;
    }
}
