<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateRockWeeksTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('rock_weeks', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('rock_id');
            $table->unsignedTinyInteger('week_number');
            $table->string('week_label', 20)->nullable();
            $table->enum('status', ['On track', 'Off track', 'Current', 'Pending'])->default('Pending');
            $table->string('metric_value', 100)->nullable();
            $table->string('target_value', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('rock_id')->references('id')->on('rocks')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('rock_weeks');
    }
}
