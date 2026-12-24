<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('config_versions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->unsignedInteger('user_id')->nullable();
            $table->string('user_name');
            $table->string('path', 400);
            $table->string('way', 10);
            $table->json('changed');
            $table->unsignedInteger('size');
            $table->longText('body');
            $table->timestamp('created_at');
            $table->index(['server_id', 'id']);
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
        Schema::create('config_games', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('user_name');
            $table->mediumText('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('config_versions');
        Schema::dropIfExists('config_games');
    }
};
