<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateKbArticlesTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('kb_articles', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('title', 500);
            $table->string('url', 500)->nullable();
            $table->longText('content')->nullable();
            $table->string('category', 200)->nullable();
            $table->string('tags', 500)->nullable();
            $table->timestamp('last_crawled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('kb_articles');
    }
}
