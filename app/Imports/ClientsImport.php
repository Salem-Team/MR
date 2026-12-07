<?php

namespace App\Imports;

use App\Models\Client;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\SkipsOnFailure;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Validators\Failure;

class ClientsImport implements SkipsOnFailure, ToCollection, WithHeadingRow, WithValidation
{
    private array $errors = [];

    private int $importedCount = 0;

    public function collection(Collection $rows)
    {
        foreach ($rows as $index => $row) {
            try {
                // Check if client exists by email or phone
                // where('email', null) تتحول إلى whereNull وتطابق عميلاً آخر
                $existingClient = Client::where('phone', $row['phone'])
                    ->when($row['email'] ?? null, fn ($q, $email) => $q->orWhere('email', $email))
                    ->first();

                if ($existingClient) {
                    // Update existing client
                    // الأعمدة الفارغة لا تمسح بيانات التواصل الحالية
                    $existingClient->update(array_filter($row->only(['whatsapp', 'facebook', 'instagram'])->all()) + [
                        'name' => $row['name'],
                        'company_name' => $row['company_name'] ?? null,
                        'address' => $row['address'] ?? null,
                        'city' => $row['city'] ?? null,
                        'country' => $row['country'] ?? 'مصر',
                        'tax_number' => $row['tax_number'] ?? null,
                        'commercial_registration' => $row['commercial_registration'] ?? null,
                        'industry' => $row['industry'] ?? null,
                        'notes' => $row['notes'] ?? null,
                        'status' => $row['status'] ?? 'active',
                    ]);
                } else {
                    // Create new client
                    Client::create($row->only(['whatsapp', 'facebook', 'instagram'])->all() + [
                        'name' => $row['name'],
                        'email' => $row['email'] ?? null,
                        'phone' => $row['phone'],
                        'company_name' => $row['company_name'] ?? null,
                        'address' => $row['address'] ?? null,
                        'city' => $row['city'] ?? null,
                        'country' => $row['country'] ?? 'مصر',
                        'tax_number' => $row['tax_number'] ?? null,
                        'commercial_registration' => $row['commercial_registration'] ?? null,
                        'industry' => $row['industry'] ?? null,
                        'notes' => $row['notes'] ?? null,
                        'status' => $row['status'] ?? 'active',
                    ]);
                }

                $this->importedCount++;
            } catch (\Exception $e) {
                $this->errors[] = [
                    'row' => $index + 2,
                    'error' => $e->getMessage(),
                    'data' => $row->toArray(),
                ];
            }
        }
    }

    public function prepareForValidation(array $row, $index): array
    {
        if (isset($row['whatsapp'])) {
            $row['whatsapp'] = (string) $row['whatsapp'];
        }
        foreach (['facebook', 'instagram'] as $field) {
            if (! empty($row[$field]) && ! preg_match('#^https?://#i', (string) $row[$field])) {
                $row[$field] = 'https://'.ltrim(trim((string) $row[$field]), '/');
            }
        }

        return $row;
    }

    public function rules(): array
    {
        return Client::contactRules() + [
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'required|string|max:50',
            'company_name' => 'nullable|string|max:255',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'tax_number' => 'nullable|string|max:50',
            'commercial_registration' => 'nullable|string|max:50',
            'industry' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'status' => 'nullable|in:active,inactive',
        ];
    }

    public function onFailure(Failure ...$failures)
    {
        foreach ($failures as $failure) {
            $this->errors[] = [
                'row' => $failure->row(),
                'attribute' => $failure->attribute(),
                'errors' => $failure->errors(),
                'values' => $failure->values(),
            ];
        }
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getImportedCount(): int
    {
        return $this->importedCount;
    }
}
