<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateTicketLogMessagesTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('ticket_log_messages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('ticket_log_id');
            $table->string('sender_name', 200)->nullable();
            $table->enum('sender_role', ['customer', 'agent', 'system'])->default('customer');
            $table->longText('body');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('ticket_log_id')->references('id')->on('ticket_log')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('ticket_log_messages');
    }
}
