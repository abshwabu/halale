<?php

namespace Tests\Unit;

use App\Contracts\SmsSenderInterface;
use App\Exceptions\IdentityVerificationException;
use App\Services\Identity\AndroidSmsGatewaySender;
use App\Services\Identity\LogSmsSender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AndroidSmsGatewaySenderTest extends TestCase
{
    public function test_smsgate_format_sends_basic_auth_and_phone_numbers_array(): void
    {
        config([
            'identity.sms.driver' => 'android_gateway',
            'identity.sms.android_gateway.format' => 'smsgate',
            'identity.sms.android_gateway.url' => 'http://127.0.0.1:8080/message',
            'identity.sms.android_gateway.username' => 'sms',
            'identity.sms.android_gateway.password' => 'secret123',
        ]);

        Http::fake([
            'http://127.0.0.1:8080/message' => Http::response(['id' => 'msg-1', 'state' => 'Pending'], 202),
        ]);

        $sender = app(SmsSenderInterface::class);
        $this->assertInstanceOf(AndroidSmsGatewaySender::class, $sender);

        $sender->sendOtp('+251911223344', '482910');

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'http://127.0.0.1:8080/message'
                && $request->hasHeader('Authorization')
                && $request['phoneNumbers'] === ['+251911223344']
                && str_contains((string) $request['message'], '482910');
        });
    }

    public function test_traccar_format_sends_token_header_and_to_field(): void
    {
        config([
            'identity.sms.driver' => 'android_gateway',
            'identity.sms.android_gateway.format' => 'traccar',
            'identity.sms.android_gateway.url' => 'http://127.0.0.1:8082/',
            'identity.sms.android_gateway.token' => 'traccar-secret-token',
        ]);

        Http::fake([
            'http://127.0.0.1:8082/' => Http::response('OK', 200),
        ]);

        (new AndroidSmsGatewaySender)->sendOtp('+251922334455', '123456');

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'http://127.0.0.1:8082/'
                && $request->header('Authorization') === ['traccar-secret-token']
                && $request['to'] === '+251922334455'
                && str_contains((string) $request['message'], '123456');
        });
    }

    public function test_gateway_failure_throws_identity_verification_exception(): void
    {
        config([
            'identity.sms.android_gateway.format' => 'smsgate',
            'identity.sms.android_gateway.url' => 'http://127.0.0.1:8080/message',
        ]);

        Http::fake([
            'http://127.0.0.1:8080/message' => Http::response(['error' => 'SIM unavailable'], 500),
        ]);

        $this->expectException(IdentityVerificationException::class);

        (new AndroidSmsGatewaySender)->sendOtp('+251911223344', '654321');
    }

    public function test_default_sms_driver_resolves_to_log_sender(): void
    {
        config(['identity.sms.driver' => 'log']);

        $this->assertInstanceOf(LogSmsSender::class, app(SmsSenderInterface::class));
    }
}
