<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateJiraEscalationsTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('jira_escalations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('freescout_id', 20)->nullable();
            $table->string('jira_id', 50)->nullable();
            $table->string('jira_url', 500)->nullable();
            $table->string('summary', 500)->nullable();
            $table->enum('priority', ['P1', 'P2', 'P3', 'P4'])->nullable();
            $table->enum('jira_status', ['Open', 'In Progress', 'In Review', 'Resolved', 'Closed'])->default('Open');
            $table->date('jira_created_date')->nullable();
            $table->date('last_replied_date')->nullable();
            $table->string('my_statuses', 500)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('jira_escalations');
    }
}
