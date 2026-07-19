<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateQaReviewsTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('qa_reviews', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('ticket_log_id');
            $table->unsignedBigInteger('conversation_id')->nullable();
            $table->unsignedTinyInteger('score_tone')->default(0);
            $table->unsignedTinyInteger('score_completeness')->default(0);
            $table->unsignedTinyInteger('score_speed')->default(0);
            $table->unsignedTinyInteger('score_kb_usage')->default(0);
            $table->unsignedTinyInteger('score_efficiency')->default(0);
            $table->unsignedTinyInteger('overall_score')->default(0);
            $table->text('coaching_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('ticket_log_id')->references('id')->on('ticket_log')->cascadeOnDelete();
            $table->foreign('conversation_id')->references('id')->on('ai_conversations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('qa_reviews');
    }
}
