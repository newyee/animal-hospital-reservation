<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->time('start_time', precision: 0);

            // 予約する人。会員なら user_id、会員でない人（初診など）なら名前と電話番号を入れる。
            // 予約の記録を残すため、予約がある会員は消せないようにする
            $table->foreignId('user_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('guest_name')->nullable();
            $table->string('guest_phone')->nullable();

            $table->string('source');
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();
        });

        // 1 枠 1 件。キャンセルした予約は対象から外し、同じ枠をまた予約できるようにする
        DB::statement('CREATE UNIQUE INDEX reservations_active_slot_unique ON reservations (date, start_time) WHERE canceled_at IS NULL');

        // 「会員」か「名前と電話番号」の、どちらか一方だけが入っている
        DB::statement(<<<'SQL'
            ALTER TABLE reservations ADD CONSTRAINT reservations_person_check CHECK (
                (user_id IS NOT NULL AND guest_name IS NULL AND guest_phone IS NULL)
                OR (user_id IS NULL AND guest_name IS NOT NULL AND guest_phone IS NOT NULL)
            )
            SQL);

        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_source_check CHECK (source IN ('web', 'phone'))");

        // Web から予約できるのは会員だけ
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_web_member_check CHECK (source <> 'web' OR user_id IS NOT NULL)");
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
