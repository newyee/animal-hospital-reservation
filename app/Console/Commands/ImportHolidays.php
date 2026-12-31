<?php

namespace App\Console\Commands;

use App\Models\Holiday;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

// 内閣府は毎年 2 月ごろに翌年分を追加するので、年に 1 回実行する
#[Signature('holidays:import')]
#[Description('内閣府が公開している祝日の一覧を取り込む')]
class ImportHolidays extends Command
{
    private const string URL = 'https://www8.cao.go.jp/chosei/shukujitsu/syukujitsu.csv';

    public function handle(): int
    {
        try {
            $csv = Http::timeout(30)->get(self::URL)->throw()->body();
            $holidays = $this->parse($csv);
        } catch (HttpClientException|UnexpectedValueException $e) {
            // 今ある祝日には触らずに終わる
            $this->error("祝日を取り込めませんでした。{$e->getMessage()}");

            return self::FAILURE;
        }

        // 法律が変わって祝日が動いたとき、前の日付が残らないように全部入れ替える。
        // 途中で失敗したら、入れ替える前の状態に戻る
        DB::transaction(function () use ($holidays) {
            Holiday::query()->delete();
            Holiday::query()->insert($holidays);
        });

        $this->info(count($holidays).' 件の祝日を取り込みました（'.substr(max(array_column($holidays, 'date')), 0, 4).' 年分まで）。');

        return self::SUCCESS;
    }

    /**
     * 「2027/1/1,元日」の形の行を読む。1 行でも形が違えば、間違った祝日を入れないように全部やめる。
     *
     * @return non-empty-list<array{date: string, name: string}>
     */
    private function parse(string $csv): array
    {
        // 文字コードは Shift_JIS（Windows 用に拡張されたもの）
        $lines = explode("\n", trim(mb_convert_encoding($csv, 'UTF-8', 'SJIS-win')));
        array_shift($lines); // 見出しの行

        $holidays = [];

        foreach ($lines as $line) {
            if (! preg_match('{\A(\d{4})/(\d{1,2})/(\d{1,2}),([^,]+)\z}', trim($line), $m)
                || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                throw new UnexpectedValueException('一覧の形式が、想定と違います。');
            }

            $holidays[] = ['date' => sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]), 'name' => $m[4]];
        }

        if ($holidays === []) {
            throw new UnexpectedValueException('一覧が空です。');
        }

        return $holidays;
    }
}
