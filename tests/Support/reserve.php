<?php

/*
 * ConcurrentReservationTest が、別のプロセスとして動かす。予約の API を 1 回呼び、HTTP の番号を表示する。
 * スタッフの ID を渡すと、電話予約の代理登録をする。
 * 使い方: php tests/Support/reserve.php <会員の ID> <日付> <開始時刻> <現在の時刻>
 */

use App\Enums\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

/** @var list<string> $argv */
[, $userId, $date, $startTime, $now] = $argv;

/** @var Application $app */
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

// 間違って開発用のデータベースに予約を入れないようにする
if (DB::connection()->getDatabaseName() !== 'testing') {
    fwrite(STDERR, 'テスト用のデータベースではありません。');
    exit(1);
}

CarbonImmutable::setTestNow($now);
$user = User::query()->whereKey($userId)->firstOrFail();
Auth::setUser($user);

$slot = ['date' => $date, 'start_time' => $startTime];
$request = $user->role === UserRole::Staff
    ? Request::create('/api/admin/reservations', 'POST', [...$slot, 'guest_name' => '鈴木一郎', 'guest_phone' => '090-2222-2222'])
    : Request::create('/api/reservations', 'POST', $slot);
$request->headers->set('Accept', 'application/json');

echo $app->make(HttpKernel::class)->handle($request)->getStatusCode();
