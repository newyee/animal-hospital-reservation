<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    /**
     * セッションが使えるのは、このアプリの画面から送られたときだけ（Sanctum が送信元を見て決める）。
     * それ以外から送られたログインは 403 で断る。
     */
    public function authorize(): bool
    {
        return $this->hasSession();
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['bail', 'required', 'string', 'max:255', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'メールアドレスを入力してください。',
            'email.*' => 'メールアドレスの形式が正しくありません。',
            'password.*' => 'パスワードを入力してください。',
        ];
    }
}
