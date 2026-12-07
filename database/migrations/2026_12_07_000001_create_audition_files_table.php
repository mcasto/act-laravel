<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Scripts/sides for an audition (almost always PDFs), uploaded by the
     * director or an admin. Listed publicly on the audition page (people look
     * over the parts before deciding to register). Stored on the private disk
     * under audition-files/ and downloaded through /api/audition-files/{token},
     * so removing a file takes it offline at once.
     */
    public function up(): void
    {
        Schema::create('audition_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audition_id')->constrained()->cascadeOnDelete();
            $table->string('original_name');
            $table->string('path');
            $table->string('mime')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->uuid('token')->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audition_files');
    }
};
