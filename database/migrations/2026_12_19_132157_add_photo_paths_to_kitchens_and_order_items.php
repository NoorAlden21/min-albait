<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kitchens', function (Blueprint $table) {
            $table->text('cover_path')->nullable();
            $table->text('portrait_path')->nullable();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->text('image_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('kitchens', function (Blueprint $table) {
            $table->dropColumn(['cover_path', 'portrait_path']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('image_path');
        });
    }
};
