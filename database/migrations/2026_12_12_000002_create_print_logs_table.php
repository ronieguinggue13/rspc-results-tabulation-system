<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contest_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('account_name');
            $table->string('document_type', 50);
            $table->string('contest_status', 32);
            $table->timestamp('generated_at');
            $table->timestamps();
            $table->index(['document_type', 'generated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_logs');
    }
};
