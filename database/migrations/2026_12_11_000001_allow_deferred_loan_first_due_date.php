<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table): void {
            $table->date('first_due_date')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('loans')->whereNull('first_due_date')->exists()) {
            throw new RuntimeException('Cannot require a first due date while deferred loan schedules still exist.');
        }

        Schema::table('loans', function (Blueprint $table): void {
            $table->date('first_due_date')->nullable(false)->change();
        });
    }
};
