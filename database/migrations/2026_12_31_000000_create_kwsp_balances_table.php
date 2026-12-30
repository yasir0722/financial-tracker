<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Balance snapshots copied from KWSP i-Akaun. Kept apart from transactions so they never count as income.
        Schema::create('kwsp_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('balance_date');
            $table->decimal('persaraan', 15, 2);
            $table->decimal('sejahtera', 15, 2);
            $table->decimal('fleksibel', 15, 2);
            $table->timestamps();
            $table->unique(['user_id', 'balance_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kwsp_balances');
    }
};
