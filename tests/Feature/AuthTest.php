<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-password';

    protected function setUp(): void
    {
        parent::setUp();

        // このアプリの画面から送ったことにする
        $this->withHeader('Origin', 'http://localhost');
    }

    /**
     * @return TestResponse<Response>
     */
    private function login(string $email, string $password = self::PASSWORD): TestResponse
    {
        return $this->postJson('/api/login', ['email' => $email, 'password' => $password]);
    }

    /**
     * テストではリクエストをまたいでログイン状態がメモリに残る。
     * 実際と同じように、次のリクエストでセッションから読み直させる。
     */
    private function forgetLoginInMemory(): void
    {
        $this->app->make('session')->forgetDrivers();
        $this->app->forgetInstance('session.store');
        Auth::forgetGuards();
    }

    public function test_owner_can_log_in(): void
    {
        $owner = User::factory()->create(['name' => '山田花子', 'password' => self::PASSWORD]);

        // assertExactJson なので、パスワードなど余計な項目を返すと失敗する
        $this->login($owner->email)
            ->assertOk()
            ->assertExactJson(['data' => ['name' => '山田花子', 'role' => 'owner']]);

        $this->assertAuthenticatedAs($owner);
    }

    public function test_staff_can_log_in(): void
    {
        $staff = User::factory()->staff()->create(['password' => self::PASSWORD]);

        $this->login($staff->email)->assertOk()->assertJsonPath('data.role', 'staff');
    }

    public function test_email_is_not_case_sensitive(): void
    {
        User::factory()->create(['email' => 'hanako@example.com', 'password' => self::PASSWORD]);

        $this->login('Hanako@Example.com')->assertOk();
    }

    public function test_wrong_password_and_unknown_email_return_the_same_error(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);

        $wrongPassword = $this->login($user->email, 'wrong-password')->assertUnprocessable();
        $unknownEmail = $this->login('unknown@example.com')->assertUnprocessable();

        $this->assertSame('メールアドレスかパスワードが正しくありません。', $wrongPassword->json('errors.email.0'));
        $this->assertSame($wrongPassword->json(), $unknownEmail->json());
        $this->assertGuest();
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'メールアドレスなし' => [['password' => 'x'], 'email', 'メールアドレスを入力してください。'],
            'メールアドレスの形式が違う' => [['email' => 'abc', 'password' => 'x'], 'email', 'メールアドレスの形式が正しくありません。'],
            'メールアドレスが配列' => [['email' => ['a@example.com'], 'password' => 'x'], 'email', 'メールアドレスの形式が正しくありません。'],
            'パスワードなし' => [['email' => 'a@example.com'], 'password', 'パスワードを入力してください。'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_rejected(array $input, string $field, string $message): void
    {
        $this->postJson('/api/login', $input)
            ->assertUnprocessable()
            ->assertJsonPath("errors.{$field}.0", $message);
    }

    public function test_login_is_blocked_for_a_minute_after_five_failures(): void
    {
        $this->freezeTime();
        $user = User::factory()->create(['password' => self::PASSWORD]);

        for ($i = 0; $i < 5; $i++) {
            $this->login($user->email, 'wrong-password')->assertUnprocessable();
        }

        // 正しいパスワードでも、待つ間はログインできない
        $this->login($user->email)
            ->assertTooManyRequests()
            ->assertJsonPath('errors.email.0', 'ログインに続けて失敗したため、一時的に制限しています。60 秒後にもう一度お試しください。');
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->login($user->email)->assertOk();
    }

    public function test_block_does_not_affect_other_emails_or_other_ip_addresses(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $other = User::factory()->create(['password' => self::PASSWORD]);

        for ($i = 0; $i < 5; $i++) {
            $this->login($user->email, 'wrong-password');
        }
        $this->login($user->email)->assertTooManyRequests();

        $this->login($other->email)->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10']);
        $this->login($user->email)->assertOk();
    }

    public function test_successful_login_resets_the_failure_count(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);

        for ($i = 0; $i < 4; $i++) {
            $this->login($user->email, 'wrong-password');
        }
        $this->login($user->email)->assertOk();

        $this->login($user->email, 'wrong-password')->assertUnprocessable();
        $this->login($user->email)->assertOk();
    }

    public function test_login_from_outside_the_app_is_rejected(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);

        $this->withHeader('Origin', 'https://evil.example')
            ->postJson('/api/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertForbidden();
        $this->assertGuest();
    }

    public function test_session_id_changes_and_login_ends_after_two_hours_without_use(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $cookie = config()->string('session.cookie');
        $this->withCredentials();

        $before = $this->getJson('/api/user')->assertUnauthorized()->getCookie($cookie)?->getValue();
        $this->assertNotNull($before);

        $this->forgetLoginInMemory();
        $this->withCookie($cookie, $before);
        $after = $this->login($user->email)->assertOk()->getCookie($cookie)?->getValue();
        $this->assertNotNull($after);
        $this->assertNotSame($before, $after);

        $this->withCookie($cookie, $after);

        // 使うたびに 2 時間が数え直される
        foreach ([119, 119] as $minutes) {
            $this->forgetLoginInMemory();
            $this->travel($minutes)->minutes();
            $this->getJson('/api/user')->assertOk()->assertJsonPath('data.name', $user->name);
        }

        $this->forgetLoginInMemory();
        $this->travel(121)->minutes();
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_old_session_cannot_be_used_after_logout(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $cookie = config()->string('session.cookie');
        $this->withCredentials();

        $session = $this->login($user->email)->getCookie($cookie)?->getValue();
        $this->assertNotNull($session);
        $this->withCookie($cookie, $session);

        $this->forgetLoginInMemory();
        $this->postJson('/api/logout')->assertNoContent();

        $this->forgetLoginInMemory();
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_guest_gets_401_even_without_the_json_accept_header(): void
    {
        $this->get('/api/user')->assertUnauthorized()->assertHeader('Content-Type', 'application/json');
        $this->post('/api/logout')->assertUnauthorized();
    }
}
