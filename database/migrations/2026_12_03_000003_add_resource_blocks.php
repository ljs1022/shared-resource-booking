<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resource_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('resource_id')->constrained();
            $table->foreignId('created_by')->constrained('users');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('reason', 500);
            $table->timestamps();
            $table->unique(['resource_id', 'id']);
        });

        Schema::table('resource_slot_allocations', function (Blueprint $table): void {
            $table->dropForeign('allocation_reservation_fk');
        });
        Schema::table('resource_slot_allocations', function (Blueprint $table): void {
            $table->unsignedBigInteger('reservation_id')->nullable()->change();
            $table->unsignedBigInteger('resource_block_id')->nullable();
        });
        Schema::table('resource_slot_allocations', function (Blueprint $table): void {
            $table->foreign(['resource_id', 'reservation_id'], 'allocation_reservation_fk')
                ->references(['resource_id', 'id'])->on('reservations');
            $table->foreign(['resource_id', 'resource_block_id'], 'allocation_block_fk')
                ->references(['resource_id', 'id'])->on('resource_blocks');
        });

        DB::statement('ALTER TABLE resource_slot_allocations ADD CONSTRAINT allocation_single_source CHECK ((reservation_id IS NULL) <> (resource_block_id IS NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE resource_slot_allocations DROP CHECK allocation_single_source');
        DB::table('resource_slot_allocations')->whereNotNull('resource_block_id')->delete();

        Schema::table('resource_slot_allocations', function (Blueprint $table): void {
            $table->dropForeign('allocation_block_fk');
            $table->dropForeign('allocation_reservation_fk');
        });
        Schema::table('resource_slot_allocations', function (Blueprint $table): void {
            $table->dropColumn('resource_block_id');
            $table->unsignedBigInteger('reservation_id')->nullable(false)->change();
        });
        Schema::table('resource_slot_allocations', function (Blueprint $table): void {
            $table->foreign(['resource_id', 'reservation_id'], 'allocation_reservation_fk')
                ->references(['resource_id', 'id'])->on('reservations');
        });

        Schema::dropIfExists('resource_blocks');
    }
};
