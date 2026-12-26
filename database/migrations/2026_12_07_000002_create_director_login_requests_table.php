<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Email sign-in for the director page, with no codes to type: the screen
     * that asked keeps request_secret and polls; tapping the emailed link
     * (link_token, opened in any browser or device) approves the request, and
     * the waiting screen then claims its token. Both secrets are stored only
     * as SHA-256 hashes. A row is made for every request, known email or not
     * (user_id null), so the answer never reveals who has access.
     */
    public function up(): void
    {
        Schema::create('director_login_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('device_name', 100);
            $table->string('request_secret_hash', 64);
            $table->string('link_token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamps();

            $table->index(['email', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('director_login_requests');
    }
};
