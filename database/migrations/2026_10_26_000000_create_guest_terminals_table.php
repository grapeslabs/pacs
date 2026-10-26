<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('guest_terminals', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('token_hash', 64)->nullable()->unique();
            $table->string('pairing_code', 8)->nullable()->index();
            $table->timestamp('pairing_code_expires_at')->nullable();
            $table->timestamp('pairing_code_used_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_terminals');
    }
};
