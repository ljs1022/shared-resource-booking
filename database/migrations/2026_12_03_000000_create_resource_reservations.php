<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resources', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('type');
            $table->unsignedSmallInteger('max_duration_minutes')->nullable();
            $table->timestamps();
        });

        Schema::create('resource_opening_hours', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('resource_id')->constrained();
            $table->unsignedTinyInteger('weekday');
            $table->time('opens_at');
            $table->time('closes_at');
            $table->unique(['resource_id', 'weekday', 'opens_at']);
        });

        Schema::create('reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('resource_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status')->default('confirmed');
            $table->timestamps();
            $table->unique(['resource_id', 'id']);
        });

        Schema::create('resource_slot_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('resource_id')->constrained();
            $table->unsignedBigInteger('reservation_id');
            $table->dateTime('starts_at');
            $table->unique(['resource_id', 'starts_at'], 'resource_slot_start_unique');
            $table->foreign(['resource_id', 'reservation_id'], 'allocation_reservation_fk')
                ->references(['resource_id', 'id'])->on('reservations');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resource_slot_allocations');
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('resource_opening_hours');
        Schema::dropIfExists('resources');
    }
};
