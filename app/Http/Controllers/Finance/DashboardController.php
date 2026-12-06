<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Custody;
use App\Models\Finance\BankAccount;
use App\Models\Finance\CreditNote;
use App\Models\Finance\Expense;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Payment;
use App\Services\CustodyService;
use App\Services\Finance\ReportService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DashboardController extends Controller
{
    public function index(ReportService $reportService, CustodyService $custodyService): InertiaResponse
    {
        // Revenue = recognized revenue from paid invoices only (do not add payments to avoid double-count)
        $totalRevenue = (float) Invoice::where('status', 'paid')->sum('total');
        $totalPaymentsReceived = (float) Payment::where('status', 'completed')->sum('amount');

        $totalExpenses = Expense::whereIn('status', ['paid', 'approved'])->sum('amount');

        $totalInvoices = Invoice::sum('total');
        $paidInvoices = (float) Invoice::where('status', 'paid')->sum('total');
        $pendingInvoices = Invoice::whereIn('status', ['sent', 'draft'])->sum('total');
        $overdueInvoices = Invoice::where('status', 'overdue')->sum('total');

        $pendingPayments = Payment::where('status', 'pending')->sum('amount');

        $totalExpensesPending = Expense::where('status', 'pending')->sum('amount');

        $totalBankBalance = BankAccount::where('status', 'active')->sum('balance');

        $totalCreditNotes = CreditNote::where('status', 'applied')->sum('amount');

        $netProfit = $totalRevenue - $totalExpenses;

        // Recent data (last 10 records)
        $recentInvoices = Invoice::with(['client:id,name'])->orderBy('created_at', 'desc')->limit(5)->get()->map(function ($invoice) {
            return [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'client_name' => $invoice->client_name,
                'total' => (float) $invoice->total,
                'currency' => $invoice->currency,
                'status' => $invoice->status,
                'status_label' => $invoice->status_label,
                'created_at' => $invoice->created_at?->format('Y-m-d') ?? null,
            ];
        });

        $recentPayments = Payment::with(['client:id,name'])->orderBy('created_at', 'desc')->limit(5)->get()->map(function ($payment) {
            return [
                'id' => $payment->id,
                'payment_number' => $payment->payment_number,
                'client_name' => $payment->client_name,
                'amount' => (float) $payment->amount,
                'currency' => $payment->currency,
                'status' => $payment->status,
                'status_label' => $payment->status_label,
                'payment_date' => $payment->payment_date?->format('Y-m-d'),
                'created_at' => $payment->created_at?->format('Y-m-d') ?? null,
            ];
        });

        $recentExpenses = Expense::orderBy('created_at', 'desc')->limit(5)->get()->map(function ($expense) {
            return [
                'id' => $expense->id,
                'expense_number' => $expense->expense_number,
                'category' => $expense->category,
                'description' => $expense->description,
                'amount' => (float) $expense->amount,
                'currency' => $expense->currency,
                'status' => $expense->status,
                'status_label' => $expense->status_label,
                'expense_date' => $expense->expense_date?->format('Y-m-d'),
            ];
        });

        $bankAccounts = BankAccount::where('status', 'active')->orderBy('balance', 'desc')->limit(5)->get()->map(function ($account) {
            return [
                'id' => $account->id,
                'account_name' => $account->account_name,
                'bank_name' => $account->bank_name,
                'balance' => (float) $account->balance,
                'currency' => $account->currency,
            ];
        });

        // Monthly data for charts (last 6 months)
        $monthlyData = [];
        for ($i = 5; $i >= 0; $i--) {
            $monthStart = Carbon::now()->subMonths($i)->startOfMonth();
            $monthEnd = Carbon::now()->subMonths($i)->endOfMonth();
            $monthName = $monthStart->locale('ar')->translatedFormat('F');

            // Monthly revenue from paid invoices only (no double-count with payments)
            $monthRevenue = (float) Invoice::where('status', 'paid')
                ->whereBetween('paid_date', [$monthStart, $monthEnd])
                ->sum('total');

            $monthExpenses = Expense::whereIn('status', ['paid', 'approved'])
                ->whereBetween('expense_date', [$monthStart, $monthEnd])
                ->sum('amount');

            $monthlyData[] = [
                'month' => $monthName,
                'revenue' => (float) $monthRevenue,
                'expenses' => (float) $monthExpenses,
                'profit' => (float) ($monthRevenue - $monthExpenses),
            ];
        }

        // Counts
        $counts = [
            'invoices' => Invoice::count(),
            'payments' => Payment::count(),
            'credit_notes' => CreditNote::count(),
            'expenses' => Expense::count(),
            'bank_accounts' => BankAccount::count(),
        ];

        // Statistics
        $stats = [
            'total_revenue' => $totalRevenue,
            'total_payments_received' => $totalPaymentsReceived,
            'total_expenses' => $totalExpenses,
            'net_profit' => $netProfit,
            'pending_invoices' => $pendingInvoices,
            'overdue_invoices' => $overdueInvoices,
            'total_bank_balance' => $totalBankBalance,
            'pending_payments' => $pendingPayments,
            'pending_expenses' => $totalExpensesPending,
        ];

        // Prepare recent transactions for dashboard
        $recentTransactions = collect($recentInvoices)
            ->merge($recentPayments)
            ->merge($recentExpenses)
            ->sortByDesc('created_at')
            ->take(10)
            ->values();

        // Prepare expense breakdown by category
        $expenseBreakdown = Expense::selectRaw('category, SUM(amount) as total')
            ->whereIn('status', ['paid', 'approved'])
            ->groupBy('category')
            ->get()
            ->map(function ($item) {
                return [
                    'category' => $item->category,
                    'amount' => (float) $item->total,
                ];
            });

        // Recent journal entries (last 5)
        $recentJournalEntries = JournalEntry::with('creator:id,name')
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($entry) {
                return [
                    'id' => $entry->id,
                    'entry_number' => $entry->entry_number,
                    'entry_date' => $entry->entry_date?->format('Y-m-d'),
                    'description' => $entry->description ?? '',
                    'status' => $entry->status,
                    'status_label' => $entry->status_label,
                    'total_debit' => (float) $entry->total_debit,
                    'creator_name' => $entry->creator?->name,
                ];
            })
            ->values()
            ->all();

        // Trial balance summary (top accounts for dashboard); avoid 500 if no fiscal period
        $trialBalanceSummary = [];
        try {
            $trialBalance = $reportService->getTrialBalance();
            $accounts = $trialBalance['accounts'] ?? [];
            $trialBalanceSummary = array_slice(array_map(function ($row) {
                return [
                    'account_code' => $row['account_code'] ?? '',
                    'account_name' => $row['account_name'] ?? '',
                    'account_type' => $row['account_type'] ?? '',
                    'debit_balance' => (float) ($row['debit_balance'] ?? 0),
                    'credit_balance' => (float) ($row['credit_balance'] ?? 0),
                    'net_balance' => (float) ($row['net_balance'] ?? 0),
                ];
            }, $accounts), 0, 15);
        } catch (\Throwable $e) {
            // No fiscal period or empty data — leave empty
        }

        // Custody (employee advances) — only for users who can view custodies; stats from single cached query
        $custodyStats = [];
        $recentCustodies = [];
        if (Gate::allows('finance.custodies.view')) {
            $dashboardUser = Auth::user();
            $custodyStats = $custodyService->getIndexStats($dashboardUser);
            $recentCustodiesQuery = Custody::with('employee:id,name')->latest();
            if ($dashboardUser && ! ($dashboardUser->isSuperAdminOrAdmin() || $dashboardUser->hasPermission('finance.custodies.approve'))) {
                $recentCustodiesQuery->where(function ($q) use ($dashboardUser) {
                    $q->where('employee_id', $dashboardUser->id)
                        ->orWhere('created_by', $dashboardUser->id);
                });
            }
            $recentCustodies = $recentCustodiesQuery
                ->limit(5)
                ->get()
                ->map(function ($c) {
                    return [
                        'id' => $c->id,
                        'code' => $c->code,
                        'amount' => (float) $c->amount,
                        'remaining_amount' => (float) $c->remaining_amount,
                        'total_expenses' => (float) $c->total_expenses,
                        'employee_name' => $c->employee?->name,
                        'status' => $c->status,
                        'status_label' => $c->status_label,
                        'created_at' => $c->created_at?->format('Y-m-d') ?? null,
                    ];
                });
        }

        return Inertia::render('Finance/Dashboard', [
            'stats' => $stats,
            'counts' => $counts,
            'recentInvoices' => $recentInvoices,
            'recentPayments' => $recentPayments,
            'recentExpenses' => $recentExpenses,
            'bankAccounts' => $bankAccounts,
            'monthlyData' => $monthlyData,
            'recentTransactions' => $recentTransactions,
            'expenseBreakdown' => $expenseBreakdown,
            'recentJournalEntries' => $recentJournalEntries,
            'trialBalanceSummary' => $trialBalanceSummary,
            'custodyStats' => $custodyStats,
            'recentCustodies' => $recentCustodies,
        ]);
    }
}
