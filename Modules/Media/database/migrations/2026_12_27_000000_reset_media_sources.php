<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('media_files');
        Schema::dropIfExists('media_sources');
        Schema::dropIfExists('media_translations');
        Schema::dropIfExists('media');

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->boolean('is_decorative')->default(false);
            $table->timestamps();
        });

        Schema::create('media_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->restrictOnDelete();
            $table->foreignId('language_id')->constrained('languages')->restrictOnDelete();
            $table->string('alt', 255)->nullable();
            $table->string('title', 255)->nullable();
            $table->timestamps();
            $table->unique(['media_id', 'language_id']);
        });

        Schema::create('media_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('profile', 50);
            $table->string('key', 50);
            $table->unsignedInteger('priority')->nullable();
            $table->timestamps();
            $table->unique(['media_id', 'profile', 'key']);
            $table->unique(['media_id', 'profile', 'priority']);
        });

        Schema::create('media_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained('media_sources')->cascadeOnDelete();
            $table->string('format', 10);
            $table->string('mime_type', 100);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedInteger('size');
            $table->string('storage_disk', 50);
            $table->string('storage_key', 255);
            $table->char('checksum', 64);
            $table->unsignedInteger('version')->default(1);
            $table->string('original_name', 255)->nullable();
            $table->boolean('is_original')->default(false);
            $table->timestamps();
            $table->unique(['source_id', 'format']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_files');
        Schema::dropIfExists('media_sources');
        Schema::dropIfExists('media_translations');
        Schema::dropIfExists('media');

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->boolean('is_decorative')->default(false);
            $table->timestamps();
        });

        Schema::create('media_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->restrictOnDelete();
            $table->foreignId('language_id')->constrained('languages')->restrictOnDelete();
            $table->string('alt', 255)->nullable();
            $table->string('title', 255)->nullable();
            $table->timestamps();
            $table->unique(['media_id', 'language_id']);
        });

        Schema::create('media_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('profile', 50);
            $table->string('variant_key', 50);
            $table->string('format', 10);
            $table->string('mime_type', 100);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedInteger('size');
            $table->string('storage_disk', 50);
            $table->string('storage_key', 255);
            $table->char('checksum', 64);
            $table->unsignedInteger('version')->default(1);
            $table->string('original_name', 255)->nullable();
            $table->timestamps();
            $table->unique(['media_id', 'profile', 'variant_key', 'format']);
        });
    }
};
