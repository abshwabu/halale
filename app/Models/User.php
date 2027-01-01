<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\IdentityVerificationStatus;
use App\Enums\UserRole;
use App\Enums\WaliLinkStatus;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use SensitiveParameter;

#[Fillable(['name', 'email', 'password', 'role', 'wali_id', 'gender', 'device_fingerprint', 'is_approved_imam'])]
#[Hidden(['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $attributes = [
        'is_approved_imam' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'identity_verified_at' => 'datetime',
            'suspended_until' => 'datetime',
            'banned_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'gender' => Gender::class,
            'is_approved_imam' => 'boolean',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->isModerator() && ! $this->isAdmin()) {
            return false;
        }

        return ! $this->isBanned() && ! $this->isSuspended();
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->forceFill(['app_authentication_secret' => $secret])->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    /**
     * @return ?array<string>
     */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    /**
     * @param  ?array<string>  $codes
     */
    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->forceFill(['app_authentication_recovery_codes' => $codes])->save();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->app_authentication_secret !== null && $this->app_authentication_secret !== '';
    }

    public function isSuspended(): bool
    {
        return $this->suspended_until !== null && $this->suspended_until->isFuture();
    }

    public function isBanned(): bool
    {
        return $this->banned_at !== null;
    }

    public function hasRole(UserRole $role): bool
    {
        return $this->role === $role;
    }

    public function isSeeker(): bool
    {
        return $this->hasRole(UserRole::Seeker);
    }

    public function isWali(): bool
    {
        return $this->hasRole(UserRole::Wali);
    }

    public function isModerator(): bool
    {
        return $this->hasRole(UserRole::Moderator);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(UserRole::Admin);
    }

    public function isFemale(): bool
    {
        return $this->gender === Gender::Female;
    }

    public function isMale(): bool
    {
        return $this->gender === Gender::Male;
    }

    public function isApprovedImam(): bool
    {
        return $this->isWali() && (bool) $this->is_approved_imam;
    }

    public function isPhoneVerified(): bool
    {
        return $this->phone !== null && $this->phone_verified_at !== null;
    }

    public function isIdentityVerified(): bool
    {
        return $this->identity_verified_at !== null;
    }

    public function hasVerifiedWali(): bool
    {
        if ($this->wali_id === null) {
            return false;
        }

        $approvedLinkExists = WaliLink::query()
            ->where('ward_id', $this->id)
            ->where('wali_id', $this->wali_id)
            ->where('status', WaliLinkStatus::Approved->value)
            ->exists();

        if (! $approvedLinkExists) {
            return false;
        }

        return WaliVerification::query()
            ->where('user_id', $this->wali_id)
            ->where('status', IdentityVerificationStatus::Approved->value)
            ->exists();
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function wali(): BelongsTo
    {
        return $this->belongsTo(self::class, 'wali_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function wards(): HasMany
    {
        return $this->hasMany(self::class, 'wali_id');
    }

    /**
     * @return HasOne<SeekerProfile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(SeekerProfile::class);
    }

    /**
     * @return HasOne<SeekerPreference, $this>
     */
    public function preference(): HasOne
    {
        return $this->hasOne(SeekerPreference::class);
    }

    public function hasCompletedMatchingSetup(): bool
    {
        return ($this->profile?->isComplete() ?? false)
            && ($this->preference?->isComplete() ?? false);
    }

    /**
     * @return HasMany<SeekerPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(SeekerPhoto::class);
    }

    /**
     * @return HasOne<IdentityVerification, $this>
     */
    public function identityVerification(): HasOne
    {
        return $this->hasOne(IdentityVerification::class);
    }

    /**
     * @return HasOne<WaliVerification, $this>
     */
    public function waliVerification(): HasOne
    {
        return $this->hasOne(WaliVerification::class);
    }

    /**
     * @return HasMany<WaliLink, $this>
     */
    public function waliLinksAsWard(): HasMany
    {
        return $this->hasMany(WaliLink::class, 'ward_id');
    }

    /**
     * @return HasMany<WaliLink, $this>
     */
    public function waliLinksAsWali(): HasMany
    {
        return $this->hasMany(WaliLink::class, 'wali_id');
    }

    /**
     * @return HasMany<PhoneOtp, $this>
     */
    public function phoneOtps(): HasMany
    {
        return $this->hasMany(PhoneOtp::class);
    }

    /**
     * @return HasMany<Proposal, $this>
     */
    public function sentProposals(): HasMany
    {
        return $this->hasMany(Proposal::class, 'requester_id');
    }

    /**
     * @return HasMany<Proposal, $this>
     */
    public function receivedProposals(): HasMany
    {
        return $this->hasMany(Proposal::class, 'recipient_id');
    }

    /**
     * @return HasMany<Proposal, $this>
     */
    public function supervisedProposals(): HasMany
    {
        return $this->hasMany(Proposal::class, 'wali_id');
    }
}
