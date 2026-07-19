<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateTaskProjectsTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('task_projects', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('task_projects');
    }
}
