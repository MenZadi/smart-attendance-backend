<?php

// Buat dulu dengan:
//   php artisan make:migration create_field_activity_tables
// lalu tempel sebagai isi file migrasi yang terbentuk.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('location_name')->nullable();       // lokasi tujuan
            $table->date('scheduled_date');
            $table->string('status')->default('direncanakan'); // direncanakan | berjalan | selesai
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('activity_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('path');                            // lokasi file (disk privat)
            $table->string('caption')->nullable();
            $table->string('place_name')->nullable();          // nama tempat dari geocoder HP
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->float('accuracy')->nullable();
            $table->boolean('is_mocked')->default(false);
            $table->boolean('is_rooted')->default(false);
            $table->boolean('is_emulator')->default(false);
            $table->boolean('dev_mode')->default(false);
            $table->string('device_id')->nullable();
            $table->string('client_time')->nullable();         // jam pada cap foto (untuk audit)
            $table->timestamp('captured_at');                  // jam server saat foto diterima
            $table->timestamps();

            $table->index(['assignment_id', 'captured_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_photos');
        Schema::dropIfExists('assignments');
    }
};