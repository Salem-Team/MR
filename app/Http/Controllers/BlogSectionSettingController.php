<?php

namespace App\Http\Controllers;

use App\Models\BlogSectionSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BlogSectionSettingController extends Controller
{
    public function edit(): Response
    {
        $this->authorize('site.blog_settings.edit');

        $setting = BlogSectionSetting::instance();

        return Inertia::render('BlogSettings/Index', [
            'setting' => $setting,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorize('site.blog_settings.edit');

        $validated = $request->validate([
            'is_visible'          => ['required', 'boolean'],
            'section_label'       => ['required', 'string', 'max:120'],
            'section_description' => ['nullable', 'string', 'max:500'],
        ], [
            'section_label.required' => 'عنوان القسم مطلوب.',
            'section_label.max'      => 'عنوان القسم يجب ألا يتجاوز 120 حرفاً.',
        ]);

        $setting = BlogSectionSetting::instance();
        $setting->update($validated);

        $name = $validated['section_label'];

        return back()->with('success', 'تم حفظ إعدادات قسم «' . $name . '».');
    }
}
