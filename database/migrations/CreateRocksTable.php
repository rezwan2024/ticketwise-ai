<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateRocksTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('rocks', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedTinyInteger('rock_number');
            $table->string('title', 300);
            $table->text('description')->nullable();
            $table->string('target_criteria', 300)->nullable();
            $table->date('deadline')->nullable();
            $table->string('quarter', 10)->nullable();
            $table->enum('overall_status', ['On track', 'Watch', 'At risk', 'Off track'])->default('On track');
            $table->unsignedTinyInteger('progress_pct')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('rocks');
    }
}
