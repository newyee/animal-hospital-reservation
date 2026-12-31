<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreateUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_account_can_be_created(): void
    {
        $this->createUser()
            ->expectsQuestion('種類', 'owner')
            ->expectsQuestion('名前', '山田 花子')
            ->expectsQuestion('メールアドレス', 'Hanako@Example.com')
            ->expectsQuestion('電話番号', '090-1234-5678')
            ->expectsQuestion('パスワード（12 文字以上）', 'secret-password')
            ->expectsQuestion('パスワード（確認のためもう一度）', 'secret-password')
            ->expectsOutput('飼い主「山田 花子」のアカウントを作りました。')
            ->assertSuccessful()
            ->run();

        $user = User::query()->where('email', 'hanako@example.com')->firstOrFail();
        $this->assertSame(UserRole::Owner, $user->role);
        $this->assertSame('090-1234-5678', $user->phone);
        $this->assertTrue(Hash::check('secret-password', $user->password));
    }

    public function test_staff_account_can_be_created_without_phone(): void
    {
        $this->createUser()
            ->expectsQuestion('種類', 'staff')
            ->expectsQuestion('名前', '佐藤 太郎')
            ->expectsQuestion('メールアドレス', 'taro@example.com')
            ->expectsQuestion('電話番号（なければ空のまま）', '')
            ->expectsQuestion('パスワード（12 文字以上）', 'secret-password')
            ->expectsQuestion('パスワード（確認のためもう一度）', 'secret-password')
            ->assertSuccessful()
            ->run();

        $this->assertDatabaseHas('users', ['email' => 'taro@example.com', 'role' => 'staff', 'phone' => null]);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            '名前が空' => [['名前' => ''], '入力してください。'],
            'メールの形が違う' => [['メールアドレス' => 'hanako'], 'メールアドレスの形で入力してください。'],
            'メールの @ の後ろに . がない' => [['メールアドレス' => 'hanako@example'], 'メールアドレスの形で入力してください。'],
            '登録済みのメール（大文字）' => [['メールアドレス' => 'USED@example.com'], 'このメールアドレスは登録済みです。'],
            '飼い主の電話番号が空' => [['電話番号' => ''], '入力してください。'],
            '電話番号に文字が入っている' => [['電話番号' => '090-abcd-5678'], '電話番号は、0 から始まる数字とハイフンで入力してください。'],
            'パスワードが短い' => [['パスワード（12 文字以上）' => '11-letters!'], '12 文字以上で入力してください。'],
            '確認のパスワードが違う' => [['パスワード（確認のためもう一度）' => 'different'], '1 回目と同じパスワードを入力してください。'],
        ];
    }

    /**
     * @param  array<string, string>  $invalid
     */
    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_rejected(array $invalid, string $message): void
    {
        User::factory()->create(['email' => 'used@example.com']);

        $answers = [
            '種類' => 'owner',
            '名前' => '山田 花子',
            'メールアドレス' => 'hanako@example.com',
            '電話番号' => '090-1234-5678',
            'パスワード（12 文字以上）' => 'secret-password',
            'パスワード（確認のためもう一度）' => 'secret-password',
        ];

        $command = $this->createUser();
        foreach ($answers as $question => $answer) {
            $command->expectsQuestion($question, $invalid[$question] ?? $answer);

            // 実際の画面では同じ質問をもう一度聞くが、テストではここでコマンドが終わる
            if (isset($invalid[$question])) {
                break;
            }
        }

        $command->expectsOutputToContain($message)->assertFailed()->run();

        $this->assertDatabaseCount('users', 1);
    }

    private function createUser(): PendingCommand
    {
        $command = $this->artisan('user:create');
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
