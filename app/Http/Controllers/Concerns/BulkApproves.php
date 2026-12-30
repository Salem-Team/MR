<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * اعتماد (أو رفض) جماعي: يستدعي الدالة الفردية نفسها لكل طلب، وفشل طلب لا يوقف الباقي.
 * تنبيه: middleware المسار الفردي لا يعمل هنا، فأي صلاحية لا تفحصها الدالة نفسها تُفحص في $approve.
 */
trait BulkApproves
{
    /**
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     * @param  callable  $approve  يستقبل الطلب ويعيد رد دالة الاعتماد الفردية
     * @param  callable|null  $groupOf  طلبات لها نفس المفتاح تُعتمد مرة واحدة (أقساط الطلب الواحد)
     */
    private function bulkApproveEach(Request $request, string $model, callable $approve, ?callable $groupOf = null, string $key = 'ids', string $done_label = 'تمت الموافقة على'): RedirectResponse
    {
        $ids = $request->validate([$key => 'required|array|max:200', "$key.*" => 'integer'])[$key];
        $done = 0;
        $failures = [];
        $groups = [];

        foreach (array_unique($ids) as $id) {
            session()->forget(['success', 'error', 'errors']);
            $item = (new $model)->resolveRouteBinding($id);
            $group = $item && $groupOf ? $groupOf($item) : null;

            if ($group !== null && array_key_exists($group, $groups)) {
                $error = $groups[$group];
            } else {
                $error = $item ? $this->approvalError(fn () => $approve($item)) : 'الطلب غير موجود';
                if ($group !== null) {
                    $groups[$group] = $error;
                }
            }

            if ($error === null) {
                $done++;
            } else {
                $failures[] = "#{$id} {$item?->user?->name}: {$error}";
            }
        }

        session()->forget(['success', 'error', 'errors']);
        $message = "{$done_label} {$done}";
        if ($failures) {
            $message .= '، وتعذر '.count($failures).' — '.implode('، ', $failures);
        }

        return back()->with($done ? 'success' : 'error', $message);
    }

    /** null عند النجاح، وإلا سبب التعذر. */
    private function approvalError(callable $approve): ?string
    {
        try {
            $response = DB::transaction($approve);
        } catch (ValidationException $e) {
            return $e->validator->errors()->first();
        } catch (AuthorizationException) {
            return 'غير مصرح';
        } catch (HttpExceptionInterface $e) {
            return $e->getMessage() === '' || $e->getStatusCode() === 403 && $e->getMessage() === 'This action is unauthorized.' ? 'غير مصرح' : $e->getMessage();
        } catch (\Throwable $e) {
            report($e);

            return 'خطأ غير متوقع';
        }

        if ($response instanceof JsonResponse) {
            return $response->isSuccessful() ? null : (string) ($response->getData(true)['error'] ?? 'تعذر الاعتماد');
        }

        return session('error') ?? session('errors')?->first();
    }
}
