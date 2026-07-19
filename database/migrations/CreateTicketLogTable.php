<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateTicketLogTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('ticket_log', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('freescout_id', 20)->nullable();
            $table->string('freescout_url', 500)->nullable();
            $table->string('title', 500);
            $table->string('customer_name', 200)->nullable();
            $table->string('customer_email', 200)->nullable();
            $table->enum('category', ['Bug', 'How-to', 'Config', 'Integration', 'App', 'General'])->nullable();
            $table->enum('priority', ['Low', 'Medium', 'High', 'Urgent'])->nullable();
            $table->enum('status', ['Solved', 'Closed'])->default('Solved');
            $table->unsignedTinyInteger('replies_count')->default(0);
            $table->integer('first_response_minutes')->nullable();
            $table->string('week_label', 20)->nullable();
            $table->date('closed_date')->nullable();
            $table->text('portfolio_note')->nullable();
            $table->text('ai_summary')->nullable();
            $table->string('tags', 500)->nullable();
            $table->tinyInteger('needs_note')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('ticket_log');
    }
}
