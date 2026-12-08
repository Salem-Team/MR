<?php

namespace App\Http\Controllers;

use App\Models\LandingContact;
use App\Services\WebsiteLeadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class LandingContactController extends Controller
{
    public function index(Request $request): InertiaResponse|RedirectResponse
    {
        $emptyPaginator = ['data' => [], 'current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 0];

        try {
            if (! auth()->check()) {
                return redirect()->route('login');
            }
            if (! \Illuminate\Support\Facades\Gate::has('landing.contacts.view')) {
                return Inertia::render('LandingContacts/Index', ['contacts' => $emptyPaginator]);
            }
            $this->authorize('landing.contacts.view');
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            if (! auth()->check()) {
                return redirect()->route('login');
            }
            \Illuminate\Support\Facades\Log::debug('Landing contacts index check failed', ['error' => $e->getMessage()]);

            return Inertia::render('LandingContacts/Index', ['contacts' => $emptyPaginator]);
        }

        try {
            if (! Schema::hasTable('landing_contacts')) {
                return Inertia::render('LandingContacts/Index', ['contacts' => $emptyPaginator]);
            }

            $contacts = LandingContact::orderByDesc('created_at')->paginate(20);

            return Inertia::render('LandingContacts/Index', ['contacts' => $contacts]);
        } catch (\Throwable $e) {
            return Inertia::render('LandingContacts/Index', ['contacts' => $emptyPaginator]);
        }
    }

    public function show(LandingContact $contact): InertiaResponse
    {
        $this->authorize('landing.contacts.view');

        return Inertia::render('LandingContacts/Show', [
            'contact' => $contact->only(['id', 'name', 'email', 'phone', 'message', 'created_at']),
        ]);
    }

    public function edit(LandingContact $contact): InertiaResponse
    {
        $this->authorize('landing.contacts.edit');

        return Inertia::render('LandingContacts/Edit', [
            'contact' => $contact->only(['id', 'name', 'email', 'phone', 'message', 'created_at']),
        ]);
    }

    public function update(Request $request, LandingContact $contact): RedirectResponse
    {
        $this->authorize('landing.contacts.edit');

        $validated = $request->validateForm([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'message' => ['required', 'string', 'max:2000'],
        ], [
            'name.required' => 'الاسم مطلوب.',
            'email.email' => 'أدخل بريداً إلكترونياً صحيحاً.',
            'message.required' => 'الرسالة مطلوبة.',
        ]);

        $contact->update($validated);

        return redirect()
            ->route('landing.contacts.index')
            ->with('success', 'تم تحديث الرسالة بنجاح.');
    }

    public function destroy(LandingContact $contact): RedirectResponse
    {
        $this->authorize('landing.contacts.delete');

        $contact->delete();

        return redirect()
            ->route('landing.contacts.index')
            ->with('success', 'تم حذف الرسالة بنجاح.');
    }

    public function store(Request $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $validated = $request->validateForm([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'message' => ['required', 'string', 'max:2000'],
        ], [
            'name.required' => 'الاسم مطلوب.',
            'phone.required' => 'رقم الموبايل مطلوب.',
            'message.required' => 'الرسالة مطلوبة.',
        ]);

        LandingContact::create([
            'name' => $validated['name'],
            'email' => null,
            'phone' => $validated['phone'],
            'message' => $validated['message'],
        ]);

        WebsiteLeadService::capture($validated['name'], $validated['phone'], $validated['message']);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'تم استلام رسالتك بنجاح. سنتواصل معك في أقرب وقت.']);
        }

        return back()->with('success', 'تم استلام رسالتك بنجاح. سنتواصل معك في أقرب وقت.');
    }
}
