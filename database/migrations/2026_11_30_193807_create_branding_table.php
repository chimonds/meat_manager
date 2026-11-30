<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The application's name, description and logo, set by an administrator on the Settings page.
 * One row. Empty values mean the built-in defaults. The logo is kept in the database so it moves
 * to production with the data and needs no file storage on the server.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branding', function (Blueprint $t) {
            $t->unsignedTinyInteger('id')->primary();
            $t->string('name', 80)->nullable();
            $t->string('description', 160)->nullable();
            $t->mediumText('logo')->nullable(); // base64 of the image
            $t->string('logo_type', 40)->nullable();
            $t->unsignedBigInteger('updated_at')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branding');
    }
};
