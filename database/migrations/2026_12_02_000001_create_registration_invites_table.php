<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_invites', function (Blueprint $table) {
            $table->id();
            $table->char('invite_code', 32)->charset('ascii')->collation('ascii_bin')->unique();
            $table->boolean('is_used')->default(false);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('binggan')->nullable();
            $table->string('email', 254)->charset('utf8mb4')->collation('utf8mb4_bin')->nullable()->index();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_invites');
    }
};
