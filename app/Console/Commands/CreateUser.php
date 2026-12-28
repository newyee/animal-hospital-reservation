<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

// パスワードは引数で受け取らない。ターミナルの履歴に残ってしまうため、入力欄で聞く
#[Signature('user:create')]
#[Description('飼い主またはスタッフのアカウントを作る')]
class CreateUser extends Command
{
    private const array MESSAGES = [
        'required' => '入力してください。',
        'max' => ':max 文字以内で入力してください。',
        'email' => 'メールアドレスの形で入力してください。',
        'unique' => 'このメールアドレスは登録済みです。',
        'phone.regex' => '電話番号は、0 から始まる数字とハイフンで入力してください。',
        'min' => ':min 文字以上で入力してください。',
    ];

    public function handle(): int
    {
        $role = UserRole::from((string) select('種類', [
            UserRole::Owner->value => UserRole::Owner->label(),
            UserRole::Staff->value => UserRole::Staff->label(),
        ]));

        $name = text('名前', validate: fn (string $value) => $this->check('name', $value, ['required', 'max:255']));

        // 保存するときに小文字になるので（User モデル）、登録済みかどうかも小文字で確かめる
        $email = text('メールアドレス', validate: fn (string $value) => $this->check(
            'email', mb_strtolower($value), ['required', 'max:255', 'email:rfc,filter', 'unique:users'],
        ));

        $phone = text(
            $role === UserRole::Owner ? '電話番号' : '電話番号（なければ空のまま）',
            validate: fn (string $value) => $this->check('phone', $value, [
                $role === UserRole::Owner ? 'required' : 'nullable',
                'regex:/\A0[0-9-]{9,12}\z/',
            ]),
        );

        $password = password('パスワード（12 文字以上）', validate: fn (string $value) => $this->check('password', $value, ['required', Password::min(12)]));

        password('パスワード（確認のためもう一度）', validate: fn (string $value) => $value === $password ? null : '1 回目と同じパスワードを入力してください。');

        $user = new User([
            'name' => $name,
            'email' => $email,
            'phone' => $phone === '' ? null : $phone,
            'password' => $password,
        ]);
        $user->role = $role;
        $user->save();

        $this->info("{$role->label()}「{$user->name}」のアカウントを作りました。");

        return self::SUCCESS;
    }

    /**
     * 入力が正しくなければ、理由を返す。
     *
     * @param  array<int, mixed>  $rules
     */
    private function check(string $field, string $value, array $rules): ?string
    {
        $validator = Validator::make([$field => $value], [$field => $rules], self::MESSAGES);

        return $validator->fails() ? $validator->errors()->first($field) : null;
    }
}
