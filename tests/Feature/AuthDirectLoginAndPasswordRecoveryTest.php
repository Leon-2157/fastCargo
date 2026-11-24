<?php

namespace Tests\Feature;

use App\Mail\PasswordResetNotificationMail;
use App\Modules\Customer\Services\CustomerPrivacyService;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthDirectLoginAndPasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Sec-Fetch-Site', 'same-origin');
    }

    public static function loginCases(): array
    {
        return [
            'customer' => ['customer', 'email', 'email', 'customer.dashboard'],
            'operator email' => ['operator', 'email', 'email', 'operator.dashboard'],
            'operator username' => ['operator', 'login', 'username', 'operator.country.dashboard'],
            'administrator' => ['admin', 'login', 'username', 'admin.dashboard'],
        ];
    }

    #[DataProvider('loginCases')]
    public function test_portal_login_redirects_directly(string $portal, string $input, string $field, string $dashboard): void
    {
        $user = $this->account($portal);
        if ($dashboard === 'operator.country.dashboard') {
            $user->operatorProfile()->create([
                'employee_id' => 'ON-ID-001',
                'scope_level' => OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR,
                'country_code' => 'ID',
            ]);
        }

        $this->post("http://{$portal}.fastcargo.local/login", [$input => $user->$field, 'password' => 'password'])
            ->assertRedirectToRoute($dashboard);
        $this->assertAuthenticatedAs($user, $portal);
    }

    public static function intendedUrls(): array
    {
        return [
            'relative' => ['/bookings?status=active', '/bookings?status=active'],
            'same portal' => ['http://customer.fastcargo.local/profile', '/profile'],
            'other portal' => ['http://admin.fastcargo.local/dashboard', ''],
            'external' => ['https://elsewhere.example/profile', ''],
            'ambiguous relative' => ['/\\elsewhere.example/profile', ''],
            'protocol relative' => ['//elsewhere.example/profile', ''],
        ];
    }

    #[DataProvider('intendedUrls')]
    public function test_intended_redirect_stays_in_the_customer_portal(string $intended, string $path): void
    {
        $user = $this->account('customer');
        $this->withSession(['url.intended' => $intended])->post('http://customer.fastcargo.local/login', [
            'email' => $user->email, 'password' => 'password',
        ])->assertRedirect('http://customer.fastcargo.local'.$path)->assertSessionMissing('url.intended');
    }

    public function test_verification_of_the_registered_session_opens_the_dashboard(): void
    {
        Notification::fake();
        $this->post('http://customer.fastcargo.local/register', [
            'name' => 'Rani Kusuma', 'email' => 'rani@example.test', 'phone' => '+628123456789',
            'password' => 'NewPassword1', 'password_confirmation' => 'NewPassword1', 'privacy_consent' => '1',
        ])->assertRedirectToRoute('verification.notice');
        $user = User::where('email', 'rani@example.test')->sole();

        $this->get('http://customer.fastcargo.local/')->assertRedirectToRoute('verification.notice');
        $this->get($this->verificationLink($user))->assertRedirectToRoute('customer.dashboard');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_email_verification_works_in_a_guest_session(): void
    {
        $user = $this->account('customer', ['email_verified_at' => null]);

        $this->get($this->verificationLink($user))->assertRedirectToRoute('customer.login');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertGuest('customer');
    }

    public function test_five_failed_attempts_lock_the_account_for_fifteen_minutes_and_audit_once(): void
    {
        $this->freezeSecond();
        $user = $this->account('customer');
        $url = 'http://customer.fastcargo.local/login';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post($url, ['email' => strtoupper($user->email), 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => 'Invalid email or password credentials.']);
        }

        $valid = ['email' => $user->email, 'password' => 'password'];
        $this->post($url, $valid)->assertSessionHasErrors([
            'email' => 'Too many failed sign-in attempts. Please wait 15 minutes (900 seconds) before trying again.',
        ]);
        $this->travel(899)->seconds();
        $this->post($url, $valid)->assertSessionHasErrors('email');
        $this->assertGuest('customer');
        $this->assertSame(1, DB::table('adm_immutable_audit_trails')->where('action', 'LOGIN_LOCKOUT_TRIGGERED')->count());

        $this->travel(1)->second();
        $this->post($url, $valid)->assertRedirectToRoute('customer.dashboard');
    }

    public static function recoveryCases(): array
    {
        return [['customer', 'EMAIL'], ['operator', 'WHATSAPP']];
    }

    #[DataProvider('recoveryCases')]
    public function test_recovery_delivers_a_single_use_link_outside_the_session(string $portal, string $channel): void
    {
        Mail::fake();
        $user = $this->account($portal);
        $url = null;
        if ($channel === 'WHATSAPP') {
            $this->mock(WaGatewayClient::class)->shouldReceive('sendText')->once()
                ->with('6281122334455', \Mockery::on(function (string $message) use (&$url): bool {
                    preg_match('/https?:\/\/\S+/', $message, $matches);
                    $url = $matches[0] ?? null;

                    return $url !== null && str_contains($message, '60 minutes');
                }))->andReturnTrue();
        }

        $base = "http://{$portal}.fastcargo.local";
        $this->from($base.'/forgot-password')->post($base.'/forgot-password', [
            'identifier' => $portal === 'operator' ? $user->username : $user->email, 'channel' => $channel,
        ])->assertSessionHas('status')->assertSessionHasNoErrors();

        if ($channel === 'EMAIL') {
            $mail = Mail::sent(PasswordResetNotificationMail::class)->sole();
            $this->assertTrue($mail->hasTo($user->email));
            $url = $mail->resetUrl;
        } else {
            Mail::assertNothingSent();
        }

        $this->assertStringStartsWith(config("app.portal_urls.{$portal}").'/reset-password/', $url);
        $token = basename(parse_url($url, PHP_URL_PATH));
        $this->assertSame(64, strlen($token));
        $this->assertStringNotContainsString($token, serialize(session()->all()));
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email, 'token' => hash('sha256', $token)]);
        $this->get($url)->assertOk()->assertSee('Set New Password');

        $payload = ['token' => $token, 'email' => $user->email, 'password' => 'ChangedPass1', 'password_confirmation' => 'ChangedPass1'];
        $this->post($base.'/reset-password', $payload)->assertRedirectToRoute("{$portal}.login");
        $this->assertTrue(Hash::check('ChangedPass1', $user->fresh()->password));
        $this->assertNotSame($user->getRememberToken(), $user->fresh()->getRememberToken());
        $this->post($base.'/reset-password', $payload)->assertSessionHasErrors('email');
    }

    public function test_admin_can_send_links_to_other_portals_but_not_to_admin_accounts(): void
    {
        Mail::fake();
        $admin = $this->account('admin');
        $this->actingAs($admin, 'admin');
        foreach (['customer', 'operator'] as $portal) {
            $user = $this->account($portal);
            $this->post("http://admin.fastcargo.local/users/{$user->id}/send-password-reset", ['channel' => 'EMAIL'])
                ->assertSessionHas('success');
            Mail::assertSent(PasswordResetNotificationMail::class, fn ($mail) => $mail->hasTo($user->email)
                && str_starts_with($mail->resetUrl, config("app.portal_urls.{$portal}").'/reset-password/'));
            $this->assertDatabaseHas('adm_immutable_audit_trails', [
                'actor_id' => $admin->id, 'target_id' => $user->id, 'action' => 'PASSWORD_RESET_REQUESTED',
            ]);
        }

        $this->post("http://admin.fastcargo.local/users/{$admin->id}/send-password-reset", ['channel' => 'EMAIL'])
            ->assertSessionHas('error', 'Administrative accounts do not use external password reset links.');
        Mail::assertSentCount(2);
    }

    public static function portals(): array
    {
        return [['customer'], ['operator'], ['admin']];
    }

    #[DataProvider('portals')]
    public function test_profile_password_change_checks_the_current_password_and_audits(string $portal): void
    {
        $user = $this->account($portal);
        $this->actingAs($user, $portal);
        $url = "http://{$portal}.fastcargo.local/profile/password";
        $new = ['password' => 'ChangedPass1', 'password_confirmation' => 'ChangedPass1'];
        $this->put($url, $new + ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $originalToken = $user->getRememberToken();
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->put($url, $new + ['current_password' => 'password'])->assertSessionHas('success', 'Password updated successfully.');
        $this->assertTrue(Hash::check('ChangedPass1', $user->fresh()->password));
        $this->assertNotSame($originalToken, $user->fresh()->getRememberToken());
        $this->assertDatabaseHas('adm_immutable_audit_trails', ['action' => 'PASSWORD_CHANGED_IN_PROFILE', 'actor_id' => $user->id]);
    }

    public function test_anonymization_removes_only_the_customers_database_sessions(): void
    {
        config(['session.driver' => 'database']);
        $customer = $this->account('customer');
        $other = $this->account('customer');
        foreach (['closing-account' => $customer, 'other-account' => $other] as $id => $user) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        }

        $this->assertSame(['closing-account'], app(CustomerPrivacyService::class)->anonymize($customer));
        $this->assertDatabaseMissing('sessions', ['id' => 'closing-account']);
        $this->assertDatabaseHas('sessions', ['id' => 'other-account']);
        $this->assertSame('INACTIVE', $customer->fresh()->status);
    }

    private function verificationLink(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
    }

    private function account(string $portal, array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'user_type' => $portal === 'customer' ? 'RETAIL_CUSTOMER' : strtoupper($portal).'_USER',
            'status' => 'ACTIVE', 'username' => fake()->unique()->userName(), 'phone' => '081122334455',
        ]);
    }
}
