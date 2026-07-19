<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class AddQaStatusToTicketLogTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->table('ticket_log', function (Blueprint $table) {
            $table->enum('qa_status', ['open', 'pending', 'waiting', 'closed', 'sent'])->nullable()->after('needs_note');
        });
    }

    public function down(): void
    {
        ORM::schema()->table('ticket_log', function (Blueprint $table) {
            $table->dropColumn('qa_status');
        });
    }
}
