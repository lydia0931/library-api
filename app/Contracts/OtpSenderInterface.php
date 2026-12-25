<?php

namespace App\Contracts;

use App\Models\User;

interface OtpSenderInterface
{
    public function send(User $user, string $otp, string $subject): void;
}
