<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateTaskCommentsTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('task_comments', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('task_id');
            $table->string('author', 100)->default('Rezwan');
            $table->text('content');
            $table->timestamps();

            $table->index('task_id');
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('task_comments');
    }
}
