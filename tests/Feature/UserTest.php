<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_without_phone_is_rejected_by_the_database(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('users_owner_phone_check');

        User::factory()->create(['phone' => null]);
    }

    public function test_staff_can_be_saved_without_phone(): void
    {
        $staff = User::factory()->staff()->create();

        $this->assertDatabaseHas('users', ['id' => $staff->id, 'role' => 'staff', 'phone' => null]);
    }

    public function test_unknown_role_is_rejected_by_the_database(): void
    {
        $user = User::factory()->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('users_role_check');

        DB::table('users')->where('id', $user->id)->update(['role' => 'admin']);
    }

    public function test_same_email_with_different_case_is_rejected(): void
    {
        User::factory()->create(['email' => 'hanako@example.com']);

        $this->expectException(UniqueConstraintViolationException::class);

        User::factory()->create(['email' => 'Hanako@Example.com']);
    }

    public function test_role_cannot_be_changed_by_mass_assignment(): void
    {
        $owner = User::factory()->create();

        $owner->fill(['name' => '変更後の名前', 'role' => 'staff'])->save();

        $owner->refresh();
        $this->assertSame('変更後の名前', $owner->name);
        $this->assertSame(UserRole::Owner, $owner->role);
    }
}
