<?php

namespace Tests\Feature;

use App\Models\Holiday;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** 自分の予約の一覧とキャンセル */
class MyReservationsTest extends TestCase
{
    use RefreshDatabase;

    /** 金曜日。診察がある日 */
    private const TODAY = '2027-01-15';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse(self::TODAY.' 10:00'));
        $this->owner = User::factory()->create();
    }

    private function reservation(string $date, string $startTime): Reservation
    {
        return Reservation::factory()->create(['user_id' => $this->owner->id, 'date' => $date, 'start_time' => $startTime]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function cancel(int|string $id): TestResponse
    {
        return $this->actingAs($this->owner)->deleteJson("/api/reservations/{$id}");
    }

    public function test_list_shows_own_reservations_from_the_oldest(): void
    {
        $future = $this->reservation('2027-01-18', '09:00');
        $now = $this->reservation(self::TODAY, '10:00');
        $earlier = $this->reservation(self::TODAY, '09:30');
        $lastYear = $this->reservation('2026-12-14', '17:30');
        // 出てはいけないもの
        Reservation::factory()->canceled()->create(['user_id' => $this->owner->id, 'start_time' => '11:00']);
        Reservation::factory()->create(['start_time' => '11:30']);

        $this->actingAs($this->owner)->getJson('/api/reservations')->assertOk()->assertExactJson(['data' => [
            ['id' => $lastYear->id, 'date' => '2026-12-14', 'start_time' => '17:30', 'can_cancel' => false],
            ['id' => $earlier->id, 'date' => self::TODAY, 'start_time' => '09:30', 'can_cancel' => false],
            ['id' => $now->id, 'date' => self::TODAY, 'start_time' => '10:00', 'can_cancel' => false],
            ['id' => $future->id, 'date' => '2027-01-18', 'start_time' => '09:00', 'can_cancel' => true],
        ]]);
    }

    public function test_owner_can_cancel_until_just_before_the_start_time(): void
    {
        $reservation = $this->reservation(self::TODAY, '10:30');
        $this->travelTo(CarbonImmutable::parse(self::TODAY.' 10:29:59'));

        $this->cancel($reservation->id)->assertNoContent();

        // 記録は残り、キャンセルした日時が入る
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'canceled_at' => self::TODAY.' 10:29:59']);
        $this->getJson('/api/reservations')->assertExactJson(['data' => []]);
    }

    public function test_reservation_cannot_be_canceled_from_its_start_time(): void
    {
        $reservation = $this->reservation(self::TODAY, '10:00');

        $this->cancel($reservation->id)->assertConflict()->assertJsonValidationErrors([
            'reservation' => '開始時刻を過ぎた予約はキャンセルできません。',
        ]);
        $this->assertNull($reservation->refresh()->canceled_at);
    }

    public function test_reservation_of_another_person_looks_the_same_as_a_missing_one(): void
    {
        $others = Reservation::factory()->create(['start_time' => '11:00']);

        $response = $this->cancel($others->id)->assertNotFound();
        $missing = $this->cancel($others->id + 1)->assertNotFound();

        $this->assertSame($missing->json(), $response->json());
        $this->assertNull($others->refresh()->canceled_at);
    }

    public function test_canceling_twice_keeps_the_first_canceled_time(): void
    {
        $reservation = $this->reservation(self::TODAY, '11:00');
        $this->cancel($reservation->id)->assertNoContent();

        $this->travel(5)->minutes();

        $this->cancel($reservation->id)->assertNotFound();
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'canceled_at' => self::TODAY.' 10:00:00']);
    }

    public function test_slot_can_be_reserved_again_after_cancellation(): void
    {
        Holiday::factory()->create(['date' => '2027-01-01']);
        $reservation = $this->reservation(self::TODAY, '11:00');
        $this->cancel($reservation->id)->assertNoContent();

        $this->postJson('/api/reservations', ['date' => self::TODAY, 'start_time' => '11:00'])->assertCreated();
    }

    public function test_invalid_id_is_not_found(): void
    {
        $this->cancel('abc')->assertNotFound();
        $this->cancel(str_repeat('9', 30))->assertNotFound();
    }

    public function test_guest_and_staff_cannot_use_the_api_for_owners(): void
    {
        $reservation = $this->reservation(self::TODAY, '11:00');

        $this->getJson('/api/reservations')->assertUnauthorized();
        $this->deleteJson("/api/reservations/{$reservation->id}")->assertUnauthorized();

        $this->actingAs(User::factory()->staff()->create());
        $this->getJson('/api/reservations')->assertForbidden();
        $this->deleteJson("/api/reservations/{$reservation->id}")->assertForbidden();
        $this->assertNull($reservation->refresh()->canceled_at);
    }
}
