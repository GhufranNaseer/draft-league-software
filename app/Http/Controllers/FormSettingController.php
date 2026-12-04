<?php

namespace App\Http\Controllers;

use App\Models\FormSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FormSettingController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings', [
            'setting' => FormSetting::current(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'expires_at' => ['required', 'date'],
            'message_title' => ['required', 'string', 'max:255'],
            'message_description' => ['required', 'string', 'max:5000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $isActive = $request->boolean('is_active');

        if ($isActive && blank($validated['expires_at'] ?? null)) {
            throw ValidationException::withMessages([
                'expires_at' => 'Expire date and time is required when the form is active.',
            ]);
        }

        if ($isActive && blank($validated['message_title'] ?? null)) {
            throw ValidationException::withMessages([
                'message_title' => 'Message title is required when the form is active.',
            ]);
        }

        if ($isActive && blank($validated['message_description'] ?? null)) {
            throw ValidationException::withMessages([
                'message_description' => 'Message description is required when the form is active.',
            ]);
        }

        FormSetting::current()->update([
            'expires_at' => FormSetting::parseLocalExpiresAt($validated['expires_at'] ?? null),
            'message_title' => $validated['message_title'] ?? null,
            'message_description' => $validated['message_description'] ?? null,
            'is_active' => $isActive,
        ]);

        return redirect()
            ->route('admin.settings')
            ->with('success', 'Form settings updated.');
    }
}
