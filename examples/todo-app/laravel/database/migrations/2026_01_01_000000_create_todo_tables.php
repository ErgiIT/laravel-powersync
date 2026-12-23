<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lists', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->timestampsTz();
        });

        Schema::create('todos', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('list_id')->constrained('lists')->cascadeOnDelete();
            $table->text('description');
            $table->boolean('completed')->default(false);
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
        });

        // PowerSync reads the tables in the publication with this name.
        DB::statement('CREATE PUBLICATION powersync FOR TABLE lists, todos');
    }

    public function down(): void
    {
        DB::statement('DROP PUBLICATION IF EXISTS powersync');
        Schema::dropIfExists('todos');
        Schema::dropIfExists('lists');
    }
};
