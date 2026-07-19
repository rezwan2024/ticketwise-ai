<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateProdIssuesTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('prod_issues', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('title', 500);
            $table->enum('severity', ['Critical', 'High', 'Medium', 'Low'])->default('Medium');
            $table->enum('status', ['In progress', 'Blocked', 'Resolved', 'Released'])->default('In progress');
            $table->string('jira_id', 50)->nullable();
            $table->string('jira_url', 500)->nullable();
            $table->string('component', 200)->nullable();
            $table->string('affects_version', 200)->nullable();
            $table->string('workaround', 500)->nullable();
            $table->string('fix_target', 100)->nullable();
            $table->text('my_notes')->nullable();
            $table->string('freescout_ids', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('prod_issues');
    }
}
