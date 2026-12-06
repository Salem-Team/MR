<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Cache;

class CrmDashboardController extends Controller
{
    private function dashboardTtl(): int
    {
        return (int) config('cache.ttl.dashboard', 60);
    }

    /**
     * Cache with tags when using Redis (enables invalidation by tag: Cache::tags(['crm'])->flush()).
     */
    private function rememberDashboard(string $key, int $ttl, callable $callback): array
    {
        if (config('cache.default') === 'redis') {
            return Cache::tags(['crm', 'dashboard'])->remember($key, $ttl, $callback);
        }

        return Cache::remember($key, $ttl, $callback);
    }

    /**
     * Get CRM Dashboard main data
     */
    public function index()
    {
        $this->authorize('finance.dashboard.view');
        $ttl = $this->dashboardTtl();
        $payload = $this->rememberDashboard('api.crm.dashboard', $ttl, function () {
            return [
                'success' => true,
                'data' => [
                    'message' => 'CRM Dashboard API is working',
                    'timestamp' => now()->toIso8601String(),
                ],
            ];
        });

        return response()->json($payload);
    }

    /**
     * Get CRM Statistics
     */
    public function statistics()
    {
        $ttl = $this->dashboardTtl();
        $payload = $this->rememberDashboard('api.crm.statistics', $ttl, function () {
            // Example statistics - replace with actual database queries
            return [
                'success' => true,
                'data' => [
                    'total_profit' => [
                        'value' => '1.28k',
                        'change' => '-12.2%',
                    ],
                    'total_sales' => [
                        'value' => '$4,673',
                        'change' => '+25.2%',
                    ],
                    'revenue_growth' => [
                        'value' => '$48,2k',
                        'change' => '+22.5%',
                    ],
                ],
            ];
        });

        return response()->json(['success' => true, 'data' => $payload['data']]);
    }

    /**
     * Get Recent Transactions
     */
    public function recentTransactions()
    {
        $this->authorize('finance.dashboard.view');
        $ttl = $this->dashboardTtl();
        $payload = $this->rememberDashboard('api.crm.recent-transactions', $ttl, function () {
            // Example transactions - replace with actual database queries
            return [
                'success' => true,
                'data' => [
                    [
                        'id' => 1,
                        'transaction' => 'Wallet',
                        'type' => 'Starbucks',
                        'amount' => '+$74',
                        'payment_method' => 'Visa',
                        'status' => 'completed',
                    ],
                    [
                        'id' => 2,
                        'transaction' => 'Bank Transfer',
                        'type' => 'Add Money',
                        'amount' => '+$480',
                        'payment_method' => 'Paypal',
                        'status' => 'completed',
                    ],
                ],
            ];
        });

        return response()->json(['success' => true, 'data' => $payload['data']]);
    }

    /**
     * Get Activity Timeline
     */
    public function activityTimeline()
    {
        $this->authorize('finance.dashboard.view');
        $ttl = $this->dashboardTtl();
        $payload = $this->rememberDashboard('api.crm.activity-timeline', $ttl, function () {
            // Example timeline - replace with actual database queries
            return [
                'success' => true,
                'data' => [
                    [
                        'id' => 1,
                        'title' => '8 Invoices have been paid',
                        'subtitle' => 'Invoices have been paid to the company',
                        'time' => '12 min ago',
                    ],
                    [
                        'id' => 2,
                        'title' => 'Create a new project for client',
                        'subtitle' => 'Invoices have been paid to the company',
                        'time' => '45 min ago',
                    ],
                ],
            ];
        });

        return response()->json(['success' => true, 'data' => $payload['data']]);
    }
}
