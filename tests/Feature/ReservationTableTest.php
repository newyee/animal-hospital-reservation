<?php

namespace Tests\Feature;

use App\Enums\ReservationSource;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** プログラムに間違いがあっても、おかしな予約がデータベースに入らないことを確かめる */
class ReservationTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_slot_cannot_be_reserved_twice(): void
    {
        Reservation::factory()->create();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->expectExceptionMessage('reservations_active_slot_unique');

        Reservation::factory()->guest()->create();
    }

    public function test_canceled_slot_can_be_reserved_again(): void
    {
        Reservation::factory()->canceled()->count(2)->create();
        Reservation::factory()->create();

        $this->assertDatabaseCount('reservations', 3);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidReservations(): array
    {
        $phone = ['source' => ReservationSource::Phone];

        return [
            '予約する人がいない' => [[...$phone, 'user_id' => null], 'reservations_person_check'],
            '会員と名前の両方がある' => [[...$phone, 'guest_name' => '山田花子', 'guest_phone' => '090-0000-0000'], 'reservations_person_check'],
            '会員でない人の電話番号がない' => [[...$phone, 'user_id' => null, 'guest_name' => '山田花子'], 'reservations_person_check'],
            '会員でない人の Web 予約' => [['user_id' => null, 'guest_name' => '山田花子', 'guest_phone' => '090-0000-0000'], 'reservations_web_member_check'],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('invalidReservations')]
    public function test_invalid_reservation_is_rejected_by_the_database(array $attributes, string $constraint): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage($constraint);

        Reservation::factory()->create($attributes);
    }

    public function test_member_with_reservations_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        Reservation::factory()->create(['user_id' => $user->id]);

        $this->expectException(QueryException::class);

        $user->delete();
    }
}
