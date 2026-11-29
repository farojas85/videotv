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
        Schema::create('watch_history', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('profile_id')->constrained('profiles')->cascadeOnDelete();
            $table->string('jellyfin_item_id', 32);
            $table->bigInteger('position_ticks')->default(0);
            $table->integer('position_seconds')->default(0);
            $table->float('percentage')->default(0);
            $table->boolean('completed')->default(false);
            $table->timestamp('last_watched_at')->useCurrent();
            $table->timestamps();

            $table->foreign('jellyfin_item_id')->references('jellyfin_item_id')->on('media_catalog')->cascadeOnDelete();
            $table->unique(['profile_id', 'jellyfin_item_id']);
            $table->index(['profile_id', 'jellyfin_item_id']);
            $table->index(['profile_id', 'last_watched_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('watch_history');
    }
};
