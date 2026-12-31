<?php

namespace App\Enums;

/** 予約の受付方法。データベースにはこの文字（web / phone）で保存する */
enum ReservationSource: string
{
    case Web = 'web';
    case Phone = 'phone';
}
