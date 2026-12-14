<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->timestamps();
            $table->timestamp('recorded_at');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->float('accuracy') ->nullable();
            $table->float('distance');
            $table->boolean('is_mocked')->default(false);
            $table->string('device_id')->nullable();
            $table->string('status')->default('diterima');
            $table->string('note') ->nullable();
            $table->index(['user_id', 'recorded_at']);
        });
    }


    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
