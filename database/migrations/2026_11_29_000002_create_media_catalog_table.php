<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('media_catalog', function (Blueprint $table) {
            $table->string('jellyfin_item_id', 32)->primary();
            $table->string('title');
            $table->text('overview')->nullable();
            $table->integer('year')->nullable();
            $table->string('rating')->nullable();
            $table->jsonb('genres')->nullable();
            $table->string('type'); // Movie | Series | Episode
            $table->jsonb('metadata')->nullable();
            $table->timestamp('synced_at')->useCurrent();
            $table->timestamps();

            $table->index(['type', 'year']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('media_catalog');
    }
};
