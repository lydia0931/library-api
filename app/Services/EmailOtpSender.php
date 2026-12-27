<?php

namespace App\Services;

use App\Contracts\OtpSenderInterface;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class EmailOtpSender implements OtpSenderInterface
{
    public function send(User $user, string $otp, string $subject): void
    {
        Mail::raw("رمز التحقق الخاص بك هو: {$otp}", function ($message) use ($user, $subject) {
            $message->to($user->email)->subject($subject);
        });
    }
}