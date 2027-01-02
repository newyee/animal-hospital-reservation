<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Holiday;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * 同時に予約されたときの動き。本当に別々のプロセスから予約して確かめる。
 *
 * 別のプロセスからも見えるように、データを実際に保存する（RefreshDatabase は使えない）。
 * 待つ順番はデータベースのロックで決めるので、実行するたびに結果が変わることはない。
 */
class ConcurrentReservationTest extends TestCase
{
    use DatabaseTruncation;

    private const NOW = '2027-01-15 08:00:00';

    private const DATE = '2027-01-15';

    protected function setUp(): void
    {
        parent::setUp();

        // ほかのテストに、保存したデータを残さない
        $this->beforeApplicationDestroyed(function () {
            DB::rollBack();
            $this->truncateTablesForAllConnections();
        });

        $this->travelTo(CarbonImmutable::parse(self::NOW));
        Holiday::factory()->create(['date' => '2027-01-01']);
    }

    private function reserveInAnotherProcess(User $user, string $startTime): InvokedProcess
    {
        return Process::timeout(60)->start([
            PHP_BINARY, base_path('tests/Support/reserve.php'), (string) $user->id, self::DATE, $startTime, self::NOW,
        ]);
    }

    /** ロックが外れるのを待っている処理が、指定した数になるまで待つ */
    private function waitUntilBlocked(int $count): void
    {
        $deadline = microtime(true) + 40;

        while (DB::scalar('SELECT count(*) FROM pg_locks WHERE NOT granted') < $count) {
            $this->assertLessThan($deadline, microtime(true), 'ロック待ちになりませんでした。');
            usleep(50_000);
        }
    }

    #[TestWith([UserRole::Owner], '飼い主が Web から予約')]
    #[TestWith([UserRole::Staff], 'スタッフが電話予約を登録')]
    public function test_only_one_person_can_reserve_the_same_slot_at_the_same_time(UserRole $role): void
    {
        $second = User::factory()->create(['role' => $role]);

        // 1 人目: 予約を保存したが、まだ確定していない（ほかの人からは「空き」に見える）
        DB::beginTransaction();
        Reservation::factory()->create(['date' => self::DATE, 'start_time' => '10:00']);

        // 2 人目: 「空き」だと判断して保存しようとし、1 人目の結果を待つ
        $process = $this->reserveInAnotherProcess($second, '10:00');
        $this->waitUntilBlocked(1);

        DB::commit();

        $result = $process->wait();
        $this->assertSame('409', $result->output(), $result->errorOutput());
        $this->assertDatabaseCount('reservations', 1);
    }

    public function test_one_person_cannot_reserve_two_slots_at_the_same_time(): void
    {
        $user = User::factory()->create();

        // 2 つの予約を、どちらも処理の最初（会員の行のロック）で待たせてから、同時に進める
        DB::beginTransaction();
        User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
        $processes = [
            $this->reserveInAnotherProcess($user, '10:00'),
            $this->reserveInAnotherProcess($user, '11:00'),
        ];
        $this->waitUntilBlocked(2);

        DB::commit();

        $statuses = array_map(fn (InvokedProcess $process) => $process->wait()->output(), $processes);
        sort($statuses);
        $this->assertSame(['201', '409'], $statuses);
        $this->assertDatabaseCount('reservations', 1);
    }
}
