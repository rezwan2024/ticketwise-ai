<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class AlterStudyTicketsAddFields extends Migration
{
    public function up(): void
    {
        ORM::schema()->table('study_tickets', function (Blueprint $table) {
            $table->enum('priority', ['P1', 'P2', 'P3', 'P4'])->nullable()->after('category');
            $table->enum('study_status', ['Not studied', 'In progress', 'Studied'])->default('Not studied')->after('priority');
            $table->smallInteger('qa_score')->unsigned()->nullable()->after('study_status');
            $table->smallInteger('replies_count')->unsigned()->nullable()->after('qa_score');
        });
    }

    public function down(): void
    {
        ORM::schema()->table('study_tickets', function (Blueprint $table) {
            $table->dropColumn(['priority', 'study_status', 'qa_score', 'replies_count']);
        });
    }
}
