<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\Finance\Budget;
use App\Models\TrainingCourse;
use App\Models\TrainingNomination;
use App\Models\User;
use App\Services\HR\TrainingService;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** الدورات تظهر لكل مدير له مرؤوسون ليرشّح منهم، والموارد البشرية تضيف الدورات وتعتمد الترشيحات. */
class TrainingController extends Controller
{
    use \App\Http\Controllers\Concerns\BulkApproves;

    private const URL = '/hr/training';

    private const MANAGE = 'hr.training.manage';

    public function index(Request $request): InertiaResponse
    {
        $user = $this->viewer($request);
        $manages = $user->can(self::MANAGE);

        return Inertia::render('HR/Training/Index', [
            'courses' => TrainingCourse::query()
                ->when(! $manages, fn ($q) => $q->where('status', 'open'))
                ->withCount([
                    'nominations as pending_count' => fn ($q) => $q->where('status', 'pending'),
                    'nominations as approved_count' => fn ($q) => $q->where('status', 'approved'),
                ])
                ->latest('starts_on')->latest('id')
                ->paginate($this->perPage($request, 15))
                ->through(fn (TrainingCourse $c) => $this->hideCost($c, $user))
                ->withQueryString(),
            'budgets' => $manages && ! $user->isMoneyBlind() ? $this->budgets() : [],
            'can' => ['manage' => $manages, 'see_cost' => ! $user->isMoneyBlind()],
        ]);
    }

    public function show(Request $request, TrainingCourse $course): InertiaResponse
    {
        $user = $this->viewer($request);
        $manages = $user->can(self::MANAGE);
        abort_if(! $manages && $course->status !== 'open', 404);

        $nominations = $course->nominations()->with(['user:id,name,email,phone,employee_code,manager_id,department_id','user.department:id,name', 'nominator:id,name', 'expense:id,status'])
            ->when(! $manages, fn ($q) => $q->where(fn ($w) => $w->where('user_id', $user->id)
                ->orWhere('nominated_by', $user->id)->orWhereHas('user', fn ($u) => $u->where('manager_id', $user->id))))
            ->latest('id')->get();
        $active = $course->nominations()->whereIn('status', ['pending', 'approved'])->pluck('user_id');

        return Inertia::render('HR/Training/Show', [
            'course' => $this->hideCost($course, $user),
            'nominations' => $nominations->map(fn (TrainingNomination $n) => [
                'id' => $n->id,
                'employee' => $n->user?->name,
                'employee_code' => $n->user?->employee_code,
                'email' => $n->user?->email,
                'phone' => $n->user?->phone,
                'department' => $n->user?->department?->name,
                'nominated_by' => $n->nominator?->name,
                'status' => $n->status,
                'rejection_reason' => $n->rejection_reason,
                'expense_status' => $n->expense?->status_label,
                'can_decide' => $manages && ! $user->isBarredFromOwnRequest($n->user_id),
                'can_withdraw' => $n->status === 'pending' && (int) $n->nominated_by === (int) $user->id,
            ]),
            'employees' => $course->status === 'open' ? $this->targets($user)->whereNotIn('id', $active)->orderBy('name')->get(['id', 'name', 'employee_code']) : [],
            'can' => ['manage' => $manages, 'see_cost' => ! $user->isMoneyBlind()],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $course = TrainingCourse::create($this->validated($request));
        if ($course->status === 'open') {
            User::query()->where('tenant_id', $request->user()->tenant_id)->where('status', 'active')
                ->whereIn('id', User::query()->whereNotNull('manager_id')->select('manager_id'))->get()
                ->each(fn (User $manager) => $this->notify($manager, 'دورة تدريبية جديدة', "رشّح من فريقك لدورة «{$course->title}»", $course));
        }

        return back()->with('success', 'تم إضافة الدورة');
    }

    public function update(Request $request, TrainingCourse $course): RedirectResponse
    {
        $course->update($this->validated($request));

        return back()->with('success', 'تم تحديث الدورة');
    }

    public function destroy(TrainingCourse $course): RedirectResponse
    {
        if ($course->nominations()->where('status', 'approved')->exists()) {
            return back()->with('error', 'على الدورة ترشيحات معتمدة. ألغِها أولاً أو أغلق الدورة');
        }
        $course->delete();

        return redirect(self::URL)->with('success', 'تم حذف الدورة');
    }

    public function nominate(Request $request, TrainingCourse $course): RedirectResponse
    {
        $user = $this->viewer($request);
        if ($course->status !== 'open') {
            return back()->with('error', 'الدورة مغلقة');
        }
        $data = $request->validateForm([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', Rule::in($this->targets($user)->pluck('id'))],
        ], ['user_ids.required' => 'اختر موظفاً واحداً على الأقل', 'user_ids.*.in' => 'يمكنك ترشيح فريقك فقط']);

        foreach (array_unique($data['user_ids']) as $id) {
            $row = $course->nominations()->firstOrNew(['user_id' => $id]);
            if ($row->exists && $row->status !== 'rejected') {
                continue;
            }
            $row->fill(['nominated_by' => $user->id, 'status' => 'pending', 'decided_by' => null, 'decided_at' => null, 'rejection_reason' => null])->save();
        }
        if (! $user->can(self::MANAGE)) {
            rescue(fn () => NotificationService::notifyUsersWithPermission(self::MANAGE, 'info', 'ترشيح لدورة تدريبية',
                "{$user->name} رشّح من فريقه لدورة «{$course->title}»", self::URL.'/'.$course->id, 'عرض'));
        }

        return back()->with('success', 'تم إرسال الترشيح');
    }

    public function approve(Request $request, TrainingNomination $nomination, TrainingService $training): RedirectResponse
    {
        return $this->decide($request, $nomination, $training->approve(...), 'تم اعتماد الترشيح');
    }

    public function reject(Request $request, TrainingNomination $nomination, TrainingService $training): RedirectResponse
    {
        $reason = $request->validateForm(['rejection_reason' => 'required|string|max:500'])['rejection_reason'];

        return $this->decide($request, $nomination, fn ($n, $actor) => $training->reject($n, $actor, $reason), 'تم رفض الترشيح');
    }

    public function withdraw(Request $request, TrainingNomination $nomination): RedirectResponse
    {
        abort_unless($nomination->status === 'pending' && (int) $nomination->nominated_by === (int) $request->user()->id, 403);
        $nomination->delete();

        return back()->with('success', 'تم سحب الترشيح');
    }

    private function decide(Request $request, TrainingNomination $nomination, callable $action, string $done): RedirectResponse
    {
        $actor = $request->user();
        abort_if($actor->isBarredFromOwnRequest($nomination->user_id), 403, 'لا يمكنك البت في ترشيحك');
        if ($error = $action($nomination, $actor)) {
            return back()->with('error', $error);
        }
        $course = $nomination->course;
        collect([$nomination->user, $nomination->nominator])->filter()->unique('id')->where('id', '!=', $actor->id)
            ->each(fn (User $u) => $this->notify($u, $done, "دورة «{$course?->title}» - {$nomination->user?->name}", $u->id === $nomination->nominated_by ? $course : null));

        return back()->with('success', $done);
    }

    private function viewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user->can('hr.training.view') || $user->can(self::MANAGE) || $user->hasTeam(), 403);

        return $user;
    }

    /** مرؤوسو المدير، وكل الموظفين لمن يدير التدريب. */
    private function targets(User $user)
    {
        return User::query()->where('tenant_id', $user->tenant_id)->where('status', 'active')->where('role', '!=', 'client')
            ->when(! $user->can(self::MANAGE), fn ($q) => $q->where('manager_id', $user->id));
    }

    private function hideCost(TrainingCourse $course, User $user): TrainingCourse
    {
        return $user->isMoneyBlind() ? $course->makeHidden('cost_per_person') : $course;
    }

    private function budgets(): array
    {
        return Budget::query()->where('type', 'training')->where('year', '>=', now()->year)->where('status', 'approved')
            ->orderBy('year')->orderBy('quarter')->get()
            ->map(fn (Budget $b) => [
                'id' => $b->id,
                'label' => ($b->quarter ? "الربع {$b->quarter}" : 'السنة').' '.$b->year,
                'amount' => $b->amount,
                'remaining' => $b->remaining(),
            ])->all();
    }

    private function notify(User $to, string $title, string $message, ?TrainingCourse $course): void
    {
        rescue(fn () => NotificationService::info($to, $title, $message, $course ? self::URL.'/'.$course->id : null, $course ? 'عرض' : null));
    }

    private function validated(Request $request): array
    {
        return $request->validateForm([
            'title' => ['required', 'string', 'max:255'],
            'provider' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'cost_per_person' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'status' => ['required', Rule::in(TrainingCourse::STATUSES)],
        ]);
    }

    public function bulkApprove(Request $request, TrainingService $training): \Illuminate\Http\RedirectResponse
    {
        return $this->bulkApproveEach($request, TrainingNomination::class, fn (TrainingNomination $row) => $this->approve($request, $row, $training));
    }

    public function bulkReject(Request $request, TrainingService $training): \Illuminate\Http\RedirectResponse
    {
        return $this->bulkApproveEach($request, TrainingNomination::class, fn (TrainingNomination $row) => $this->reject($request, $row, $training), done_label: 'تم رفض');
    }
}
