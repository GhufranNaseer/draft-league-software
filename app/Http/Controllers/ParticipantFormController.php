<?php

namespace App\Http\Controllers;

use App\Models\FormSetting;
use App\Models\League;
use App\Models\Participant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ParticipantFormController extends Controller
{
    /**
     * Show public registration form
     */
    public function index()
    {
        $leagues = collect([
            (object) ['slug' => 'male', 'name' => 'KTPL (Mens League)'],
            (object) ['slug' => 'female', 'name' => 'WTPL (Women League)'],
        ]);

        if (Schema::hasTable('leagues')) {
            $configuredLeagues = League::query()->active()->get();

            if ($configuredLeagues->isNotEmpty()) {
                $leagues = $configuredLeagues;
            }
        }

        return view('participant_form', [
            'leagues' => $leagues,
            'formSetting' => Schema::hasTable('form_settings')
                ? FormSetting::current()
                : new FormSetting(['is_active' => false]),
        ]);
    }

    /**
     * Handle form submission
     */
    public function submit(Request $request)
    {
        if (Schema::hasTable('form_settings')) {
            $formSetting = FormSetting::current();

            if ($formSetting->isRegistrationClosed()) {
                return response()->json([
                    'success' => false,
                    'registration_closed' => true,
                    'message' => $formSetting->message_description ?: 'Registration is closed.',
                ], 403);
            }
        }

        try {
            $validated = $request->validate([
                'first_name' => 'required|string|max:255',
                'last_name' => 'required|string|max:255',
                'nick_name' => 'required|string|max:255',
                'passport_picture' => 'required|image|mimes:jpeg,png,jpg|max:2048',
                'id_picture' => 'required|image|mimes:jpeg,png,jpg|max:2048',
                'skill_categories' => 'sometimes|array',
                'player_category' => 'nullable|string|in:Batsman,Bowler,All-Rounder,Wicketkeeper',
                'player_style' => 'nullable|string|max:255',
                'previous_edition' => 'nullable|string|max:255',
                'other_edition_details' => 'nullable|string|max:255',
                'performance' => 'nullable|string',
                'city' => 'required|string|max:255',
                'address' => 'required|string',
                'medical_info' => 'nullable|string',
                'mobile' => ['required', 'string', 'regex:/^(\+92\s?3\d{2}\s?\d{7}|03\d{9}|923\d{9})$/'],
                'emergency_contact' => ['required', 'string', 'regex:/^(\+92\s?3\d{2}\s?\d{7}|03\d{9}|923\d{9})$/'],
                'email' => 'required|email|unique:participants,email',
                'dob' => 'required|date',
                'nationality' => 'required|string|max:255|not_in:India,Israel',
                'league_type' => ['required', 'string', Rule::exists('leagues', 'slug')->where(fn ($query) => $query->where('is_active', true))],
                'identity' => ['required', 'string', 'regex:/^(\d{5}-\d{7}-\d{1}|\d{13}|[a-zA-Z0-9]{9,14})$/'],
                'kit_size' => 'required|in:small,medium,large,xl,xxl',
                'shirt_number' => 'required|string|max:10',
                // airline & hotel/flight fields required unless nationality is Pakistan
                'airline' => 'required_unless:nationality,Pakistan|nullable|string|max:255',
                'arrival_date' => 'nullable|date',
                'arrival_time' => 'nullable|date_format:H:i',
                'hotel_name' => 'required_unless:nationality,Pakistan|nullable|string|max:255',
                // 'hotel_reservation' => 'required_unless:nationality,Pakistan|file|mimes:pdf|max:5120',
                // 'flight_reservation' => 'required_unless:nationality,Pakistan|file|mimes:pdf|max:5120',
                'checkin' => 'required_unless:nationality,Pakistan|nullable|date',
                'checkout' => 'required_unless:nationality,Pakistan|nullable|date',
            ], [
                'mobile.regex' => 'The mobile number format must be +92 XXX XXXXXXX.',
                'emergency_contact.regex' => 'The emergency contact number format must be +92 XXX XXXXXXX.',
                'email.unique' => 'This email address is already registered.',
                'identity.regex' => 'The CNIC must be in 13-digit format: XXXXX-XXXXXXX-X.',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }

        $duplicateErrors = [];

        $normalizedEmail = strtolower(trim((string) $validated['email']));
        if (Participant::query()->whereRaw('LOWER(TRIM(email)) = ?', [$normalizedEmail])->exists()) {
            $duplicateErrors['email'][] = 'This email address is already registered.';
        }

        $normalizedIdentity = $this->normalizeIdentity((string) $validated['identity']);
        if ($normalizedIdentity !== '') {
            $hasDuplicateIdentity = Participant::query()
                ->whereNotNull('identity')
                ->where('identity', '!=', '')
                ->pluck('identity')
                ->contains(fn ($existing) => $this->normalizeIdentity((string) $existing) === $normalizedIdentity);

            if ($hasDuplicateIdentity) {
                $duplicateErrors['identity'][] = 'This CNIC / Identity number is already registered.';
            }
        }

        $normalizedMobile = $this->normalizeMobile((string) $validated['mobile']);
        if ($normalizedMobile !== '') {
            $hasDuplicateMobile = Participant::query()
                ->whereNotNull('mobile')
                ->where('mobile', '!=', '')
                ->pluck('mobile')
                ->contains(fn ($existing) => $this->normalizeMobile((string) $existing) === $normalizedMobile);

            if ($hasDuplicateMobile) {
                $duplicateErrors['mobile'][] = 'This mobile number is already registered.';
            }
        }

        if (! empty($duplicateErrors)) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $duplicateErrors,
            ], 422);
        }

        // Resolve skill_categories from player_category & player_style if submitted
        if ($request->filled('player_category') && $request->filled('player_style')) {
            $validated['skill_categories'] = [
                $request->input('player_category'),
                $request->input('player_style'),
            ];
        } elseif (! $request->has('skill_categories') && $request->filled('player_category')) {
            $validated['skill_categories'] = [$request->input('player_category')];
        }

        // Resolve previous edition into performance string
        if ($request->filled('previous_edition')) {
            $edition = $request->input('previous_edition');
            if ($edition === 'Other' && $request->filled('other_edition_details')) {
                $edition = 'Other ('.$request->input('other_edition_details').')';
            }
            $perfDetails = $request->input('performance');
            $validated['performance'] = $edition.($perfDetails ? ' - '.$perfDetails : '');
        }

        try {
            // Handle passport picture upload
            if ($request->hasFile('passport_picture')) {
                $file = $request->file('passport_picture');
                $filename = time().'_passport_'.uniqid().'.'.$file->getClientOriginalExtension();
                $path = $file->storeAs('passports', $filename, 'public');
                $validated['passport_picture'] = $path;
            }

            // Handle ID picture upload
            if ($request->hasFile('id_picture')) {
                $file = $request->file('id_picture');
                $filename = time().'_id_'.uniqid().'.'.$file->getClientOriginalExtension();
                $path = $file->storeAs('ids', $filename, 'public');
                $validated['id_picture'] = $path;
            }

            // Handle hotel reservation upload
            if ($request->hasFile('hotel_reservation')) {
                $file = $request->file('hotel_reservation');
                $filename = time().'_hotel_'.uniqid().'.'.$file->getClientOriginalExtension();
                $path = $file->storeAs('documents/hotel', $filename, 'public');
                $validated['hotel_reservation'] = $path;
            }

            // Handle flight reservation upload
            if ($request->hasFile('flight_reservation')) {
                $file = $request->file('flight_reservation');
                $filename = time().'_flight_'.uniqid().'.'.$file->getClientOriginalExtension();
                $path = $file->storeAs('documents/flight', $filename, 'public');
                $validated['flight_reservation'] = $path;
            }

            // Set status to pending
            $validated['status'] = 'pending';

            // Create participant
            $participant = Participant::create($validated);

            // Send confirmation email
            try {
                Mail::raw(
                    "Hello {$participant->full_name},\n\n".
                    "Your registration has been submitted successfully.\n".
                    "Status: Pending Admin Approval\n\n".
                    "We will review your submission and send you a confirmation email soon.\n\n".
                    "Best regards,\n".
                    'Participant Management Team',
                    function ($message) use ($participant) {
                        $message->to($participant->email)
                            ->subject('Registration Confirmation - Participant Management System');
                    }
                );
            } catch (\Exception $e) {
                // Log email error but don't fail the request
                \Log::error('Email sending failed: '.$e->getMessage());
            }

            return response()->json([
                'success' => true,
                'message' => 'Registration submitted successfully! Check your email for confirmation.',
                'participant_id' => $participant->id,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error submitting form: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get submission status (for tracking)
     */
    public function getStatus($id)
    {
        $participant = Participant::find($id);

        if (! $participant) {
            return response()->json(['error' => 'Participant not found'], 404);
        }

        return response()->json([
            'id' => $participant->id,
            'full_name' => $participant->full_name,
            'email' => $participant->email,
            'status' => $participant->status,
            'created_at' => $participant->created_at->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Normalize CNIC/Passport identifier for format-agnostic duplicate comparison.
     */
    private function normalizeIdentity(string $value): string
    {
        return preg_replace('/[\s\-]+/', '', strtoupper(trim($value))) ?? '';
    }

    /**
     * Normalize phone numbers (e.g. +92 300 1234567, 923001234567, 03001234567) for duplicate comparison.
     */
    private function normalizeMobile(string $value): string
    {
        $digits = preg_replace('/\D+/', '', trim($value)) ?? '';

        if (str_starts_with($digits, '92') && strlen($digits) === 12) {
            return '0'.substr($digits, 2);
        }

        return $digits;
    }
}
