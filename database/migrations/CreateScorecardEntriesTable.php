<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateScorecardEntriesTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('scorecard_entries', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('week_label', 20)->nullable();
            $table->date('week_start_date')->nullable();
            $table->unsignedSmallInteger('tickets_joined')->default(0);
            $table->unsignedInteger('first_response_avg')->default(0);
            $table->decimal('replies_to_resolve', 4, 2)->nullable();
            $table->decimal('csat_score', 5, 2)->nullable();
            $table->decimal('ai_bot_feedback', 5, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('scorecard_entries');
    }
}
