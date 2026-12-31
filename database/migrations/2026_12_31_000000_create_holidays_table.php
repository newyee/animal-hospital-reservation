<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** 国民の祝日。holidays:import コマンドで、内閣府の一覧から取り込む */
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
    }
};
