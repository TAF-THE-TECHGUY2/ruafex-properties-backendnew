<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserManagementController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'role' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', Rule::in(['active', 'disabled'])],
        ]);

        $search = trim((string) ($filters['search'] ?? ''));
        $role = trim((string) ($filters['role'] ?? ''));
        $status = $filters['status'] ?? null;

        $users = User::query()
            ->with('roles:id,name')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($nested) use ($search) {
                    $nested
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($role !== '', fn ($query) => $query->role($role))
            ->when($status === 'active', fn ($query) => $query->where('status', 'active'))
            ->when($status === 'disabled', fn ($query) => $query->where('status', 'disabled'))
            ->orderBy('name')
            ->get();

        $summary = User::query()->get(['status']);
        $roles = Role::query()->orderBy('name')->pluck('name')->values();

        return Inertia::render('settings/users/index', [
            'filters' => [
                'search' => $search,
                'role' => $role !== '' ? $role : null,
                'status' => $status,
            ],
            'roleOptions' => $roles->map(fn (string $name) => [
                'value' => $name,
                'label' => ucfirst(str_replace('_', ' ', $name)),
            ]),
            'summary' => [
                'all' => $summary->count(),
                'active' => $summary->where('status', 'active')->count(),
                'disabled' => $summary->where('status', 'disabled')->count(),
            ],
            'users' => $users->map(fn (User $user) => $this->serializeUser($user, $request->user())),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatedCreatePayload($request);

        DB::transaction(function () use ($validated): void {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => strtolower($validated['email']),
                'phone' => $validated['phone'],
                'status' => $validated['status'],
                'password' => $validated['password'],
            ]);

            $user->syncRoles([$validated['role']]);
        });

        return to_route('settings.users.index')->with('toast', [
            'type' => 'success',
            'message' => 'User created.',
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:120', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:60'],
            'role' => ['required', Rule::exists('roles', 'name')],
            'status' => ['required', Rule::in(['active', 'disabled'])],
            'password' => ['nullable', 'string', 'min:8', 'max:120'],
        ]);

        $actor = $request->user();

        if ($actor && $actor->id === $user->id && $validated['status'] !== 'active') {
            return back()->withErrors([
                'status' => 'You cannot disable your own account.',
            ]);
        }

        DB::transaction(function () use ($validated, $user): void {
            $user->forceFill([
                'name' => trim($validated['name']),
                'email' => strtolower($validated['email']),
                'phone' => $this->nullableString($validated['phone'] ?? null),
                'status' => $validated['status'],
            ]);

            if (filled($validated['password'] ?? null)) {
                $user->password = Hash::make($validated['password']);
            }

            $user->save();
            $user->syncRoles([$validated['role']]);
        });

        return to_route('settings.users.index')->with('toast', [
            'type' => 'success',
            'message' => 'User updated.',
        ]);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($request->user() && $request->user()->id === $user->id) {
            return to_route('settings.users.index')->with('toast', [
                'type' => 'warning',
                'message' => 'You cannot delete your own account.',
            ]);
        }

        $user->delete();

        return to_route('settings.users.index')->with('toast', [
            'type' => 'warning',
            'message' => 'User deleted.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedCreatePayload(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:120', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:60'],
            'role' => ['required', Rule::exists('roles', 'name')],
            'status' => ['required', Rule::in(['active', 'disabled'])],
            'password' => ['required', 'string', 'min:8', 'max:120'],
        ]);

        return [
            'name' => trim($validated['name']),
            'email' => trim($validated['email']),
            'phone' => $this->nullableString($validated['phone'] ?? null),
            'role' => $validated['role'],
            'status' => $validated['status'],
            'password' => $validated['password'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeUser(User $user, ?User $currentUser): array
    {
        $role = $user->getRoleNames()->first();
        $isSelf = $currentUser?->id === $user->id;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => $user->status ?? 'active',
            'role' => $role,
            'roleLabel' => $role ? ucfirst(str_replace('_', ' ', $role)) : 'No role',
            'createdAt' => optional($user->created_at)->toDateString(),
            'updatedAt' => optional($user->updated_at)->toDateString(),
            'isSelf' => $isSelf,
            'canDelete' => ! $isSelf,
            'canDisable' => ! $isSelf,
        ];
    }

    private function nullableString(?string $value): ?string
    {
        $trimmed = is_string($value) ? trim($value) : '';

        return $trimmed === '' ? null : $trimmed;
    }
}
