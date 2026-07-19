<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateTicketsTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('tickets', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('freescout_id', 20)->nullable();
            $table->string('freescout_url', 500)->nullable();
            $table->string('title', 500);
            $table->string('customer_name', 200)->nullable();
            $table->string('customer_email', 200)->nullable();
            $table->enum('category', ['Bug', 'How-to', 'Config', 'Integration', 'App', 'General'])->nullable();
            $table->enum('priority', ['Low', 'Medium', 'High', 'Urgent'])->default('Medium');
            $table->enum('status', ['Open', 'Pending', 'Resolved', 'Closed'])->default('Open');
            $table->unsignedTinyInteger('replies_count')->default(0);
            $table->integer('first_response_minutes')->nullable();
            $table->unsignedBigInteger('system_prompt_id')->nullable();
            $table->timestamps();

            $table->foreign('system_prompt_id')->references('id')->on('system_prompts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('tickets');
    }
}
