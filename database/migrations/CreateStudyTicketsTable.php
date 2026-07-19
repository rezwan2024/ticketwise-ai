<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateStudyTicketsTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('study_tickets', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('freescout_id', 20)->nullable();
            $table->string('freescout_url', 500)->nullable();
            $table->string('title', 500);
            $table->enum('category', ['Bug', 'How-to', 'Config', 'Integration', 'App', 'General'])->nullable();
            $table->text('why_study')->nullable();
            $table->text('key_lesson')->nullable();
            $table->string('tags', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('study_tickets');
    }
}
