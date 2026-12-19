<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academy_twgs', function (Blueprint $table): void {
            $table->string('designation')->nullable();
        });

        Schema::create('academy_designations', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        $now = now();
        DB::table('academy_designations')->insert(array_map(
            fn (string $name): array => ['name' => $name, 'created_at' => $now, 'updated_at' => $now],
            ['Academy TWG', 'Learning Resource Facilitator', 'Regional Officer/Secretariat'],
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('academy_designations');
        Schema::table('academy_twgs', function (Blueprint $table): void {
            $table->dropColumn('designation');
        });
    }
};
