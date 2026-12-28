<?php

namespace App\Enums;

/** アカウントの種類。データベースにはこの文字（owner / staff）で保存する */
enum UserRole: string
{
    case Owner = 'owner';
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Owner => '飼い主',
            self::Staff => 'スタッフ',
        };
    }
}
