<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // 初期値は付けない。種類を指定し忘れたら、登録できずに気づけるようにする
            $table->string('role');
            $table->string('phone')->nullable();
        });

        // プログラムに間違いがあっても、おかしなデータが入らないようにする
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('owner', 'staff'))");
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_owner_phone_check CHECK (role <> 'owner' OR phone IS NOT NULL)");
    }

    public function down(): void
    {
        // 列を消すと、上の 2 つの制約も一緒に消える
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'phone']);
        });
    }
};
