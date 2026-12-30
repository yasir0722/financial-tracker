<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->date('posted_date')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('transactions')->whereNull('posted_date')->exists()) {
            throw new RuntimeException(
                'Cannot make transactions.posted_date required while NULL values exist. Resolve those rows explicitly before rolling back.'
            );
        }

        Schema::table('transactions', function (Blueprint $table) {
            $table->date('posted_date')->nullable(false)->change();
        });
    }
};
