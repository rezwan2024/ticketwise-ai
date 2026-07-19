<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateAiConversationsTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('ai_conversations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->enum('parent_type', ['ticket', 'ticket_log', 'prod_issue', 'study_ticket']);
            $table->unsignedBigInteger('parent_id');
            $table->string('title', 300)->nullable();
            $table->unsignedBigInteger('system_prompt_id')->nullable();
            $table->string('model', 100)->nullable();
            $table->unsignedInteger('total_tokens')->default(0);
            $table->decimal('total_cost_usd', 10, 6)->default(0);
            $table->timestamps();

            $table->index(['parent_type', 'parent_id']);
            $table->foreign('system_prompt_id')->references('id')->on('system_prompts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('ai_conversations');
    }
}
