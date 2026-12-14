<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contestants', function (Blueprint $table): void {
            $table->text('absence_reason')->nullable();
            $table->timestamp('absent_at')->nullable();
            $table->foreignId('absent_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('team_members', function (Blueprint $table): void {
            $table->text('absence_reason')->nullable();
            $table->timestamp('absent_at')->nullable();
            $table->foreignId('absent_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('team_members', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('absent_by');
            $table->dropColumn(['absence_reason', 'absent_at']);
        });

        Schema::table('contestants', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('absent_by');
            $table->dropColumn(['absence_reason', 'absent_at']);
        });
    }
};
