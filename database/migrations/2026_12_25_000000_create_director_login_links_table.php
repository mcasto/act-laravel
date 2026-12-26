<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sign-in links an admin emails to a production-team member from the
     * Production Team Access dialog. Opening one signs that browser in. Only
     * a SHA-256 hash of the link's token is stored. Tied to the grant, so
     * removing the person from the show kills their links too.
     */
    public function up(): void
    {
        Schema::create('director_login_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('show_access_grant_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('director_login_links');
    }
};
