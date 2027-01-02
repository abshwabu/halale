<?php

namespace App\Providers;

use App\Contracts\DeviceAttestationVerifierInterface;
use App\Contracts\NationalIdProviderInterface;
use App\Contracts\SmsSenderInterface;
use App\Models\AuditLog;
use App\Models\ComplianceFlag;
use App\Models\IdentityVerification;
use App\Models\ImamWaliRequest;
use App\Models\PermanentBan;
use App\Models\Proposal;
use App\Models\SupervisedChatMessage;
use App\Models\User;
use App\Models\UserReport;
use App\Models\WaliVerification;
use App\Policies\AuditLogPolicy;
use App\Policies\ComplianceFlagPolicy;
use App\Policies\IdentityVerificationPolicy;
use App\Policies\ImamWaliRequestPolicy;
use App\Policies\PermanentBanPolicy;
use App\Policies\ProposalPolicy;
use App\Policies\SupervisedChatMessagePolicy;
use App\Policies\UserReportPolicy;
use App\Policies\WaliVerificationPolicy;
use App\Services\Identity\AndroidSmsGatewaySender;
use App\Services\Identity\FaydaNationalIdProvider;
use App\Services\Identity\LogSmsSender;
use App\Services\Identity\ManualDocumentIdProvider;
use App\Services\Security\PlatformDeviceAttestationVerifier;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(NationalIdProviderInterface::class, static function (): NationalIdProviderInterface {
            return match (config('identity.national_id_provider', 'fayda')) {
                'manual_document' => new ManualDocumentIdProvider,
                default => new FaydaNationalIdProvider,
            };
        });
        $this->app->bind(SmsSenderInterface::class, static function (): SmsSenderInterface {
            return match (config('identity.sms.driver', 'log')) {
                'android_gateway' => new AndroidSmsGatewaySender,
                default => new LogSmsSender,
            };
        });
        $this->app->bind(DeviceAttestationVerifierInterface::class, PlatformDeviceAttestationVerifier::class);
    }

    public function boot(): void
    {
        Gate::policy(Proposal::class, ProposalPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(IdentityVerification::class, IdentityVerificationPolicy::class);
        Gate::policy(WaliVerification::class, WaliVerificationPolicy::class);
        Gate::policy(ImamWaliRequest::class, ImamWaliRequestPolicy::class);
        Gate::policy(ComplianceFlag::class, ComplianceFlagPolicy::class);
        Gate::policy(SupervisedChatMessage::class, SupervisedChatMessagePolicy::class);
        Gate::policy(UserReport::class, UserReportPolicy::class);
        Gate::policy(PermanentBan::class, PermanentBanPolicy::class);

        // Deny-by-default gate: only identity-verified seekers can browse matchmaking profiles.
        Gate::define('browse-seekers', static function (User $user): bool {
            return $user->isSeeker() && $user->isIdentityVerified();
        });
    }
}
