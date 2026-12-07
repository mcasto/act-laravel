<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * People who registered to audition on the site's own audition page
     * (replaces the Google Form). One row per email per audition: registering
     * again updates the name/phone, and restores a removed (soft-deleted) row.
     * token is the registrant's own key, kept in their browser so a return
     * visit can show the scripts/sides links again.
     */
    public function up(): void
    {
        Schema::create('audition_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audition_id')->constrained()->cascadeOnDelete();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email');
            $table->string('phone');
            $table->uuid('token')->unique();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['audition_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audition_registrations');
    }
};
