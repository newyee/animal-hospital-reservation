<?php

namespace Tests\Feature;

use App\Models\Holiday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ImportHolidaysCommandTest extends TestCase
{
    use RefreshDatabase;

    /** 内閣府のサイトにはつながず、決めた内容が返ってきたことにする */
    private function fakeCsv(string $body, int $status = 200): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'www8.cao.go.jp/*' => Http::response(mb_convert_encoding($body, 'SJIS-win', 'UTF-8'), $status),
        ]);
    }

    public function test_holidays_are_replaced_with_the_latest_list(): void
    {
        Holiday::factory()->create(['date' => '2027-07-01', 'name' => '前の一覧にだけあった祝日']);
        $this->fakeCsv("国民の祝日・休日月日,国民の祝日・休日名称\r\n2027/1/1,元日\r\n2027/2/11,建国記念の日\r\n");

        $this->import()
            ->expectsOutput('2 件の祝日を取り込みました（2027 年分まで）。')
            ->assertSuccessful();

        $this->assertSame(
            ['2027-01-01' => '元日', '2027-02-11' => '建国記念の日'],
            Holiday::query()->orderBy('date')->pluck('name', 'date')->all(),
        );
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function badResponses(): array
    {
        return [
            'サイトのエラー' => ['', 500],
            '一覧ではない内容' => ["<html>\n<body>メンテナンス中</body>\n</html>", 200],
            '存在しない日付' => ["月日,名称\r\n2027/1/1,元日\r\n2027/2/30,祝日", 200],
            '見出しだけ' => ['月日,名称', 200],
        ];
    }

    #[DataProvider('badResponses')]
    public function test_existing_holidays_are_kept_when_import_fails(string $body, int $status): void
    {
        Holiday::factory()->create(['date' => '2027-01-01', 'name' => '元日']);
        $this->fakeCsv($body, $status);

        $this->import()->assertFailed();

        $this->assertDatabaseCount('holidays', 1);
        $this->assertDatabaseHas('holidays', ['date' => '2027-01-01', 'name' => '元日']);
    }

    private function import(): PendingCommand
    {
        $command = $this->artisan('holidays:import');
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
