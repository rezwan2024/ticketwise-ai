<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class CreateSettingsTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('settings', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('key', 200)->unique();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('settings');
    }
}
