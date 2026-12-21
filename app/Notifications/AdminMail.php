<?php

namespace App\Notifications;

use App\Admin\Settings\AdminSettings;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Starts admin emails with the sender and signature from the system settings.
 * Read at send time, so a long-running queue worker picks up saved changes.
 */
final class AdminMail
{
    public static function message(): MailMessage
    {
        $settings = app(AdminSettings::class);
        $message = (new MailMessage)->salutation($settings->mailSignature());

        if (($address = $settings->mailFromAddress()) !== null) {
            $message->from($address, $settings->mailFromName());
        }

        return $message;
    }
}
