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
                $existingClient = Client::where('email', $row['email'])
                    ->orWhere('phone', $row['phone'])
                    ->first();

                if ($existingClient) {
                    // Update existing client
                    $existingClient->update([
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
                    Client::create([
                        'name' => $row['name'],
                        'email' => $row['email'],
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

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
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
