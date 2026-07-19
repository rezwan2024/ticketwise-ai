<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Migrations;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Schema\Blueprint;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

class AlterScorecardEntriesAddFields extends Migration
{
    public function up(): void
    {
        ORM::schema()->table('scorecard_entries', function (Blueprint $table) {
            $table->unsignedSmallInteger('tickets_resolved')->default(0)->after('tickets_joined');
            $table->decimal('avg_response_time', 5, 2)->nullable()->after('first_response_avg');
            $table->decimal('avg_resolution_time', 5, 2)->nullable()->after('avg_response_time');
            $table->unsignedTinyInteger('resolved_first_reply_pct')->nullable()->after('avg_resolution_time');
            $table->unsignedSmallInteger('trustpilot_requests')->default(0)->after('csat_score');
            $table->unsignedTinyInteger('escalations_t3')->default(0)->after('trustpilot_requests');
        });
    }

    public function down(): void
    {
        ORM::schema()->table('scorecard_entries', function (Blueprint $table) {
            $table->dropColumn([
                'tickets_resolved',
                'avg_response_time',
                'avg_resolution_time',
                'resolved_first_reply_pct',
                'trustpilot_requests',
                'escalations_t3',
            ]);
        });
    }
}
