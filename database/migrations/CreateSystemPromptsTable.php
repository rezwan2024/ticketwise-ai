<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateSystemPromptsTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('system_prompts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 200);
            $table->string('slug', 100)->unique();
            $table->string('icon', 10)->nullable();
            $table->text('description')->nullable();
            $table->longText('system_prompt')->nullable();
            $table->string('model', 100)->nullable();
            $table->decimal('temperature', 3, 2)->default(0.30);
            $table->unsignedSmallInteger('max_tokens')->default(2000);
            $table->string('trigger_keywords', 500)->nullable();
            $table->tinyInteger('is_default')->default(0);
            $table->tinyInteger('is_qa_prompt')->default(0);
            $table->unsignedInteger('analyses_count')->default(0);
            $table->unsignedTinyInteger('helpfulness_score')->default(0);
            $table->unsignedInteger('ratings_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('system_prompts');
    }
}
