<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Indexes for the admin list filters, default sorts and badge counts that
 * were not covered by the original table definitions.
 */
return new class extends Migration
{
    private const INDEXES = [
        // Order status tabs/filter/navigation badge, newest first inside each status.
        'orders_status_ordered_at_index' => 'orders (status, ordered_at)',
        // Default "all quotes" sort; (status, created_at) only serves the status tabs.
        'quote_requests_created_at_index' => 'quote_requests (created_at)',
        // Payment reconciliation period filter and default sort.
        'order_payment_entries_created_at_index' => 'order_payment_entries (created_at)',
        // Unread count polled by the notification bell for every open admin tab.
        'notifications_unread_index' => 'notifications (notifiable_type, notifiable_id) WHERE read_at IS NULL',
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $definition) {
            DB::statement("CREATE INDEX IF NOT EXISTS {$name} ON {$definition}");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDEXES) as $name) {
            DB::statement("DROP INDEX IF EXISTS {$name}");
        }
    }
};
