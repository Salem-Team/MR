<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\ClientWorkflowService;
use App\Services\Finance\BankAccountChoice;
use App\Services\Inventory\SupplyOrderReceiving;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** طابور المالية: عملاء مرحلة العرض وأوامر التوريد (بدون أرقام)، ورسوم المعاينة لمن يؤكد استلامها فقط. */
class WorkflowQueueController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $assignments = ClientAssignment::query()->whereIn('stage', ['boq_pricing', 'offer'])->whereNull('completed_at')
            ->when(! $user->isSuperAdminOrAdmin(), fn ($q) => $q->heldBy($user))
            ->with(['client.materials:id,client_id,name,unit,quantity,availability,supply_order_id', 'client.supplyOrders:id,client_id,number,status'])
            ->orderBy('assigned_at')->get()->filter(fn ($a) => $a->client);

        $officers = ClientAssignment::query()->whereIn('client_id', $assignments->pluck('client_id'))->where('stage', 'materials')
            ->whereNotNull('user_id')->with('user:id,name')->orderBy('id')->get()->keyBy('client_id');

        $orders = SupplyOrder::query()->whereIn('status', ['requested', 'ordered'])->with(['client:id,name,phone', 'materials'])->oldest('id')->get()
            ->map(fn (SupplyOrder $o) => ['id' => $o->id, 'number' => $o->number, 'status' => $o->status, 'client' => $o->client?->name, 'code' => $o->client?->id, 'phone' => $o->client?->phone,
                'supplier_id' => $o->supplier_id, 'materials' => $o->materials->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'unit' => $m->unit, 'qty' => $m->orderQty()])->values()]);

        $fees = app(ClientWorkflowService::class)->mayConfirmVisitFee($user)
            ? ClientAssignment::query()->where(fn ($q) => $q
                ->where(fn ($v) => $v->where('stage', 'visit')->whereNotNull('meta->fee_amount')->whereNull('meta->fee_confirmed_at'))
                ->orWhere(fn ($p) => $p->where('stage', 'price3d')->whereNotNull('meta->reopened_at')->whereNull('meta->paid_at')))
                ->with('client:id,name,phone')->orderBy('id')->get()->filter(fn ($a) => $a->client)
            : collect();
        $holders = User::query()->withoutGlobalScope('tenant')->whereIn('id', $fees->map(fn ($a) => $a->meta['fee_holder'] ?? null)->filter())->pluck('name', 'id');

        return Inertia::render('Finance/WorkflowQueue', [
            'stageAmounts' => app(ClientWorkflowService::class)->mayConfirmVisitFee($user)
                ? app(ClientWorkflowService::class)->pendingStageAmounts((int) $user->tenant_id)->map(fn (array $p) => [
                    'id' => $p['row']->id, 'field' => $p['field'], 'code' => $p['row']->client_id, 'client' => $p['row']->client->name, 'phone' => $p['row']->client->phone,
                    'amount' => $p['amount'], 'label' => $p['label'], 'reopened' => false, 'engineer' => $p['row']->user?->name,
                ])->all() : [],
            'visitFees' => $fees->map(fn ($a) => [
                'id' => $a->id, 'code' => $a->client_id, 'client' => $a->client->name, 'phone' => $a->client->phone, 'amount' => (float) $a->meta[$a->stage === 'price3d' ? 'price_amount' : 'fee_amount'],
                'label' => $a->stage === 'price3d' ? 'عرض سعر 3D' : 'رسوم معاينة', 'reopened' => ! empty($a->meta['reopened_at']),
                'engineer' => $holders[$a->meta['fee_holder'] ?? null] ?? null,
            ])->values(),
            'clients' => $assignments->map(fn ($a) => [
                'id' => $a->client_id, 'name' => $a->client->name, 'stage' => \App\Models\WorkflowStage::allFor($a->tenant_id)[$a->stage]['name'] ?? null, 'phone' => $a->client->phone, 'received_at' => $a->assigned_at?->toDateString(),
                'officer' => $officers[$a->client_id]->user?->name ?? null,
                'cost_type' => ClientWorkflowService::COST_TYPES[app(ClientWorkflowService::class)->meetingMeta($a->client)['cost_type'] ?? ''] ?? null,
                'materials' => $a->client->materials->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'unit' => $m->unit, 'quantity' => (float) $m->quantity, 'availability' => $m->availability])->values(),
                'supply_orders' => $a->client->supplyOrders->map(fn ($o) => ['id' => $o->id, 'number' => $o->number, 'status' => $o->status])->values(),
            ])->values(),
            'orders' => $orders,
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'canCost' => ! $user->isMoneyBlind(),
        ]);
    }

    public function confirmVisitFee(Request $request, ClientAssignment $assignment, ClientWorkflowService $workflow)
    {
        $data = $request->validate(['amount' => ['required', 'numeric']] + BankAccountChoice::collectRules($request->string('payment_method')->toString()));
        $workflow->confirmVisitFee($assignment, (float) $data['amount'], $request->user(), $data);

        return back()->with('success', 'تم تأكيد استلام المبلغ');
    }

    public function confirmStageAmount(Request $request, ClientAssignment $assignment, string $field, ClientWorkflowService $workflow)
    {
        $data = $request->validate(['amount' => ['required', 'numeric']] + BankAccountChoice::collectRules($request->string('payment_method')->toString()));
        $workflow->confirmStageAmount($assignment, $field, (float) $data['amount'], $request->user(), $data);

        return back()->with('success', 'تم تأكيد استلام المبلغ');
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
            if ($to === 'received') {
                SupplyOrderReceiving::applyForm($locked, $request);
            }
            $locked->update(['status' => $to, 'received_at' => $to === 'received' ? now() : null]);
            ClientActivity::log($locked->client_id, $request->user()->id, 'supply_order_'.$to, "{$label} أمر التوريد {$locked->number}");
        });

        return back();
    }
}
