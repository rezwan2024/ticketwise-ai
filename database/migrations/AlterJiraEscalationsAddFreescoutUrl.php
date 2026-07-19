<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class AlterJiraEscalationsAddFreescoutUrl extends Migration
{
    public function up(): void
    {
        ORM::schema()->table('jira_escalations', function (Blueprint $table) {
            $table->string('freescout_url', 500)->nullable()->after('freescout_id');
        });
    }

    public function down(): void
    {
        ORM::schema()->table('jira_escalations', function (Blueprint $table) {
            $table->dropColumn('freescout_url');
        });
    }
}
