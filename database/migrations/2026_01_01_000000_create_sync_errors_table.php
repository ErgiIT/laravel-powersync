<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_errors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('user_id')->index();

            // text, not string: these come from the device, and one that is too long must not fail the insert.
            $table->text('table_name')->nullable();
            $table->text('row_id')->nullable();
            $table->text('operation')->nullable();
            $table->text('field')->nullable();
            $table->text('value')->nullable();
            $table->text('message');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_errors');
    }
};
