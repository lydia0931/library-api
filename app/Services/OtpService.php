<?php

namespace App\Services;

use App\Contracts\OtpSenderInterface;
use App\Models\User;

class OtpService
{
    public function __construct(
        private readonly OtpSenderInterface $sender,
    ) {}

    public function send(User $user, string $subject = 'تأكيد الحساب - المكتبة'): void
    {
        $otp = (string) random_int(100000, 999999);

        $user->update([
            'otp_code'       => $otp,
            'otp_expires_at' => now()->addMinutes(10),
        ]);

        $this->sender->send($user, $otp, $subject);
    }
    public function matches(User $user, string $code): bool
    {
        return $user->otp_code !== null
            && hash_equals((string) $user->otp_code, trim($code));
    }

    public function isExpired(User $user): bool
    {
        return ! $user->otp_expires_at
            || \Carbon\Carbon::parse($user->otp_expires_at)->isPast();
    }

    public function clear(User $user): void
    {
        $user->update([
            'otp_code'       => null,
            'otp_expires_at' => null,
        ]);
    }
}
