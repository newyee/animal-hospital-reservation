<?php

namespace Tests\Feature\Admin;

use App\Models\Holiday;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** スタッフの予約表とキャンセル */
class ReservationsTest extends TestCase
{
    use RefreshDatabase;

    /** 金曜日。診察がある日 */
    private const TODAY = '2027-01-15';

    private const URL = '/api/admin/reservations';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse(self::TODAY.' 10:00'));
        Holiday::factory()->create(['date' => '2027-01-01']);
        $this->actingAs(User::factory()->staff()->create());
    }

    public function test_table_shows_all_slots_with_who_reserved(): void
    {
        $member = User::factory()->create(['name' => '山田花子', 'phone' => '090-1111-1111']);
        $past = Reservation::factory()->create(['user_id' => $member->id, 'start_time' => '09:30']);
        $guest = Reservation::factory()->guest()->create([
            'start_time' => '11:00', 'guest_name' => '鈴木一郎', 'guest_phone' => '090-2222-2222',
        ]);
        Reservation::factory()->canceled()->create(['start_time' => '11:30']);

        $slots = $this->getJson(self::URL)->assertOk()->assertJsonPath('data.date', self::TODAY)
            ->assertJsonCount(13, 'data.slots')->json('data.slots');

        $this->assertSame([
            ['start_time' => '09:00', 'status' => 'past', 'reservation' => null],
            ['start_time' => '09:30', 'status' => 'past', 'reservation' => [
                'id' => $past->id, 'name' => '山田花子', 'phone' => '090-1111-1111', 'source' => 'web', 'can_cancel' => false,
            ]],
        ], array_slice($slots, 0, 2));
        $this->assertSame([
            ['start_time' => '11:00', 'status' => 'reserved', 'reservation' => [
                'id' => $guest->id, 'name' => '鈴木一郎', 'phone' => '090-2222-2222', 'source' => 'phone', 'can_cancel' => true,
            ]],
            ['start_time' => '11:30', 'status' => 'available', 'reservation' => null],
        ], array_slice($slots, 4, 2));
    }

    public function test_past_days_and_days_beyond_one_month_can_be_shown(): void
    {
        Reservation::factory()->create(['date' => '2027-01-14', 'start_time' => '09:00']);

        $this->getJson(self::URL.'?date=2027-01-14')->assertOk()->assertJsonPath('data.slots.0.reservation.can_cancel', false);
        $this->getJson(self::URL.'?date=2027-12-24')->assertOk()->assertJsonPath('data.slots.0.status', 'available');
    }

    public function test_reservation_on_a_closed_day_is_not_hidden(): void
    {
        Reservation::factory()->create(['date' => '2027-01-20', 'start_time' => '09:00']);

        $this->getJson(self::URL.'?date=2027-01-20')->assertOk()
            ->assertJsonPath('data.slots.0.status', 'closed')
            ->assertJsonPath('data.slots.0.reservation.can_cancel', true);
    }

    public function test_year_without_holidays_is_explained(): void
    {
        $this->getJson(self::URL.'?date=2028-01-10')->assertUnprocessable()->assertJsonValidationErrors([
            'date' => '2028 年の祝日がまだ登録されていないため、表示できません。',
        ]);
        $this->getJson(self::URL.'?date=abc')->assertUnprocessable()->assertJsonValidationErrors('date');
    }

    public function test_number_of_queries_does_not_grow_with_reservations(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };

        Reservation::factory()->create(['start_time' => '11:00']);
        $one = $count();
        Reservation::factory()->create(['start_time' => '14:30']);
        Reservation::factory()->create(['start_time' => '15:00']);

        $this->assertSame($one, $count());
    }

    public function test_staff_can_cancel_any_upcoming_reservation(): void
    {
        $member = Reservation::factory()->create(['start_time' => '11:00']);
        $guest = Reservation::factory()->guest()->create(['start_time' => '11:30']);

        $this->deleteJson(self::URL."/{$member->id}")->assertNoContent();
        $this->deleteJson(self::URL."/{$guest->id}")->assertNoContent();

        $this->assertDatabaseHas('reservations', ['id' => $member->id, 'canceled_at' => self::TODAY.' 10:00:00']);
        $this->assertDatabaseHas('reservations', ['id' => $guest->id, 'canceled_at' => self::TODAY.' 10:00:00']);
        $this->deleteJson(self::URL."/{$member->id}")->assertNotFound();
    }

    public function test_staff_cannot_cancel_from_the_start_time(): void
    {
        $reservation = Reservation::factory()->create(['start_time' => '10:00']);

        $this->deleteJson(self::URL."/{$reservation->id}")->assertConflict()->assertJsonValidationErrors([
            'reservation' => '開始時刻を過ぎた予約はキャンセルできません。',
        ]);
        $this->assertNull($reservation->refresh()->canceled_at);
    }

    public function test_owner_cannot_use_the_api_for_staff(): void
    {
        $owner = User::factory()->create();
        $reservation = Reservation::factory()->create(['user_id' => $owner->id, 'start_time' => '11:00']);
        $this->actingAs($owner);

        $this->getJson(self::URL)->assertForbidden();
        $this->deleteJson(self::URL."/{$reservation->id}")->assertForbidden();
        $this->assertNull($reservation->refresh()->canceled_at);
    }

    public function test_guest_cannot_use_the_api_for_staff(): void
    {
        $this->app->make('auth')->forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->deleteJson(self::URL.'/1')->assertUnauthorized();
    }
}
