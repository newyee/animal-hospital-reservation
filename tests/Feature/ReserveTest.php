<?php

namespace Tests\Feature;

use App\Models\ClinicClosure;
use App\Models\Holiday;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** 予約する API。同時に予約されたときの動きは ConcurrentReservationTest で確かめる */
class ReserveTest extends TestCase
{
    use RefreshDatabase;

    /** 金曜日。診察がある日 */
    private const TODAY = '2027-01-15';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse(self::TODAY.' 10:15'));
        Holiday::factory()->create(['date' => '2027-01-01']);
        $this->owner = User::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return TestResponse<Response>
     */
    private function reserve(string $date, string $startTime, array $extra = []): TestResponse
    {
        return $this->actingAs($this->owner)
            ->postJson('/api/reservations', ['date' => $date, 'start_time' => $startTime, ...$extra]);
    }

    public function test_owner_can_reserve_an_available_slot(): void
    {
        $response = $this->reserve(self::TODAY, '10:30')->assertCreated();

        $reservation = Reservation::query()->sole();
        $response->assertExactJson(['data' => [
            'id' => $reservation->id, 'date' => self::TODAY, 'start_time' => '10:30', 'can_cancel' => true,
        ]]);
        $this->assertDatabaseHas('reservations', [
            'user_id' => $this->owner->id, 'date' => self::TODAY, 'start_time' => '10:30:00',
            'source' => 'web', 'canceled_at' => null,
        ]);
    }

    public function test_reservation_is_always_for_the_logged_in_owner(): void
    {
        $other = User::factory()->create();

        $this->reserve(self::TODAY, '10:30', ['user_id' => $other->id, 'source' => 'phone'])->assertCreated();

        $reservation = Reservation::query()->sole();
        $this->assertSame($this->owner->id, $reservation->user_id);
        $this->assertSame('web', $reservation->source->value);
    }

    public function test_reserved_slot_cannot_be_reserved(): void
    {
        Reservation::factory()->guest()->create(['start_time' => '11:00']);

        $this->reserve(self::TODAY, '11:00')->assertConflict()->assertJsonValidationErrors([
            'start_time' => 'その枠は埋まりました。別の時間を選んでください。',
        ]);
        $this->assertDatabaseCount('reservations', 1);
    }

    public function test_owner_with_an_upcoming_reservation_cannot_reserve_another(): void
    {
        Reservation::factory()->create(['user_id' => $this->owner->id, 'date' => '2027-01-18', 'start_time' => '09:00']);

        $this->reserve(self::TODAY, '11:00')->assertConflict()->assertJsonValidationErrors([
            'start_time' => 'すでに予約があります。別の日時にするには、今の予約をキャンセルしてください。',
        ]);
        $this->assertDatabaseCount('reservations', 1);
    }

    public function test_past_and_canceled_reservations_do_not_block_a_new_one(): void
    {
        // 今日の 10:00 は、もう始まっている
        Reservation::factory()->create(['user_id' => $this->owner->id, 'start_time' => '10:00']);
        Reservation::factory()->canceled()->create(['user_id' => $this->owner->id, 'start_time' => '11:00']);

        $this->reserve(self::TODAY, '11:00')->assertCreated();
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function unavailableSlots(): array
    {
        $outOfRange = '今日から 1 か月後までの日付を選んでください。';
        $closed = '休診日のため予約できません。別の日を選んでください。';
        $notSlot = '予約できる時間を選んでください。';

        return [
            '過ぎた時間' => [self::TODAY, '10:00', 'start_time', '受付が終了した時間です。別の時間を選んでください。'],
            '昨日' => ['2027-01-14', '11:00', 'date', $outOfRange],
            '1 か月後の翌日' => ['2027-02-16', '11:00', 'date', $outOfRange],
            '水曜' => ['2027-01-20', '11:00', 'start_time', $closed],
            '臨時休診日' => ['2027-01-18', '11:00', 'start_time', $closed],
            '休憩時間' => [self::TODAY, '12:00', 'start_time', $notSlot],
            '枠の途中' => [self::TODAY, '11:15', 'start_time', $notSlot],
            '時間が空' => [self::TODAY, '', 'start_time', '時間を選んでください。'],
            '日付が空' => ['', '11:00', 'date', '日付を選んでください。'],
        ];
    }

    #[DataProvider('unavailableSlots')]
    public function test_unavailable_slot_is_rejected(string $date, string $startTime, string $field, string $message): void
    {
        ClinicClosure::factory()->create(['date' => '2027-01-18']);

        $this->reserve($date, $startTime)->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_guest_cannot_reserve(): void
    {
        $this->postJson('/api/reservations', ['date' => self::TODAY, 'start_time' => '11:00'])->assertUnauthorized();
    }

    public function test_staff_cannot_use_the_api_for_owners(): void
    {
        $this->actingAs(User::factory()->staff()->create())
            ->postJson('/api/reservations', ['date' => self::TODAY, 'start_time' => '11:00'])
            ->assertForbidden();
    }
}
