<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contests', function (Blueprint $table) {
            $table->timestamp('validator_confirmed_at')->nullable()->after('status');
            $table->foreignId('validator_confirmed_by')->nullable()->after('validator_confirmed_at')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('contests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('validator_confirmed_by');
            $table->dropColumn('validator_confirmed_at');
        });
    }
};
