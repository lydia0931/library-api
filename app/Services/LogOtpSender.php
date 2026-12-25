<?php

namespace App\Services;

use App\Contracts\OtpSenderInterface;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class LogOtpSender implements OtpSenderInterface
{
    public function send(User $user, string $otp, string $subject): void
    {
        Log::info("{$subject} | {$user->email} | OTP: {$otp}");
    }
}
