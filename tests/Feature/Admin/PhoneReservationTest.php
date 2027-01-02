<?php

namespace Tests\Feature\Admin;

use App\Models\ClinicClosure;
use App\Models\Holiday;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** スタッフによる電話予約の代理登録と、飼い主の検索 */
class PhoneReservationTest extends TestCase
{
    use RefreshDatabase;

    /** 金曜日。診察がある日 */
    private const TODAY = '2027-01-15';

    private const URL = '/api/admin/reservations';

    private const SEARCH_URL = '/api/admin/owners/search';

    private const GUEST = ['guest_name' => '鈴木一郎', 'guest_phone' => '090-2222-2222'];

    private const SLOT = ['date' => self::TODAY, 'start_time' => '11:00'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse(self::TODAY.' 10:00'));
        Holiday::factory()->create(['date' => '2027-01-01']);
        $this->actingAs(User::factory()->staff()->create());
    }

    public function test_staff_can_reserve_for_a_member(): void
    {
        $member = User::factory()->create(['name' => '山田花子', 'phone' => '090-1111-1111']);

        $id = $this->postJson(self::URL, [...self::SLOT, 'user_id' => $member->id])->assertCreated()
            ->assertJsonPath('data.name', '山田花子')
            ->assertJsonPath('data.source', 'phone')
            ->json('data.id');

        // 本人の一覧にも出る
        $this->actingAs($member)->getJson('/api/reservations')->assertJsonPath('data.0.id', $id);
    }

    public function test_staff_can_reserve_for_a_person_without_account(): void
    {
        $this->postJson(self::URL, [...self::SLOT, ...self::GUEST])->assertCreated()
            ->assertJsonPath('data.name', '鈴木一郎')
            ->assertJsonPath('data.phone', '090-2222-2222');

        $this->assertDatabaseHas('reservations', [...self::SLOT, ...self::GUEST, 'user_id' => null, 'source' => 'phone']);
    }

    public function test_limits_for_owners_are_not_applied(): void
    {
        $member = User::factory()->create();
        Reservation::factory()->create(['user_id' => $member->id, 'start_time' => '11:30']);

        $this->postJson(self::URL, [...self::SLOT, 'user_id' => $member->id])->assertCreated();
        $this->postJson(self::URL, ['date' => '2027-12-24', 'start_time' => '09:00', 'user_id' => $member->id])->assertCreated();
    }

    public function test_slot_that_is_not_available_cannot_be_reserved(): void
    {
        Reservation::factory()->create(['start_time' => '11:00']);
        ClinicClosure::factory()->create(['date' => '2027-01-18']);

        $reserve = fn (string $date, string $startTime) => $this->postJson(self::URL, [
            'date' => $date, 'start_time' => $startTime, ...self::GUEST,
        ]);

        $reserve(self::TODAY, '11:00')->assertConflict()->assertJsonValidationErrors('start_time');
        $reserve(self::TODAY, '10:00')->assertUnprocessable()->assertJsonValidationErrors('start_time');
        $reserve('2027-01-18', '11:00')->assertUnprocessable()->assertJsonValidationErrors('start_time');
        $reserve('2027-01-20', '11:00')->assertUnprocessable()->assertJsonValidationErrors('start_time');
        $reserve('2028-01-14', '11:00')->assertUnprocessable()->assertJsonValidationErrors('date');
        $reserve(self::TODAY, '12:00')->assertUnprocessable()->assertJsonValidationErrors('start_time');
        $this->assertDatabaseCount('reservations', 1);
    }

    public function test_person_must_be_either_a_member_or_a_name_and_phone(): void
    {
        $member = User::factory()->create();
        $staff = User::factory()->staff()->create();

        $errors = fn (array $person) => array_keys(
            $this->postJson(self::URL, [...self::SLOT, ...$person])->assertUnprocessable()->json('errors'),
        );

        $this->assertSame(['guest_name', 'guest_phone'], $errors([]));
        $this->assertSame(['guest_phone'], $errors(['guest_name' => '鈴木一郎']));
        $this->assertSame(['user_id'], $errors(['user_id' => $member->id, ...self::GUEST]));
        $this->assertSame(['user_id'], $errors(['user_id' => $staff->id]));
        $this->assertSame(['user_id'], $errors(['user_id' => 999999]));
        $this->assertDatabaseCount('reservations', 0);
    }

    #[TestWith(['0312345678', true])]
    #[TestWith(['090-1234-5678', true])]
    #[TestWith(['090-1234', false])]
    #[TestWith(['090-1234-56789', false])]
    #[TestWith(['0---------', false])]
    #[TestWith(['1234567890', false])]
    #[TestWith(['０９０１２３４５６７８', false])]
    public function test_phone_number_is_checked(string $phone, bool $valid): void
    {
        $this->postJson(self::URL, [...self::SLOT, 'guest_name' => '鈴木一郎', 'guest_phone' => $phone])
            ->assertStatus($valid ? 201 : 422);
    }

    /** @param  list<string>  $names */
    #[TestWith(['花子', ['山田 花子']])]
    #[TestWith(['山田花子', ['山田 花子']])]
    #[TestWith(['田　花', ['山田 花子']])]
    #[TestWith(['山田', ['山田 花子', '山田太郎']])]
    #[TestWith(['090-1111', ['山田 花子']])]
    #[TestWith(['11112222', ['山田 花子']])]
    #[TestWith(['０３１２', ['山田太郎']])]
    #[TestWith(['佐藤', []])]
    #[TestWith(['%', []])]
    #[TestWith(['-', []])]
    public function test_owners_can_be_found_by_part_of_name_or_phone(string $keyword, array $names): void
    {
        User::factory()->create(['name' => '山田 花子', 'phone' => '090-1111-2222']);
        User::factory()->create(['name' => '山田太郎', 'phone' => '0312345678']);
        User::factory()->staff()->create(['name' => '佐藤', 'phone' => '090-1111-3333']);

        $found = $this->postJson(self::SEARCH_URL, ['keyword' => $keyword])->assertOk()->json('data.*.name');

        $this->assertEqualsCanonicalizing($names, $found);
    }

    public function test_search_returns_only_what_staff_needs(): void
    {
        $owner = User::factory()->create(['name' => '山田花子']);
        User::factory()->count(25)->create(['name' => '田中']);

        $this->postJson(self::SEARCH_URL, ['keyword' => '山田'])->assertExactJson([
            'data' => [['id' => $owner->id, 'name' => '山田花子', 'phone' => $owner->phone]],
        ]);
        $this->postJson(self::SEARCH_URL, ['keyword' => '田中'])->assertJsonCount(20, 'data');
        $this->postJson(self::SEARCH_URL, ['keyword' => ' '])->assertUnprocessable()->assertJsonValidationErrors('keyword');
    }

    public function test_only_staff_can_use_the_api(): void
    {
        $this->actingAs(User::factory()->create());
        $this->postJson(self::URL, [...self::SLOT, ...self::GUEST])->assertForbidden();
        $this->postJson(self::SEARCH_URL, ['keyword' => '山田'])->assertForbidden();

        $this->app->make('auth')->forgetGuards();
        $this->postJson(self::URL, [...self::SLOT, ...self::GUEST])->assertUnauthorized();
        $this->postJson(self::SEARCH_URL, ['keyword' => '山田'])->assertUnauthorized();
        $this->assertDatabaseCount('reservations', 0);
    }
}
