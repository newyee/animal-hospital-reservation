<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SearchOwnersRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['keyword' => ['bail', 'required', 'string', 'max:255']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'keyword.max' => ':max 文字以内で入力してください。',
            'keyword.*' => '名前か電話番号を入力してください。',
        ];
    }

    /** 全角の英数字と空白は半角にそろえ、空白を除く（「山田 花子」と「山田花子」のどちらでも探せるように） */
    public function keyword(): string
    {
        return str_replace(' ', '', mb_convert_kana($this->string('keyword')->toString(), 'as'));
    }
}
