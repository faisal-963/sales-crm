<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The page of a company or a deal looks up everything below it by these columns.
 * MySQL indexes every foreign key by itself; SQLite does not, and there each of these lists would read the whole table.
 */
return new class extends Migration
{
    private const INDEXES = [
        'contacts' => ['company_id'],
        'deals' => ['company_id'],
        'deal_stage_changes' => ['deal_id'],
        'activities' => ['company_id', 'deal_id', 'user_id'],
        'quotes' => ['company_id', 'deal_id'],
        'quote_items' => ['quote_id'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $columns) {
            Schema::table($name, fn (Blueprint $table) => array_map(fn (string $column) => $table->index($column), $columns));
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $name => $columns) {
            Schema::table($name, fn (Blueprint $table) => array_map(fn (string $column) => $table->dropIndex([$column]), $columns));
        }
    }
};
