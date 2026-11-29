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
        Schema::create('my_list', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('profile_id')->constrained('profiles')->cascadeOnDelete();
            $table->string('jellyfin_item_id', 32);
            $table->timestamp('added_at')->useCurrent();
            $table->timestamps();

            $table->foreign('jellyfin_item_id')->references('jellyfin_item_id')->on('media_catalog')->cascadeOnDelete();
            $table->unique(['profile_id', 'jellyfin_item_id']);
            $table->index(['profile_id', 'added_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('my_list');
    }
};
