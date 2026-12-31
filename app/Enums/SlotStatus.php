<?php

namespace App\Enums;

/** 時間枠の状態。予約できるのは Available だけ */
enum SlotStatus: string
{
    /** 空き */
    case Available = 'available';

    /** 埋まり */
    case Reserved = 'reserved';

    /** 受付終了（開始時刻が過ぎた） */
    case Past = 'past';

    /** 休診 */
    case Closed = 'closed';
}
