<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\SupplyOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** طابور المالية: عملاء مرحلة العرض وأوامر التوريد (بدء الشراء / تم الاستلام). بدون أي أرقام مالية. */
class WorkflowQueueController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $assignments = ClientAssignment::query()->where('stage', 'offer')->whereNull('completed_at')
            ->when(! $user->isSuperAdminOrAdmin(), fn ($q) => $q->where('user_id', $user->id))
            ->with(['client.materials:id,client_id,name,unit,quantity,availability,supply_order_id', 'client.supplyOrders:id,client_id,number,status'])
            ->orderBy('assigned_at')->get()->filter(fn ($a) => $a->client);

        $officers = ClientAssignment::query()->whereIn('client_id', $assignments->pluck('client_id'))->where('stage', 'materials')
            ->whereNotNull('user_id')->with('user:id,name')->orderBy('id')->get()->keyBy('client_id');

        $orders = SupplyOrder::query()->whereIn('status', ['requested', 'ordered'])->with('client:id,name')->oldest('id')->get()
            ->map(fn (SupplyOrder $o) => ['id' => $o->id, 'number' => $o->number, 'status' => $o->status, 'client' => $o->client?->name]);

        return Inertia::render('Finance/WorkflowQueue', [
            'clients' => $assignments->map(fn ($a) => [
                'id' => $a->client_id, 'name' => $a->client->name, 'received_at' => $a->assigned_at?->toDateString(),
                'officer' => $officers[$a->client_id]->user?->name ?? null,
                'materials' => $a->client->materials->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'unit' => $m->unit, 'quantity' => (float) $m->quantity, 'availability' => $m->availability])->values(),
                'supply_orders' => $a->client->supplyOrders->map(fn ($o) => ['id' => $o->id, 'number' => $o->number, 'status' => $o->status])->values(),
            ])->values(),
            'orders' => $orders,
        ]);
    }

    public function order(Request $request, SupplyOrder $order)
    {
        return $this->move($request, $order, 'requested', 'ordered', 'بدء شراء');
    }

    public function receive(Request $request, SupplyOrder $order)
    {
        return $this->move($request, $order, 'ordered', 'received', 'استلام');
    }

    private function move(Request $request, SupplyOrder $order, string $from, string $to, string $label)
    {
        DB::transaction(function () use ($request, $order, $from, $to, $label) {
            $locked = SupplyOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail(); // النطاق يمنع التسرب بين المستأجرين
            if ($locked->status !== $from) {
                throw ValidationException::withMessages(['status' => 'لا يمكن تغيير حالة الأمر']);
            }
            $locked->update(['status' => $to, 'received_at' => $to === 'received' ? now() : null]);
            ClientActivity::log($locked->client_id, $request->user()->id, 'supply_order_'.$to, "{$label} أمر التوريد {$locked->number}");
        });

        return back();
    }
}
