<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class AlterTasksAddSubtasksColumn extends Migration
{
    public function up(): void
    {
        ORM::schema()->table('tasks', function (Blueprint $table) {
            $table->json('subtasks')->nullable()->after('completed_at');
        });
    }

    public function down(): void
    {
        ORM::schema()->table('tasks', function (Blueprint $table) {
            $table->dropColumn('subtasks');
        });
    }
}
