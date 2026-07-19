<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateTasksTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('tasks', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('project_id');
            $table->string('name', 500);
            $table->text('description')->nullable();
            $table->enum('priority', ['Low', 'Medium', 'High', 'Urgent'])->default('Medium');
            $table->enum('status', ['Todo', 'In Progress', 'Done'])->default('Todo');
            $table->date('due_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('project_id')->references('id')->on('task_projects')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('tasks');
    }
}
