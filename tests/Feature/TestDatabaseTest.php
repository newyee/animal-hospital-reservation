<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TestDatabaseTest extends TestCase
{
    use RefreshDatabase;

    /**
     * テスト専用の PostgreSQL につながり、マイグレーションでテーブルを作れることを確かめる。
     */
    public function test_tests_use_the_dedicated_postgresql_database(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $this->assertSame('testing', DB::scalar('select current_database()'));
        $this->assertTrue(Schema::hasTable('users'));
    }
}
