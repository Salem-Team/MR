<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\CreditNote;
use App\Models\Finance\Estimate;
use App\Models\Finance\Expense;
use App\Models\Finance\GovernmentInvoice;
use App\Models\Finance\Invoice;
use App\Models\Finance\PettyCash;
use App\Models\Finance\Proposal;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DocumentNumberTest extends TestCase
{
    use RefreshDatabase;

    public static function documents(): array
    {
        $client = ['client_name' => 'x'];

        return [
            'expense' => [Expense::class, 'expense_number', ['description' => 'x', 'category' => 'other', 'amount' => 10, 'status' => 'draft']],
            'invoice' => [Invoice::class, 'invoice_number', $client + ['total' => 10, 'invoice_date' => '2026-01-01']],
            'petty cash' => [PettyCash::class, 'expense_number', ['description' => 'x', 'amount' => 10, 'employee_name' => 'x', 'expense_date' => '2026-01-01']],
            'estimate' => [Estimate::class, 'estimate_number', $client + ['estimate_date' => '2026-01-01']],
            'proposal' => [Proposal::class, 'proposal_number', $client + ['proposal_date' => '2026-01-01']],
            'credit note' => [CreditNote::class, 'credit_note_number', $client + ['amount' => 10, 'issue_date' => '2026-01-01']],
            'government invoice' => [GovernmentInvoice::class, 'invoice_number', ['government_entity' => 'x', 'invoice_date' => '2026-01-01']],
        ];
    }

    #[DataProvider('documents')]
    public function test_a_deleted_number_is_not_reused(string $model, string $column, array $data): void
    {
        $this->actingAs(User::factory()->create());
        $new = fn () => $model::create($data);

        $new();
        $new()->delete();

        $this->assertStringEndsWith('-0003', $new()->{$column});
    }

    public function test_a_deleted_ticket_number_is_not_reused(): void
    {
        $user = User::factory()->create();
        $new = fn () => Ticket::create(['ticket_number' => Ticket::generateTicketNumber(), 'subject' => 'x', 'description' => 'x', 'requester_id' => $user->id]);

        $new();
        $new()->delete();

        $this->assertStringEndsWith('0003', $new()->ticket_number);
    }
}
