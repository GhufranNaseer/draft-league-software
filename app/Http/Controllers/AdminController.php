<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\DraftPick;
use App\Models\DraftRound;
use App\Models\League;
use App\Models\Participant;
use App\Models\Team;
use App\Models\User;
use App\Services\DraftService;
use App\Services\ParticipantSpreadsheetService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;
use Throwable;

class AdminController extends Controller
{
    /**
     * Admin dashboard
     */
    public function dashboard()
    {
        $stats = [
            'total_participants' => Participant::count(),
            'pending' => Participant::where('status', 'pending')->count(),
            'approved' => Participant::where('status', 'approved')->count(),
            'rejected' => Participant::where('status', 'rejected')->count(),
            'total_users' => User::count(),
            'total_teams' => Team::count(),
            'drafted_players' => Participant::whereNotNull('team_id')->count(),
        ];

        return view('admin.dashboard', $stats);
    }

    /**
     * View all participants list
     */
    public function participants(Request $request)
    {
        $query = Participant::query();

        $this->applyParticipantFilters($query, $request);
        $sorting = $this->applyParticipantSort($query, $request);

        $participants = $query->with(['creator', 'category'])->paginate(15)->withQueryString();

        return view('admin.participants', [
            'participants' => $participants,
            'displayIdMap' => Participant::sequentialDisplayIdMap(),
            'leagues' => League::query()->active()->get(),
            'categories' => Category::query()->orderBy('sort_order')->orderBy('id')->get(),
            'activeSort' => $sorting['sort'],
            'activeDirection' => $sorting['direction'],
        ]);
    }

    /**
     * Print-friendly / PDF view for participants matching current filters.
     */
    public function printParticipants(Request $request)
    {
        $query = Participant::query();

        $this->applyParticipantFilters($query, $request);
        $this->applyParticipantSort($query, $request);

        $participants = $query->with('category')->get();

        $categoryCountsQuery = Participant::query();
        if ($request->filled('league_type')) {
            $categoryCountsQuery->where('league_type', $request->input('league_type'));
        }
        $countsByCategoryId = $categoryCountsQuery
            ->selectRaw('category_id, COUNT(*) as total')
            ->groupBy('category_id')
            ->pluck('total', 'category_id');

        $orderedCategories = Category::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name']);

        $playerStats = [];
        foreach ($orderedCategories as $category) {
            $playerStats[] = [
                'label' => $category->name,
                'count' => (int) ($countsByCategoryId->get($category->id) ?? 0),
            ];
        }

        $uncategorizedCount = (int) ($countsByCategoryId->get('') ?? $countsByCategoryId->get(null) ?? 0);
        if ($uncategorizedCount > 0) {
            $playerStats[] = [
                'label' => 'Uncategorized',
                'count' => $uncategorizedCount,
            ];
        }

        $selectedCategoryId = $request->input('category_id');
        if ($selectedCategoryId === 'uncategorized') {
            $reportSubtitle = 'Uncategorized Players List';
        } elseif (! empty($selectedCategoryId)) {
            $selectedCategoryName = $orderedCategories->firstWhere('id', (int) $selectedCategoryId)?->name
                ?? Category::query()->whereKey((int) $selectedCategoryId)->value('name');
            $reportSubtitle = ($selectedCategoryName ? $selectedCategoryName.' ' : '').'Players List';
        } elseif ($request->filled('league_type')) {
            $leagueName = League::query()->where('slug', $request->input('league_type'))->value('name')
                ?: ucfirst((string) $request->input('league_type'));
            $reportSubtitle = $leagueName.' Players List';
        } else {
            $reportSubtitle = 'All Players List';
        }

        $teamsQuery = Team::query()
            ->whereNotNull('logo')
            ->where('logo', '!=', '')
            ->orderBy('id');

        if ($request->filled('league_type')) {
            $teamsQuery->where('league_type', $request->input('league_type'));
        }

        return view('admin.participants-print', [
            'participants' => $participants,
            'displayIdMap' => Participant::sequentialDisplayIdMap(),
            'draftTitle' => 'PTPL Draft '.now()->format('Y'),
            'reportSubtitle' => $reportSubtitle,
            'playerStats' => $playerStats,
            'teamsWithLogos' => $teamsQuery->get(['id', 'name', 'logo']),
            'isDetailed' => $request->boolean('detailed'),
        ]);
    }

    /**
     * Download a sample Excel (.xlsx) template for participant import.
     */
    public function downloadImportTemplate(ParticipantSpreadsheetService $spreadsheetService)
    {
        $path = $spreadsheetService->createSampleXlsx();

        return response()
            ->download($path, 'participants_import_template.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    /**
     * Import participants from an uploaded Excel (.xlsx) or CSV (.csv) file.
     */
    public function importParticipants(Request $request, ParticipantSpreadsheetService $spreadsheetService)
    {
        $validated = $request->validate([
            'file' => 'required|file|max:10240',
            'default_league_type' => ['nullable', 'string', Rule::exists('leagues', 'slug')],
        ]);

        $uploadedFile = $request->file('file');
        $extension = strtolower((string) $uploadedFile->getClientOriginalExtension());

        if (! in_array($extension, ['xlsx', 'csv', 'txt'], true)) {
            return back()->with('error', 'Invalid file format. Please upload an Excel (.xlsx) or CSV (.csv) file.');
        }

        try {
            $rows = $spreadsheetService->parseFile($uploadedFile->getRealPath(), $extension);

            if (empty($rows)) {
                return back()->with('error', 'The uploaded file has no participant rows to import.');
            }

            $defaultLeagueType = (string) ($validated['default_league_type'] ?? League::defaultSlug());
            $summary = $spreadsheetService->importRows($rows, $defaultLeagueType);
        } catch (Throwable $e) {
            Log::error('Participant Excel import failed', ['error' => $e->getMessage()]);

            return back()->with('error', 'Failed to import participants: '.$e->getMessage());
        }

        $message = "Imported {$summary['imported']} ".Str::plural('participant', $summary['imported']).' with Pending status.';
        if ($summary['skipped_duplicates'] > 0) {
            $message .= " Skipped {$summary['skipped_duplicates']} duplicate email ".Str::plural('row', $summary['skipped_duplicates']).'.';
        }
        if ($summary['skipped_empty'] > 0) {
            $message .= " Skipped {$summary['skipped_empty']} empty ".Str::plural('row', $summary['skipped_empty']).'.';
        }

        return back()->with('success', $message);
    }

    /**
     * View participant details
     */
    public function viewParticipant($id)
    {
        $participant = Participant::with('creator')->findOrFail($id);

        return view('admin.participant-detail', ['participant' => $participant]);
    }

    /**
     * Approve participant
     */
    public function approveParticipant(Request $request, $id)
    {
        $participant = Participant::findOrFail($id);

        $updateData = ['status' => 'approved'];
        if ($request->filled('category_id')) {
            $updateData['category_id'] = $request->input('category_id');
        }

        $participant->update($updateData);

        $accountResult = $this->ensureParticipantUserAccount($participant);

        if (! empty($accountResult['blocked'])) {
            return back()->with('success', 'Participant approved, but no player login was created because this email belongs to an admin account.');
        }

        if ($accountResult['created']) {
            return back()
                ->with('success', 'Participant approved and player login created successfully.')
                ->with('account_credentials', [
                    'label' => 'Player Account',
                    'email' => $accountResult['email'],
                    'password' => $accountResult['password'],
                ]);
        }

        return back()->with('success', 'Participant approved successfully. Existing user was linked with player access.');
    }

    /**
     * Reject participant
     */
    public function rejectParticipant($id)
    {
        $participant = Participant::findOrFail($id);
        $participant->update(['status' => 'rejected']);

        return back()->with('success', 'Participant rejected successfully');
    }

    /**
     * Delete participant
     */
    public function deleteParticipant($id)
    {
        $participant = Participant::findOrFail($id);
        $participant->delete();

        return back()->with('success', 'Participant deleted successfully');
    }

    /**
     * Manage users
     */
    public function users(Request $request)
    {
        $roles = Role::query()->orderBy('name')->pluck('name');

        $usersByRole = [];
        foreach ($roles as $roleName) {
            $usersByRole[$roleName] = User::with('roles')
                ->whereHas('roles', function ($query) use ($roleName) {
                    $query->where('name', $roleName);
                })
                ->paginate(15, ['*'], $roleName.'_page');
        }

        return view('admin.users', [
            'users' => $usersByRole,
            'roles' => $roles,
        ]);
    }

    /**
     * Create user
     */
    public function createUser(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'password' => 'required|min:8|confirmed',
            'roles' => 'nullable|array',
            'roles.*' => 'exists:roles,name',
        ]);

        $selectedRoles = $validated['roles'] ?? [];
        $isAdmin = in_array('admin', $selectedRoles, true);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => bcrypt($validated['password']),
            'is_admin' => $isAdmin,
            'created_by_admin' => true,
        ]);

        if (! empty($selectedRoles)) {
            $user->syncRoles($selectedRoles);
        }

        return back()->with('success', 'User created successfully');
    }

    /**
     * Edit user
     */
    public function editUser($id, Request $request)
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$id,
            'roles' => 'nullable|array',
            'roles.*' => 'exists:roles,name',
        ]);

        $selectedRoles = $validated['roles'] ?? [];
        $isAdmin = in_array('admin', $selectedRoles, true);

        if ($user->id === Auth::id() && ! $isAdmin) {
            return back()->with('error', 'You cannot remove your own admin role');
        }

        $validated['is_admin'] = $isAdmin;

        $oldEmail = (string) $user->email;
        $oldName = (string) $user->name;

        $user->update($validated);
        $user->syncRoles($selectedRoles);

        if ($user->hasRole('team')) {
            $linkedTeam = Team::query()
                ->whereRaw('LOWER(email) = ?', [strtolower($oldEmail)])
                ->orWhereRaw('LOWER(name) = ?', [strtolower($oldName)])
                ->first();

            if ($linkedTeam) {
                $linkedTeam->update([
                    'name' => $user->name,
                    'email' => $user->email,
                ]);
            }
        }

        return back()->with('success', 'User updated successfully');
    }

    /**
     * Reset user password
     */
    public function resetUserPassword($id, Request $request)
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('success', 'User password reset successfully');
    }

    /**
     * Delete user
     */
    public function deleteUser($id)
    {
        if ($id === Auth::id()) {
            return back()->with('error', 'You cannot delete your own account');
        }

        $user = User::findOrFail($id);
        $user->delete();

        return back()->with('success', 'User deleted successfully');
    }

    /**
     * Apply search, status, and league filters to a participants query.
     */
    private function applyParticipantFilters(Builder $query, Request $request): void
    {
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $isSqlite = DB::connection()->getDriverName() === 'sqlite';

            $query->where(function (Builder $subQuery) use ($search, $isSqlite): void {
                $subQuery->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('nick_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('skill_categories', 'like', "%{$search}%")
                    ->orWhereHas('category', function (Builder $categoryQuery) use ($search): void {
                        $categoryQuery->where('name', 'like', "%{$search}%");
                    });

                if ($isSqlite) {
                    $subQuery->orWhereRaw("(first_name || ' ' || last_name) like ?", ["%{$search}%"]);
                } else {
                    $subQuery->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", ["%{$search}%"])
                        ->orWhereRaw('CAST(skill_categories AS CHAR) like ?', ["%{$search}%"]);
                }

                if (preg_match('/^#?0*(\d+)$/', $search, $matches)) {
                    $targetNumber = (int) $matches[1];
                    $orderedIds = Participant::query()->orderBy('id')->pluck('id')->values();
                    $mappedDbId = $targetNumber > 0 ? $orderedIds->get($targetNumber - 1) : null;
                    $subQuery->orWhere('id', (int) ($mappedDbId ?? $targetNumber));
                }
            });
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('league_type')) {
            $query->where('league_type', (string) $request->input('league_type'));
        }

        if ($request->filled('category_id')) {
            $categoryFilter = (string) $request->input('category_id');
            if ($categoryFilter === 'uncategorized') {
                $query->whereNull('category_id');
            } else {
                $query->where('category_id', (int) $categoryFilter);
            }
        }
    }

    /**
     * Apply a whitelisted column sort to a participants query.
     *
     * @return array{sort: string, direction: string}
     */
    private function applyParticipantSort(Builder $query, Request $request, string $fallbackColumn = 'id', string $fallbackDirection = 'asc'): array
    {
        $allowedColumns = ['id', 'nick_name', 'name', 'skills', 'city', 'status'];
        $requestedSort = (string) $request->input('sort', '');
        $requestedDirection = strtolower((string) $request->input('direction', ''));
        $hasValidSort = in_array($requestedSort, $allowedColumns, true);

        if (! $hasValidSort) {
            $sort = $fallbackColumn;
            $direction = $fallbackDirection;
        } else {
            $sort = $requestedSort;
            $direction = in_array($requestedDirection, ['asc', 'desc'], true) ? $requestedDirection : 'asc';
        }

        if ($sort === 'name') {
            $query->orderBy('first_name', $direction)->orderBy('last_name', $direction);
        } elseif ($sort === 'skills') {
            $query->orderBy('skill_categories', $direction);
        } else {
            $query->orderBy($sort, $direction);
        }

        if ($sort !== 'id') {
            $query->orderBy('id');
        }

        return [
            'sort' => $sort,
            'direction' => $direction,
        ];
    }

    /**
     * Export participants (CSV)
     */
    public function exportParticipants(Request $request)
    {
        $query = Participant::query();

        $this->applyParticipantFilters($query, $request);
        $this->applyParticipantSort($query, $request, 'id', 'desc');

        $participants = $query->get();

        $filename = 'participants_'.date('Y-m-d_H-i-s').'.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        $callback = function () use ($participants) {
            $file = fopen('php://output', 'w');

            // Headers
            fputcsv($file, [
                'ID',
                'First Name',
                'Last Name',
                'Email',
                'Mobile',
                'City',
                'Nationality',
                'League',
                'Kit Size',
                'Status',
                'Passport Photo URL',
                'Created At',
            ]);

            // Data
            foreach ($participants as $p) {
                fputcsv($file, [
                    $p->id,
                    $p->first_name,
                    $p->last_name,
                    $p->email,
                    $p->mobile,
                    $p->city,
                    $p->nationality,
                    ucfirst((string) ($p->league_type ?? 'male')),
                    $p->kit_size,
                    $p->status,
                    $p->profile_photo_url,
                    $p->created_at->format('Y-m-d H:i:s'),
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Show edit form for participant
     */
    public function editParticipant($id)
    {
        $participant = Participant::findOrFail($id);
        $categories = Category::all();
        $leagues = League::query()->active()->get();

        return view('admin.participant-edit', [
            'participant' => $participant,
            'categories' => $categories,
            'leagues' => $leagues,
        ]);
    }

    /**
     * Update participant details
     */
    public function updateParticipant(Request $request, $id)
    {
        $participant = Participant::findOrFail($id);

        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'nick_name' => 'required|string|max:255',
            'city' => 'required|string|max:255',
            'address' => 'required|string',
            'email' => 'required|email|unique:participants,email,'.$id,
            'dob' => 'required|date',
            'nationality' => 'required|string|max:255',
            'league_type' => ['required', 'string', Rule::exists('leagues', 'slug')],
            'kit_size' => 'required|in:small,medium,large,xl,xxl',
            'shirt_number' => 'required|string|max:10',
            'performance' => 'nullable|string',
            'airline' => 'nullable|string|max:255',
            'arrival_date' => 'nullable|date',
            'arrival_time' => 'nullable|date_format:H:i',
            'hotel_name' => 'nullable|string|max:255',
            'checkin' => 'nullable|date',
            'checkout' => 'nullable|date',
            'category_id' => 'nullable|exists:categories,id',
            'passport_picture' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'id_picture' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        $imageFields = [
            'passport_picture' => ['dir' => 'passports', 'prefix' => 'passport'],
            'id_picture' => ['dir' => 'ids', 'prefix' => 'id'],
        ];

        foreach ($imageFields as $field => $config) {
            if ($request->hasFile($field)) {
                if ($participant->{$field} && Storage::disk('public')->exists($participant->{$field})) {
                    Storage::disk('public')->delete($participant->{$field});
                }

                $file = $request->file($field);
                $filename = time().'_'.$config['prefix'].'_'.uniqid().'.'.$file->getClientOriginalExtension();
                $validated[$field] = $file->storeAs($config['dir'], $filename, 'public');
            } else {
                unset($validated[$field]);
            }
        }

        $participant->update($validated);

        return redirect()->route('admin.participant.view', $participant->id)->with('success', 'Participant updated successfully');
    }

    /**
     * View all categories
     */
    public function categories()
    {
        return redirect()->route('admin.teams', ['tab' => 'categories']);
    }

    /**
     * Create category
     */
    public function createCategory(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|unique:categories|max:255',
            'description' => 'nullable|string',
            'sort_order' => 'nullable|integer|min:1',
            'round_number' => 'nullable|integer|min:1',
            'quantity' => 'nullable|integer|min:1',
        ]);

        Category::create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'sort_order' => $validated['sort_order'] ?? 1,
            'round_number' => $validated['round_number'] ?? 1,
            'quantity' => $validated['quantity'] ?? 1,
        ]);

        return back()->with('success', 'Category created successfully');
    }

    /**
     * Update category
     */
    public function updateCategory(Request $request, $id)
    {
        $category = Category::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:categories,name,'.$id,
            'description' => 'nullable|string',
            'sort_order' => 'nullable|integer|min:1',
            'round_number' => 'nullable|integer|min:1',
            'quantity' => 'nullable|integer|min:1',
        ]);

        $category->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'sort_order' => $validated['sort_order'] ?? ($category->sort_order ?? 1),
            'round_number' => $validated['round_number'] ?? ($category->round_number ?? 1),
            'quantity' => $validated['quantity'] ?? ($category->quantity ?? 1),
        ]);

        return back()->with('success', 'Category updated successfully');
    }

    /**
     * Delete category
     */
    public function deleteCategory($id)
    {
        $category = Category::findOrFail($id);
        $category->delete();

        return back()->with('success', 'Category deleted successfully. Linked players are now uncategorized.');
    }

    /**
     * Download participant file
     */
    public function downloadFile($participantId, $fileType)
    {
        $participant = Participant::findOrFail($participantId);

        $fileMap = [
            'passport' => 'passport_picture',
            'id' => 'id_picture',
            'hotel' => 'hotel_reservation',
            'flight' => 'flight_reservation',
        ];

        if (! isset($fileMap[$fileType])) {
            abort(404, 'File type not found');
        }

        $field = $fileMap[$fileType];
        $filePath = $participant->$field;

        if (! $filePath || ! Storage::disk('public')->exists($filePath)) {
            abort(404, 'File not found');
        }

        // Generate meaningful filename
        $fileNameMap = [
            'passport_picture' => 'Passport_Photo_'.$participant->id.'_'.$participant->full_name,
            'id_picture' => 'ID_Picture_'.$participant->id.'_'.$participant->full_name,
            'hotel_reservation' => 'Hotel_Reservation_'.$participant->id.'_'.$participant->full_name,
            'flight_reservation' => 'Flight_Reservation_'.$participant->id.'_'.$participant->full_name,
        ];

        $fileName = $fileNameMap[$field] ?? basename($filePath);
        $originalFileName = basename($filePath);
        $fileExtension = pathinfo($originalFileName, PATHINFO_EXTENSION);

        return Storage::disk('public')->download($filePath, $fileName.'.'.$fileExtension);
    }

    /**
     * Preview participant file
     */
    public function previewFile($participantId, $fileType)
    {
        $participant = Participant::findOrFail($participantId);

        $fileMap = [
            'passport' => 'passport_picture',
            'id' => 'id_picture',
            'hotel' => 'hotel_reservation',
            'flight' => 'flight_reservation',
        ];

        if (! isset($fileMap[$fileType])) {
            abort(404, 'File type not found');
        }

        $field = $fileMap[$fileType];
        $filePath = $participant->$field;

        if (! $filePath || ! Storage::disk('public')->exists($filePath)) {
            abort(404, 'File not found');
        }

        return Storage::disk('public')->response($filePath);
    }

    /**
     * Ensure a player-role user exists for approved participant email.
     */
    private function ensureParticipantUserAccount(Participant $participant): array
    {
        $email = (string) $participant->email;
        $displayName = trim($participant->first_name.' '.$participant->last_name);
        $displayName = $displayName !== '' ? $displayName : ($participant->nick_name ?: 'Player');

        $user = User::query()->where('email', $email)->first();

        if ($user && $user->isAdmin()) {
            return [
                'blocked' => true,
                'created' => false,
                'email' => $email,
                'password' => null,
            ];
        }

        if ($user) {
            $user->update([
                'name' => $displayName,
                'created_by_admin' => true,
            ]);
            $user->syncRoles(['player']);

            return [
                'created' => false,
                'email' => $user->email,
                'password' => null,
            ];
        }

        $plainPassword = 'Player@'.Str::upper(Str::random(8)).random_int(10, 99);

        $user = User::create([
            'name' => $displayName,
            'email' => $email,
            'password' => $plainPassword,
            'is_admin' => false,
            'created_by_admin' => true,
        ]);

        $user->syncRoles(['player']);

        return [
            'created' => true,
            'email' => $user->email,
            'password' => $plainPassword,
        ];
    }

    /**
     * Drafting Screen display (PTPL card full screen)
     */
    public function draftingScreen(Request $request)
    {
        $draftService = app(DraftService::class);
        $leagueType = $draftService->normalizeLeagueType($request->query('league'));
        $leagueVariants = $this->resolveLeagueVariants($leagueType);

        $availableLeagues = League::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $activeRound = $this->findActiveRoundForLeague($leagueVariants);
        $activeRoundData = $this->formatActiveRoundData($activeRound);
        $latestPick = $this->findLatestDraftPickForLeague($activeRound, $leagueVariants);

        $formattedPick = $this->formatDraftPickData($latestPick);
        $latestSkip = $draftService->getLatestSkip($leagueType, $activeRound);
        $initialScreenAction = $draftService->getLatestScreenAction($leagueType);

        return view('admin.drafting-screen', [
            'leagueType' => $leagueType,
            'availableLeagues' => $availableLeagues,
            'activeRound' => $activeRound,
            'activeRoundData' => $activeRoundData,
            'initialPick' => $formattedPick,
            'latestSkip' => $latestSkip,
            'initialScreenAction' => $initialScreenAction,
        ]);
    }

    /**
     * Get latest draft pick as JSON (for reconnection/sync)
     */
    public function latestDraftingPick(Request $request)
    {
        $draftService = app(DraftService::class);
        $leagueType = $draftService->normalizeLeagueType($request->query('league'));
        $leagueVariants = $this->resolveLeagueVariants($leagueType);

        $activeRound = $this->findActiveRoundForLeague($leagueVariants);

        if ($activeRound && ! $activeRound->is_paused && ! $activeRound->is_waiting_for_admin && $draftService->isTurnExpired($activeRound)) {
            $draftService->tick($activeRound);
            $activeRound->refresh();
        }

        $activeRoundData = $this->formatActiveRoundData($activeRound);
        $latestPick = $this->findLatestDraftPickForLeague($activeRound, $leagueVariants);

        $formattedPick = $this->formatDraftPickData($latestPick);
        $latestSkip = $draftService->getLatestSkip($leagueType, $activeRound);

        $now = now();
        $serverTimeMs = (int) round(microtime(true) * 1000);

        $response = $formattedPick ?: [
            'pickId' => 0,
            'roundId' => $activeRound?->id ?? 0,
            'leagueType' => $leagueType,
            'pickNumber' => 0,
            'pickedAt' => null,
            'teamName' => null,
            'player' => null,
        ];

        $response['serverTime'] = $now->toIso8601String();
        $response['serverTimeMs'] = $serverTimeMs;
        $response['stateVersion'] = $serverTimeMs;
        $response['activeRound'] = $activeRoundData;
        $response['latestSkip'] = $latestSkip;
        $response['screenAction'] = $draftService->getLatestScreenAction($leagueType);

        return response()->json($response);
    }

    /**
     * Live moderator board. Stays empty until a draft round is active.
     */
    public function moderatorScreen(Request $request): View
    {
        $draftService = app(DraftService::class);
        $leagueType = $draftService->normalizeLeagueType($request->query('league'));

        $availableLeagues = League::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('admin.moderator-screen', [
            'leagueType' => $leagueType,
            'availableLeagues' => $availableLeagues,
            'state' => $this->buildModeratorScreenState($leagueType),
        ]);
    }

    /**
     * Live moderator board payload for polling and websocket refresh.
     */
    public function moderatorScreenState(Request $request): JsonResponse
    {
        $draftService = app(DraftService::class);
        $leagueType = $draftService->normalizeLeagueType($request->query('league'));

        return response()->json($this->buildModeratorScreenState($leagueType), 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * test
     * Public read-only JSON endpoint for vMix Data Sources (excludes sensitive PII).
     */
    public function vmixDraftingScreen(Request $request)
    {
        $draftService = app(DraftService::class);
        $requestedLeague = $request->query('league');

        if (is_string($requestedLeague) && trim($requestedLeague) !== '') {
            $leagueType = $draftService->normalizeLeagueType($requestedLeague);
        } else {
            $liveRoundLeague = DraftRound::query()
                ->where('status', 'active')
                ->latest('id')
                ->value('league_type');

            $latestPickLeague = $liveRoundLeague ?: DraftPick::query()
                ->with('round')
                ->latest('id')
                ->first()?->round?->league_type;

            $leagueType = $draftService->normalizeLeagueType($latestPickLeague);
        }

        $leagueVariants = $this->resolveLeagueVariants($leagueType);
        $activeRound = $this->findActiveRoundForLeague($leagueVariants);
        $activeRoundData = $this->formatActiveRoundData($activeRound);
        $latestPick = $this->findLatestDraftPickForLeague($activeRound, $leagueVariants);
        $latestScreenAction = $draftService->getLatestScreenAction($leagueType);
        $leagueName = League::query()->where('slug', $leagueType)->value('name')
            ?: strtoupper((string) $leagueType);

        $player = $latestPick?->participant;
        $displayIdMap = $player ? Participant::sequentialDisplayIdMap() : [];
        $skills = collect($player?->skill_categories ?? [])->filter()->values();

        $teamLogoUrl = '';
        if ($latestPick?->team?->logo) {
            $teamLogoUrl = asset('storage/'.ltrim($latestPick->team->logo, '/'));
        }

        $row = [
            'has_pick' => (bool) ($latestPick && $player),
            'league_type' => $leagueType,
            'league_name' => $leagueName,
            'pick_id' => (int) ($latestPick?->id ?? 0),
            'round_id' => (int) ($latestPick?->draft_round_id ?? ($activeRound?->id ?? 0)),
            'round_number' => (int) ($latestPick?->round?->round_number ?? $activeRound?->round_number ?? ($activeRound?->id ?? 0)),
            'pick_number' => (int) ($latestPick?->pick_number ?? 0),
            'picked_at' => $latestPick?->picked_at?->toIso8601String() ?? '',
            'team_id' => $latestPick?->team_id ? (int) $latestPick->team_id : null,
            'picked_by' => $latestPick?->team?->name ?? ($activeRound ? 'READY FOR PICK' : 'AWAITING FIRST PICK'),
            'team_logo_url' => $teamLogoUrl,
            'player_id' => $player ? (int) $player->id : null,
            'player_pid' => $player ? ($displayIdMap[$player->id] ?? str_pad((string) $player->id, 4, '0', STR_PAD_LEFT)) : '',
            'first_name' => (string) ($player?->first_name ?? ''),
            'last_name' => (string) ($player?->last_name ?? ''),
            'full_name' => $player
                ? ($player->full_name ?: trim($player->first_name.' '.$player->last_name))
                : ($activeRound ? 'DRAFT IN PROGRESS' : 'AWAITING FIRST PICK'),
            'nick_name' => $player && trim((string) $player->nick_name) !== '' ? (string) $player->nick_name : '—',
            'category' => $player?->category?->name ?: ($latestPick?->round?->category?->name ?: '—'),
            'role' => $skills->isNotEmpty() ? $skills->implode(' / ') : '—',
            'skills' => $skills->isNotEmpty() ? $skills->implode(', ') : '—',
            'city' => $player && trim((string) $player->city) !== '' ? (string) $player->city : '—',
            'nationality' => $player && trim((string) $player->nationality) !== '' ? (string) $player->nationality : '—',
            'shirt_number' => $player && trim((string) $player->shirt_number) !== '' ? (string) $player->shirt_number : '—',
            'kit_size' => $player && trim((string) $player->kit_size) !== '' ? (string) $player->kit_size : '—',
            'performance' => $player && trim((string) $player->performance) !== '' ? (string) $player->performance : '—',
            'status' => (string) ($player?->status ?? 'pending'),
            'photo_url' => $player ? $player->profile_photo_url : asset(Participant::DEFAULT_PROFILE_PUBLIC_RELATIVE),
            'round_status' => (string) ($activeRoundData['status'] ?? 'idle'),
            'round_state' => (string) ($activeRoundData['state'] ?? 'idle'),
            'round_category' => (string) ($activeRoundData['categoryName'] ?? '—'),
            'current_turn_team' => (string) ($activeRoundData['currentTeamName'] ?? '—'),
            'current_pick_number' => (int) ($activeRoundData['currentPickNumber'] ?? 0),
            'turn_time_seconds' => (int) ($activeRoundData['turnTimeSeconds'] ?? 0),
            'remaining_seconds' => (int) ($activeRoundData['remainingSeconds'] ?? 0),
            'is_paused' => (bool) ($activeRoundData['isPaused'] ?? false),
            'screen_view' => (string) ($latestScreenAction['action'] ?? 'show_player_card'),
            'players_details' => $this->formatTeamPlayersDetails($latestPick?->team_id ? (int) $latestPick->team_id : null),
            'updated_at' => now()->toIso8601String(),
        ];

        $payload = $request->query('format') === 'object' ? $row : [$row];

        return response()->json($payload, 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * Broadcast a remote screen action (e.g. show_player_card, show_round_closed)
     */
    public function screenAction(Request $request)
    {
        $validated = $request->validate([
            'action' => 'required|string|in:show_player_card,show_round_closed,toggle_view,show_team_composition',
            'league_type' => 'nullable|string',
            'team_id' => 'nullable|integer|exists:teams,id',
        ]);

        $draftService = app(DraftService::class);
        $leagueType = $draftService->normalizeLeagueType($validated['league_type'] ?? 'male');

        $payload = null;
        if ($validated['action'] === 'show_team_composition') {
            $team = ! empty($validated['team_id'])
                ? Team::query()->find((int) $validated['team_id'])
                : Team::query()->where('league_type', $leagueType)->orderBy('name')->first();

            if (! $team) {
                return response()->json([
                    'success' => false,
                    'message' => 'No team found for team composition view.',
                ], 422);
            }

            $payload = $draftService->buildTeamCompositionPayload($team);
        } elseif ($validated['action'] === 'show_round_closed') {
            $leagueVariants = [$leagueType];
            if ($leagueType === 'male') {
                $leagueVariants[] = 'males';
            } elseif ($leagueType === 'males') {
                $leagueVariants[] = 'male';
            } elseif ($leagueType === 'female') {
                $leagueVariants[] = 'females';
            } elseif ($leagueType === 'females') {
                $leagueVariants[] = 'female';
            }

            $round = DraftRound::query()
                ->with('category')
                ->whereIn('league_type', $leagueVariants)
                ->latest('id')
                ->first() ?? DraftRound::query()->with('category')->latest('id')->first();

            $payload = [
                'roundNumber' => (int) ($round?->round_number ?: $round?->id ?: 1),
                'categoryName' => $round?->category?->name ?? 'DRAFT',
                'status' => 'CLOSED',
            ];
        }

        $draftService->dispatchScreenAction($leagueType, $validated['action'], $payload);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'action' => $validated['action']]);
        }

        return back()->with('success', 'Screen action broadcasted.');
    }

    /**
     * Drafted players on a team, grouped by category.
     * Empty categories are omitted. Example: "Platinum: Ali, Raza - Silver: Ahmed".
     */
    private function formatTeamPlayersDetails(?int $teamId): string
    {
        if (! $teamId) {
            return '';
        }

        $categories = Category::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name']);

        $playersByCategoryId = Participant::query()
            ->where('team_id', $teamId)
            ->orderBy('drafted_at')
            ->orderBy('id')
            ->get(['id', 'first_name', 'last_name', 'category_id'])
            ->groupBy(fn (Participant $player) => (int) ($player->category_id ?? 0));

        $parts = [];

        foreach ($categories as $category) {
            $names = ($playersByCategoryId->get((int) $category->id) ?? collect())
                ->map(function (Participant $player): string {
                    $name = trim((string) ($player->full_name ?: trim($player->first_name.' '.$player->last_name)));

                    return $name;
                })
                ->filter()
                ->values();

            if ($names->isEmpty()) {
                continue;
            }

            $parts[] = trim((string) $category->name).': '.$names->implode(', ');
        }

        return implode(' - ', $parts);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildModeratorScreenState(string $leagueType): array
    {
        $draftService = app(DraftService::class);
        $leagueVariants = $this->resolveLeagueVariants($leagueType);
        $activeRound = $this->findActiveRoundForLeague($leagueVariants);

        if ($activeRound && ! $activeRound->is_paused && ! $activeRound->is_waiting_for_admin && $draftService->isTurnExpired($activeRound)) {
            $draftService->tick($activeRound);
            $activeRound->refresh();
        }

        $now = now();
        $serverTimeMs = (int) round(microtime(true) * 1000);
        $leagueName = League::query()->where('slug', $leagueType)->value('name')
            ?: strtoupper($leagueType);

        $empty = [
            'started' => false,
            'leagueType' => $leagueType,
            'leagueName' => $leagueName,
            'serverTime' => $now->toIso8601String(),
            'serverTimeMs' => $serverTimeMs,
            'stateVersion' => $serverTimeMs,
            'round' => null,
            'currentPick' => null,
            'onTheClock' => null,
            'upcoming' => [],
            'recentPicks' => [],
            'latestSkip' => null,
            'stats' => null,
        ];

        if (! $activeRound || $activeRound->status !== 'active') {
            return $empty;
        }

        $activeRoundData = $this->formatActiveRoundData($activeRound);
        $latestPick = DraftPick::query()
            ->with(['participant.category', 'team', 'round.category'])
            ->where('draft_round_id', $activeRound->id)
            ->latest('id')
            ->first();

        $order = collect($activeRound->pick_order)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->values();

        $followingId = $draftService->findNextTeamId($activeRound);
        $teamIds = $order
            ->merge([$activeRound->current_team_id, $followingId])
            ->filter(fn ($id) => (int) $id > 0)
            ->unique()
            ->values();

        $teams = Team::query()->whereIn('id', $teamIds->all())->get()->keyBy('id');
        $clockTeam = $activeRound->currentTeam ?: $teams->get((int) $activeRound->current_team_id);

        $currentIndex = max(0, (int) $activeRound->current_pick_number - 1);
        $upcoming = $order
            ->slice($currentIndex + 1, 5)
            ->values()
            ->map(function (int $id, int $offset) use ($teams, $activeRound): array {
                $team = $teams->get($id);

                return [
                    'pickNumber' => (int) $activeRound->current_pick_number + 1 + $offset,
                    'teamId' => $id,
                    'teamName' => $team?->name ?? 'Team',
                    'teamLogoUrl' => $this->moderatorTeamLogoUrl($team),
                ];
            })
            ->all();

        $recentPicks = DraftPick::query()
            ->with(['participant.category', 'team'])
            ->where('draft_round_id', $activeRound->id)
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(function (DraftPick $pick): array {
                $player = $pick->participant;

                return [
                    'pickId' => (int) $pick->id,
                    'pickNumber' => (int) $pick->pick_number,
                    'teamName' => $pick->team?->name ?? '—',
                    'playerName' => $player
                        ? ($player->full_name ?: trim($player->first_name.' '.$player->last_name))
                        : '—',
                    'category' => $player?->category?->name ?? '—',
                ];
            })
            ->all();

        $picksCompleted = DraftPick::query()->where('draft_round_id', $activeRound->id)->count();
        $eligibleIds = $draftService->getEligibleCategoryIds($activeRound);
        $remainingPlayers = Participant::query()
            ->where('status', 'approved')
            ->whereIn('league_type', $leagueVariants)
            ->whereNull('team_id')
            ->when($eligibleIds !== [], fn (Builder $query) => $query->whereIn('category_id', $eligibleIds))
            ->count();

        $statusLabel = 'LIVE';
        if ($activeRound->is_waiting_for_admin) {
            $statusLabel = 'WAITING FOR ADMIN';
        } elseif ($activeRound->is_paused) {
            $statusLabel = 'PAUSED';
        }

        return [
            'started' => true,
            'leagueType' => $leagueType,
            'leagueName' => $leagueName,
            'serverTime' => $now->toIso8601String(),
            'serverTimeMs' => $serverTimeMs,
            'stateVersion' => $serverTimeMs,
            'round' => $activeRoundData,
            'currentPick' => $this->formatDraftPickData($latestPick),
            'onTheClock' => [
                'teamId' => $clockTeam ? (int) $clockTeam->id : null,
                'teamName' => $clockTeam?->name ?? '—',
                'teamLogoUrl' => $this->moderatorTeamLogoUrl($clockTeam),
                'pickNumber' => (int) $activeRound->current_pick_number,
                'statusLabel' => $statusLabel,
            ],
            'upcoming' => $upcoming,
            'recentPicks' => $recentPicks,
            'latestSkip' => $draftService->getLatestSkip($leagueType, $activeRound),
            'stats' => [
                'roundNumber' => (int) ($activeRound->round_number ?: $activeRound->id),
                'categoryName' => $activeRound->category?->name ?? '—',
                'currentPickNumber' => (int) $activeRound->current_pick_number,
                'totalPicksPlanned' => (int) $activeRound->total_picks_planned,
                'picksCompleted' => $picksCompleted,
                'picksRemaining' => max(0, (int) $activeRound->total_picks_planned - $picksCompleted),
                'playersRemaining' => $remainingPlayers,
                'turnTimeSeconds' => (int) ($activeRound->turn_time_seconds ?: 60),
                'remainingSeconds' => (int) ($activeRoundData['remainingSeconds'] ?? 0),
                'isPaused' => (bool) $activeRound->is_paused,
                'isWaitingForAdmin' => (bool) $activeRound->is_waiting_for_admin,
                'isRunningTurn' => (bool) ($activeRoundData['isRunningTurn'] ?? false),
                'statusLabel' => $statusLabel,
            ],
        ];
    }

    private function moderatorTeamLogoUrl(?Team $team): ?string
    {
        if (! $team || ! $team->logo) {
            return null;
        }

        return asset('storage/'.ltrim((string) $team->logo, '/'));
    }

    private function formatActiveRoundData(?DraftRound $round): ?array
    {
        if (! $round) {
            return null;
        }

        $remainingSeconds = 0;
        $isRunningTurn = false;

        if ($round->status === 'active' && ! $round->is_paused && ! $round->is_waiting_for_admin && $round->current_turn_started_at !== null) {
            $elapsed = (int) floor(abs(now()->diffInSeconds($round->current_turn_started_at)));
            $remainingSeconds = max(0, (int) $round->turn_time_seconds - $elapsed);
            $isRunningTurn = ($remainingSeconds > 0);
        } elseif ($round->is_waiting_for_admin) {
            $remainingSeconds = 0;
            $isRunningTurn = false;
        } elseif ($round->is_paused) {
            $remainingSeconds = $round->remaining_turn_seconds !== null ? (int) $round->remaining_turn_seconds : (int) $round->turn_time_seconds;
            $isRunningTurn = false;
        } else {
            $remainingSeconds = 0;
            $isRunningTurn = false;
        }

        $now = now();
        $serverTimeMs = (int) round(microtime(true) * 1000);
        $latestSkip = app(DraftService::class)->getLatestSkip((string) ($round->league_type ?? 'male'), $round);

        return [
            'id' => (int) $round->id,
            'roundNumber' => (int) ($round->round_number ?: $round->id),
            'status' => (string) $round->status,
            'state' => method_exists($round, 'getCurrentState') ? $round->getCurrentState() : ($round->is_waiting_for_admin ? 'skipped_waiting_for_admin' : ($round->is_paused ? 'paused' : 'active')),
            'currentTeamId' => $round->current_team_id ? (int) $round->current_team_id : null,
            'currentTeamName' => $round->currentTeam?->name ?? '—',
            'currentPickNumber' => (int) $round->current_pick_number,
            'categoryName' => $round->category?->name ?? '—',
            'turnTimeSeconds' => (int) ($round->turn_time_seconds ?: 60),
            'remainingSeconds' => (int) $remainingSeconds,
            'remainingTurnSeconds' => (int) $remainingSeconds,
            'isPaused' => (bool) $round->is_paused,
            'isWaitingForAdmin' => (bool) $round->is_waiting_for_admin,
            'isRunningTurn' => (bool) $isRunningTurn,
            'turnStartedAt' => $round->current_turn_started_at?->toIso8601String(),
            'turnStartedAtMs' => $round->current_turn_started_at ? (int) $round->current_turn_started_at->getTimestampMs() : null,
            'serverTime' => $now->toIso8601String(),
            'serverTimeMs' => $serverTimeMs,
            'stateVersion' => $serverTimeMs,
            'latestSkip' => $latestSkip,
        ];
    }

    private function formatDraftPickData(?DraftPick $pick): ?array
    {
        if (! $pick || ! $pick->participant) {
            return null;
        }

        $player = $pick->participant;
        $skills = collect($player->skill_categories ?? [])->filter()->values();
        $role = $skills->isNotEmpty() ? $skills->implode(' / ') : '—';

        $passportUrl = null;
        if ($player->passport_picture) {
            $passportUrl = asset('storage/'.ltrim($player->passport_picture, '/'));
        }

        $teamLogoUrl = null;
        if ($pick->team?->logo) {
            $teamLogoUrl = asset('storage/'.ltrim($pick->team->logo, '/'));
        }

        return [
            'pickId' => (int) $pick->id,
            'roundId' => (int) $pick->draft_round_id,
            'roundNumber' => (int) ($pick->round?->round_number ?: $pick->draft_round_id),
            'leagueType' => (string) ($pick->round?->league_type ?? 'male'),
            'pickNumber' => (int) $pick->pick_number,
            'pickedAt' => $pick->picked_at?->toIso8601String(),
            'teamId' => $pick->team_id ? (int) $pick->team_id : null,
            'teamName' => $pick->team?->name ?? '—',
            'teamLogoUrl' => $teamLogoUrl,
            'player' => [
                'id' => (int) $player->id,
                'fullName' => $player->full_name ?: trim($player->first_name.' '.$player->last_name),
                'nickName' => $player->nick_name ?: '—',
                'category' => $player->category?->name ?: ($pick->round?->category?->name ?: '—'),
                'role' => $role,
                'city' => $player->city ?: '—',
                'passportPictureUrl' => $passportUrl,
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function resolveLeagueVariants(string $leagueType): array
    {
        $leagueVariants = [$leagueType];

        if ($leagueType === 'male') {
            $leagueVariants[] = 'males';
        } elseif ($leagueType === 'males') {
            $leagueVariants[] = 'male';
        } elseif ($leagueType === 'female') {
            $leagueVariants[] = 'females';
        } elseif ($leagueType === 'females') {
            $leagueVariants[] = 'female';
        }

        return $leagueVariants;
    }

    /**
     * @param  array<int, string>  $leagueVariants
     */
    private function findActiveRoundForLeague(array $leagueVariants): ?DraftRound
    {
        return DraftRound::query()
            ->with(['currentTeam', 'category'])
            ->whereIn('league_type', $leagueVariants)
            ->where('status', 'active')
            ->latest('id')
            ->first();
    }

    /**
     * @param  array<int, string>  $leagueVariants
     */
    private function findLatestDraftPickForLeague(?DraftRound $activeRound, array $leagueVariants): ?DraftPick
    {
        $latestPick = null;

        if ($activeRound) {
            $latestPick = DraftPick::query()
                ->with(['participant.category', 'team', 'round.category'])
                ->where('draft_round_id', $activeRound->id)
                ->latest('id')
                ->first();
        }

        if (! $latestPick) {
            $latestPick = DraftPick::query()
                ->with(['participant.category', 'team', 'round.category'])
                ->whereHas('round', fn ($q) => $q->whereIn('league_type', $leagueVariants))
                ->latest('id')
                ->first();
        }

        return $latestPick;
    }
}
