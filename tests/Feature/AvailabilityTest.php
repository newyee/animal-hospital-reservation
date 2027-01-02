<?php

namespace Tests\Feature;

use App\Models\ClinicClosure;
use App\Models\Holiday;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class AvailabilityTest extends TestCase
{
    use RefreshDatabase;

    /** 金曜日。診察がある日 */
    private const TODAY = '2027-01-15';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse(self::TODAY.' 08:00', 'Asia/Tokyo'));

        Holiday::factory()->create(['date' => '2027-01-01', 'name' => '元日']);
        Holiday::factory()->create(['date' => '2027-02-11', 'name' => '建国記念の日']);
    }

    /**
     * @return TestResponse<Response>
     */
    private function show(string $date): TestResponse
    {
        return $this->actingAs(User::factory()->create())->getJson("/api/availability?date={$date}");
    }

    /**
     * 開始時刻ごとの状態。
     *
     * @return array<string, string>
     */
    private function statuses(string $date): array
    {
        /** @var list<array{start_time: string, status: string}> $slots */
        $slots = $this->show($date)->assertOk()->json('data.slots');

        return array_column($slots, 'status', 'start_time');
    }

    public function test_all_slots_are_available_when_there_are_no_reservations(): void
    {
        $this->assertSame([
            '09:00' => 'available', '09:30' => 'available', '10:00' => 'available',
            '10:30' => 'available', '11:00' => 'available', '11:30' => 'available',
            '14:30' => 'available', '15:00' => 'available', '15:30' => 'available',
            '16:00' => 'available', '16:30' => 'available', '17:00' => 'available',
            '17:30' => 'available',
        ], $this->statuses(self::TODAY));
    }

    public function test_only_the_reserved_slot_is_shown_as_reserved(): void
    {
        Reservation::factory()->create(['start_time' => '10:00']);
        Reservation::factory()->guest()->create(['start_time' => '14:30']);
        Reservation::factory()->create(['date' => '2027-01-16', 'start_time' => '11:00']);

        $this->assertSame(['10:00', '14:30'], array_keys($this->statuses(self::TODAY), 'reserved', true));
    }

    public function test_canceled_slot_becomes_available_again(): void
    {
        Reservation::factory()->canceled()->create(['start_time' => '10:00']);

        $this->assertSame('available', $this->statuses(self::TODAY)['10:00']);
    }

    public function test_response_does_not_show_who_reserved(): void
    {
        Reservation::factory()->create();

        $slot = $this->show(self::TODAY)->assertOk()->json('data.slots.2');

        $this->assertSame(['start_time' => '10:00', 'status' => 'reserved'], $slot);
    }

    public function test_slot_is_past_from_its_start_time(): void
    {
        Reservation::factory()->create(['start_time' => '09:00']);
        $this->travelTo(CarbonImmutable::parse(self::TODAY.' 10:00:00', 'Asia/Tokyo'));

        $statuses = $this->statuses(self::TODAY);

        $this->assertSame(['09:00', '09:30', '10:00'], array_keys($statuses, 'past', true));
        $this->assertSame('available', $statuses['10:30']);
    }

    public function test_slot_is_available_until_just_before_its_start_time(): void
    {
        $this->travelTo(CarbonImmutable::parse(self::TODAY.' 09:59:59', 'Asia/Tokyo'));

        $this->assertSame('available', $this->statuses(self::TODAY)['10:00']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function closedDates(): array
    {
        return [
            '水曜' => ['2027-01-20'],
            '日曜' => ['2027-01-17'],
            '祝日（木曜）' => ['2027-02-11'],
            '臨時休診日（月曜）' => ['2027-01-18'],
        ];
    }

    #[DataProvider('closedDates')]
    public function test_all_slots_are_closed_on_closed_days(string $date): void
    {
        ClinicClosure::factory()->create(['date' => '2027-01-18']);

        $this->assertSame(['closed'], array_values(array_unique($this->statuses($date))));
    }

    public function test_dates_from_today_to_one_month_later_can_be_shown(): void
    {
        $this->show('2027-01-14')->assertUnprocessable()->assertJsonValidationErrors([
            'date' => '今日から 1 か月後までの日付を選んでください。',
        ]);
        $this->show('2027-01-15')->assertOk();
        $this->show('2027-02-15')->assertOk();
        $this->show('2027-02-16')->assertUnprocessable();
    }

    public function test_today_is_shown_with_the_selectable_range_when_date_is_omitted(): void
    {
        $this->show('')->assertOk()->assertJson(['data' => [
            'date' => '2027-01-15', 'first_date' => '2027-01-15', 'last_date' => '2027-02-15',
        ]]);
    }

    public function test_last_date_is_the_end_of_the_month_when_the_same_day_does_not_exist(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-31 08:00', 'Asia/Tokyo'));

        $this->assertSame('2027-02-28', app(Availability::class)->lastDate()->toDateString());
    }

    public function test_today_is_decided_in_japan_time(): void
    {
        // 日本では 1 月 16 日の 8 時、UTC ではまだ 15 日
        $this->travelTo(CarbonImmutable::parse('2027-01-15 23:00', 'UTC'));

        $this->show('2027-01-15')->assertUnprocessable();
        $this->assertSame('available', $this->statuses('2027-01-16')['09:00']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidDates(): array
    {
        return [
            '日付ではない' => ['tomorrow'],
            '存在しない日' => ['2027-01-32'],
        ];
    }

    #[DataProvider('invalidDates')]
    public function test_invalid_date_is_rejected(string $date): void
    {
        $this->show($date)->assertUnprocessable()->assertJsonValidationErrors('date');
    }

    public function test_missing_holidays_cause_an_error_instead_of_opening_holidays(): void
    {
        Holiday::query()->delete();

        $this->show(self::TODAY)->assertInternalServerError();
    }

    public function test_guest_cannot_see_availability(): void
    {
        $this->getJson('/api/availability?date='.self::TODAY)->assertUnauthorized();
    }

    public function test_staff_cannot_use_the_api_for_owners(): void
    {
        $this->actingAs(User::factory()->staff()->create())
            ->getJson('/api/availability?date='.self::TODAY)
            ->assertForbidden();
    }
}
