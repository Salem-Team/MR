<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<string, array{0: string, 1: int|null}> */
    private array $columns = [
        'settlement_file_number' => ['string', 64],
        'settlement_legal_entity' => ['string', 32],
        'settlement_ats' => ['string', 100],
        'settlement_period' => ['string', 64],
        'settlement_work_code' => ['string', 64],
        'settlement_qm' => ['string', 64],
        'settlement_activity' => ['string', 255],
        'settlement_client_phone' => ['string', 64],
        'settlement_phone_number' => ['string', 64],
        'settlement_funder_name' => ['string', 255],
        'settlement_funder_address' => ['text', null],
        'settlement_mailing_address' => ['text', null],
        'settlement_declaration_signature' => ['string', 255],
        'settlement_card_number' => ['string', 64],
    ];

    public function up(): void
    {
        $existing = array_values(array_filter(array_keys($this->columns), fn ($c) => Schema::hasColumn('clients', $c)));

        if ($existing !== []) {
            Schema::table('clients', function (Blueprint $table) use ($existing) {
                $table->dropColumn($existing);
            });
        }
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            foreach ($this->columns as $name => [$type, $length]) {
                if (Schema::hasColumn('clients', $name)) {
                    continue;
                }
                $type === 'text' ? $table->text($name)->nullable() : $table->string($name, $length)->nullable();
            }
        });
    }
};
