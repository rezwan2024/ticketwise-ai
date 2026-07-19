<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateApiCostLogTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('api_cost_log', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('message_id');
            $table->string('model', 100)->nullable();
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->decimal('cost_usd', 10, 6)->default(0);
            $table->string('feature', 100)->nullable();
            $table->timestamp('logged_at')->useCurrent();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('conversation_id')->references('id')->on('ai_conversations')->cascadeOnDelete();
            $table->foreign('message_id')->references('id')->on('ai_messages')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('api_cost_log');
    }
}
