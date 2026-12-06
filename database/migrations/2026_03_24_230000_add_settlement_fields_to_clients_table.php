<?php

use App\Models\ClientFile;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('settlement_file_number', 64)->nullable()->after('tax_number');
            $table->string('settlement_legal_entity', 32)->nullable()->after('settlement_file_number');
            $table->string('settlement_ats', 100)->nullable()->after('settlement_legal_entity');
            $table->string('settlement_period', 64)->nullable()->after('settlement_ats');
            $table->string('settlement_work_code', 64)->nullable()->after('settlement_period');
            $table->string('settlement_qm', 64)->nullable()->after('settlement_work_code');
            $table->string('settlement_activity', 255)->nullable()->after('settlement_qm');
            $table->string('settlement_client_phone', 64)->nullable()->after('settlement_activity');
            $table->string('settlement_phone_number', 64)->nullable()->after('settlement_client_phone');
            $table->string('settlement_funder_name', 255)->nullable()->after('settlement_phone_number');
            $table->text('settlement_funder_address')->nullable()->after('settlement_funder_name');
            $table->text('settlement_mailing_address')->nullable()->after('settlement_funder_address');
            $table->string('settlement_declaration_signature', 255)->nullable()->after('settlement_mailing_address');
            $table->string('settlement_card_number', 64)->nullable()->after('settlement_declaration_signature');
        });

        // Backfill from latest client file per client, without overriding already-present client values.
        ClientFile::query()
            ->whereNotNull('client_id')
            ->select('client_id')
            ->distinct()
            ->pluck('client_id')
            ->each(function ($clientId): void {
                $latest = ClientFile::query()
                    ->where('client_id', $clientId)
                    ->latest('created_at')
                    ->latest('id')
                    ->first();

                if (! $latest) {
                    return;
                }

                $client = DB::table('clients')->where('id', $clientId)->first();
                if (! $client) {
                    return;
                }

                $data = [
                    'settlement_file_number' => $latest->file_number,
                    'settlement_legal_entity' => $latest->legal_entity,
                    'settlement_ats' => $latest->ats,
                    'settlement_period' => $latest->period,
                    'settlement_work_code' => $latest->work_code,
                    'settlement_qm' => $latest->qm,
                    'settlement_activity' => $latest->activity,
                    'settlement_client_phone' => $latest->client_phone,
                    'settlement_phone_number' => $latest->phone_number,
                    'settlement_funder_name' => $latest->funder_name,
                    'settlement_funder_address' => $latest->funder_address,
                    'settlement_mailing_address' => $latest->mailing_address,
                    'settlement_declaration_signature' => $latest->declaration_signature,
                    'settlement_card_number' => $latest->card_number,
                ];

                $update = [];
                foreach ($data as $column => $value) {
                    $current = $client->{$column} ?? null;
                    if (($current === null || $current === '') && $value !== null && $value !== '') {
                        $update[$column] = $value;
                    }
                }

                if ($update !== []) {
                    DB::table('clients')->where('id', $clientId)->update($update);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn([
                'settlement_file_number',
                'settlement_legal_entity',
                'settlement_ats',
                'settlement_period',
                'settlement_work_code',
                'settlement_qm',
                'settlement_activity',
                'settlement_client_phone',
                'settlement_phone_number',
                'settlement_funder_name',
                'settlement_funder_address',
                'settlement_mailing_address',
                'settlement_declaration_signature',
                'settlement_card_number',
            ]);
        });
    }
};
