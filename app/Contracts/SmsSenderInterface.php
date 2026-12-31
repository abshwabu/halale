<?php

namespace App\Contracts;

interface SmsSenderInterface
{
    public function sendOtp(string $phone, string $code): void;
}
