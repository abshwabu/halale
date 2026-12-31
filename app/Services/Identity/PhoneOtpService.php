<?php

namespace App\Services\Identity;

use App\Contracts\SmsSenderInterface;
use App\Exceptions\IdentityVerificationException;
use App\Models\PhoneOtp;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PhoneOtpService
{
    public function __construct(
        private readonly SmsSenderInterface $smsSender,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function requestOtp(User $user, string $phone): PhoneOtp
    {
        $normalizedPhone = $this->normalizePhone($phone);

        $phoneTaken = User::query()
            ->where('phone', $normalizedPhone)
            ->where('id', '!=', $user->id)
            ->exists();

        if ($phoneTaken) {
            throw new IdentityVerificationException(
                'This phone number is already associated with another account.',
                'phone_already_in_use',
                409,
            );
        }

        $length = (int) config('identity.otp.length', 6);
        $ttlMinutes = (int) config('identity.otp.ttl_minutes', 10);
        $maxAttempts = (int) config('identity.otp.max_attempts', 5);

        $maxVal = (10 ** $length) - 1;
        $code = str_pad((string) random_int(0, $maxVal), $length, '0', STR_PAD_LEFT);

        $otp = DB::transaction(function () use ($user, $normalizedPhone, $code, $ttlMinutes, $maxAttempts): PhoneOtp {
            // Invalidate any prior unverified OTPs for this user.
            PhoneOtp::query()
                ->where('user_id', $user->id)
                ->whereNull('verified_at')
                ->update(['expires_at' => now()->subSecond()]);

            $otp = PhoneOtp::create([
                'user_id' => $user->id,
                'phone' => $normalizedPhone,
                'code_hash' => Hash::make($code),
                'attempts' => 0,
                'max_attempts' => $maxAttempts,
                'expires_at' => now()->addMinutes($ttlMinutes),
                'created_at' => now(),
            ]);

            $this->auditLogger->record(
                action: 'identity.phone_otp_requested',
                auditable: $user,
                actor: $user,
                metadata: ['phone_last4' => substr($normalizedPhone, -4)],
            );

            return $otp;
        });

        $this->smsSender->sendOtp($normalizedPhone, $code);

        return $otp;
    }

    public function verifyOtp(User $user, string $phone, string $code): User
    {
        $normalizedPhone = $this->normalizePhone($phone);

        /** @var PhoneOtp|null $otp */
        $otp = PhoneOtp::query()
            ->where('user_id', $user->id)
            ->where('phone', $normalizedPhone)
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if ($otp === null) {
            throw new IdentityVerificationException(
                'No active OTP found for this phone number.',
                'otp_not_found',
                422,
            );
        }

        if ($otp->isExpired()) {
            throw new IdentityVerificationException(
                'The OTP code has expired. Please request a new code.',
                'otp_expired',
                422,
            );
        }

        if ($otp->hasExceededAttempts()) {
            throw new IdentityVerificationException(
                'Maximum OTP verification attempts exceeded. Please request a new code.',
                'otp_max_attempts_exceeded',
                429,
            );
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');

            throw new IdentityVerificationException(
                'The provided OTP code is invalid.',
                'invalid_otp',
                422,
            );
        }

        return DB::transaction(function () use ($user, $otp, $normalizedPhone): User {
            $phoneTaken = User::query()
                ->where('phone', $normalizedPhone)
                ->where('id', '!=', $user->id)
                ->exists();

            if ($phoneTaken) {
                throw new IdentityVerificationException(
                    'This phone number is already associated with another account.',
                    'phone_already_in_use',
                    409,
                );
            }

            $otp->forceFill(['verified_at' => now()])->save();

            $user->forceFill([
                'phone' => $normalizedPhone,
                'phone_verified_at' => now(),
            ])->save();

            $this->auditLogger->record(
                action: 'identity.phone_verified',
                auditable: $user,
                actor: $user,
                metadata: ['phone_last4' => substr($normalizedPhone, -4)],
            );

            return $user->refresh();
        });
    }

    public function normalizePhone(string $phone): string
    {
        return (string) preg_replace('/[\s\-\(\)]+/', '', trim($phone));
    }
}
