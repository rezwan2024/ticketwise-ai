<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class AlterRocksRedesign extends Migration
{
    public function up(): void
    {
        // Disable FK checks so tables can be dropped regardless of referencing constraints
        ORM::schema()->disableForeignKeyConstraints();

        ORM::schema()->dropIfExists('rock_entries');
        ORM::schema()->dropIfExists('rock_weeks');
        ORM::schema()->dropIfExists('rocks');

        ORM::schema()->enableForeignKeyConstraints();

        // New tw_rocks — quarterly rock definitions
        ORM::schema()->create('rocks', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedTinyInteger('rock_number');
            $table->enum('type', ['Individual', 'Team'])->default('Individual');
            $table->string('title', 300);
            $table->string('owner', 100)->default('');
            $table->text('success_criteria')->nullable();
            $table->enum('quarter', ['Q1', 'Q2', 'Q3', 'Q4']);
            $table->unsignedSmallInteger('year');
            $table->timestamps();
        });

        // New tw_rock_entries — weekly on-track / off-track per rock
        ORM::schema()->create('rock_entries', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('rock_id');
            $table->unsignedTinyInteger('week_number'); // 1–13
            $table->string('week_label', 20)->default('');
            $table->date('week_date')->nullable();
            $table->enum('status', ['on_track', 'off_track']);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['rock_id', 'week_number']);
            $table->foreign('rock_id')->references('id')->on('rocks')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('rock_entries');
        ORM::schema()->dropIfExists('rocks');
    }
}
