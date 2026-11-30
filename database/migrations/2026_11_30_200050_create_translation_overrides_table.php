<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Translations changed by an administrator. They replace the built-in text from lang/<locale>.json
 * (keyed by the English text) on the web page, in server messages and in the Android app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translation_overrides', function (Blueprint $t) {
            $t->id();
            $t->string('locale', 10);
            // The English text can be long, so it is matched by its SHA-256.
            $t->char('key_hash', 64);
            $t->text('key');
            $t->text('value');
            $t->string('updated_by', 120)->nullable();
            $t->unsignedBigInteger('updated_at')->default(0);
            $t->unique(['locale', 'key_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translation_overrides');
    }
};
