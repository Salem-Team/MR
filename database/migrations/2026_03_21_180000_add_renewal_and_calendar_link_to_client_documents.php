<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('client_documents', 'renew_at')) {
                $table->date('renew_at')->nullable()->after('notes');
            }
            if (! Schema::hasColumn('client_documents', 'renewal_title')) {
                $table->string('renewal_title', 255)->nullable()->after('renew_at');
            }
            if (! Schema::hasColumn('client_documents', 'renewal_description')) {
                $table->text('renewal_description')->nullable()->after('renewal_title');
            }
            if (! Schema::hasColumn('client_documents', 'renewal_week_before_notified_at')) {
                $table->timestamp('renewal_week_before_notified_at')->nullable()->after('renewal_description');
            }
            if (! Schema::hasColumn('client_documents', 'renewal_due_notified_at')) {
                $table->timestamp('renewal_due_notified_at')->nullable()->after('renewal_week_before_notified_at');
            }
        });

        Schema::table('calendar_events', function (Blueprint $table) {
            if (! Schema::hasColumn('calendar_events', 'client_document_id')) {
                $table->foreignId('client_document_id')
                    ->nullable()
                    ->after('user_id')
                    ->constrained('client_documents')
                    ->nullOnDelete();
                $table->index('client_document_id');
            }
        });

        Schema::table('client_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('client_documents', 'calendar_event_id')) {
                $table->foreignId('calendar_event_id')
                    ->nullable()
                    ->after('renewal_due_notified_at')
                    ->constrained('calendar_events')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('client_documents', function (Blueprint $table) {
            if (Schema::hasColumn('client_documents', 'calendar_event_id')) {
                $table->dropForeign(['calendar_event_id']);
                $table->dropColumn('calendar_event_id');
            }
            $table->dropColumn([
                'renew_at',
                'renewal_title',
                'renewal_description',
                'renewal_week_before_notified_at',
                'renewal_due_notified_at',
            ]);
        });

        Schema::table('calendar_events', function (Blueprint $table) {
            if (Schema::hasColumn('calendar_events', 'client_document_id')) {
                $table->dropForeign(['client_document_id']);
                $table->dropColumn('client_document_id');
            }
        });
    }
};
