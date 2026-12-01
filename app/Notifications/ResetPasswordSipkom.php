<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/** Email tautan atur password baru, berbahasa Indonesia dan memakai tampilan SIPKOM. */
class ResetPasswordSipkom extends ResetPassword
{
    /** Membangun email dengan kop dan tombol bergaya SIPKOM. */
    protected function buildMailMessage($url): MailMessage
    {
        $menit = (int) config('auth.passwords.' . config('auth.defaults.passwords') . '.expire');

        return (new MailMessage)
            ->subject('Atur Ulang Password SIPKOM')
            ->view('emails.reset-password', [
                'url'  => $url,
                'menit' => $menit,
            ]);
    }
}
