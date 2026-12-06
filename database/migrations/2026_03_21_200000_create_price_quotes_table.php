<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_quotes', function (Blueprint $table) {
            $table->id();
            if (Schema::hasTable('tenants')) {
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
                $table->index('tenant_id');
            }
            $table->string('quote_number')->unique()->nullable();
            $table->foreignId('client_id')->nullable()->constrained('clients')->onDelete('set null');
            $table->string('client_name');
            $table->string('client_email')->nullable();
            $table->string('client_phone')->nullable();
            $table->text('client_address')->nullable();
            $table->json('columns')->nullable();
            $table->json('items')->nullable();
            $table->boolean('tax_enabled')->default(true);
            $table->string('tax_mode', 20)->default('document');
            $table->decimal('document_tax_rate', 5, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->string('currency', 10)->default('EGP');
            $table->string('status', 20)->default('draft');
            $table->date('quote_date');
            $table->date('expiry_date')->nullable();
            $table->text('description')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->string('import_source', 20)->nullable();
            $table->unsignedBigInteger('import_legacy_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['client_id', 'status']);
            $table->index(['status', 'quote_date']);
            $table->index('created_by');
            $table->index(['import_source', 'import_legacy_id']);
        });

        $this->migrateLegacyRows();
    }

    private function migrateLegacyRows(): void
    {
        if (! Schema::hasTable('price_quotes')) {
            return;
        }

        DB::transaction(function (): void {
            if (Schema::hasTable('estimates')) {
                foreach (DB::table('estimates')->orderBy('id')->cursor() as $row) {
                    $this->insertFromLegacyRow((array) $row, 'estimate', 'estimate_number', 'estimate_date');
                }
            }
            if (Schema::hasTable('proposals')) {
                foreach (DB::table('proposals')->orderBy('id')->cursor() as $row) {
                    $this->insertFromLegacyRow((array) $row, 'proposal', 'proposal_number', 'proposal_date');
                }
            }
        });
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function insertFromLegacyRow(array $row, string $source, string $numberKey, string $dateKey): void
    {
        $exists = DB::table('price_quotes')
            ->where('import_source', $source)
            ->where('import_legacy_id', $row['id'])
            ->exists();
        if ($exists) {
            return;
        }

        $taxRate = (float) ($row['tax_rate'] ?? 0);

        DB::table('price_quotes')->insert([
            'tenant_id' => $row['tenant_id'] ?? null,
            'quote_number' => $row[$numberKey] ?? null,
            'client_id' => $row['client_id'] ?? null,
            'client_name' => $row['client_name'] ?? '',
            'client_email' => $row['client_email'] ?? null,
            'client_phone' => $row['client_phone'] ?? null,
            'client_address' => $row['client_address'] ?? null,
            'columns' => null,
            'items' => $row['items'] ?? '[]',
            'tax_enabled' => $taxRate > 0,
            'tax_mode' => 'document',
            'document_tax_rate' => $taxRate,
            'subtotal' => $row['subtotal'] ?? 0,
            'tax_amount' => $row['tax_amount'] ?? 0,
            'total' => $row['total'] ?? 0,
            'currency' => $row['currency'] ?? 'EGP',
            'status' => $row['status'] ?? 'draft',
            'quote_date' => $row[$dateKey],
            'expiry_date' => $row['expiry_date'] ?? null,
            'description' => $row['description'] ?? null,
            'notes' => $row['notes'] ?? null,
            'created_by' => $row['created_by'] ?? null,
            'import_source' => $source,
            'import_legacy_id' => $row['id'],
            'created_at' => $row['created_at'] ?? now(),
            'updated_at' => $row['updated_at'] ?? now(),
            'deleted_at' => $row['deleted_at'] ?? null,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('price_quotes');
    }
};
