<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class AlterRocksAddAutoMetric extends Migration
{
    public function up(): void
    {
        ORM::schema()->table('rocks', function (Blueprint $table) {
            $table->string('auto_metric', 50)->nullable()->after('year');
            $table->string('threshold_op', 3)->nullable()->after('auto_metric');
            $table->decimal('threshold_val', 8, 2)->nullable()->after('threshold_op');
        });
    }

    public function down(): void
    {
        ORM::schema()->table('rocks', function (Blueprint $table) {
            $table->dropColumn(['auto_metric', 'threshold_op', 'threshold_val']);
        });
    }
}
