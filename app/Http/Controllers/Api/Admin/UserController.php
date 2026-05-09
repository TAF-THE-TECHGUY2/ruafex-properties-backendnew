<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $role = trim((string) $request->query('role', ''));

        $rows = User::query()
            ->with('roles:id,name')
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $w->where('name', 'like', "%{$q}%")
                        ->orWhere('email', 'like', "%{$q}%")
                        ->orWhere('phone', 'like', "%{$q}%");
                });
            })
            ->when($role !== '', fn ($query) => $query->role($role))
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => $this->present($u))
            ->values();

        return response()->json($rows);
    }

    public function store(Request $request): JsonResponse
    {
        $payload = $this->translate($request->all(), null);
        $rules = $this->rules(null);
        $rules['password'] = ['required', 'string', 'min:8', 'max:120'];
        $validated = validator($payload, $rules)->validate();

        $user = DB::transaction(function () use ($validated) {
            $u = User::query()->create([
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'phone' => $this->nullOrTrim($validated['phone'] ?? null),
                'avatar_path' => $this->nullOrTrim($validated['avatar_path'] ?? null),
                'status' => $validated['status'],
                'password' => $validated['password'],
            ]);

            $u->syncRoles([$validated['role']]);

            return $u;
        });

        return response()->json($this->present($user->fresh('roles')), 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $payload = $this->translate($request->all(), $user);
        $rules = $this->rules($user);
        $rules['password'] = ['nullable', 'string', 'min:8', 'max:120'];
        $validated = validator($payload, $rules)->validate();

        $actor = $request->user();
        if ($actor && (int) $actor->id === (int) $user->id && $validated['status'] !== 'active') {
            throw ValidationException::withMessages(['status' => ['You cannot disable your own account.']]);
        }

        DB::transaction(function () use ($validated, $user) {
            $update = [
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'phone' => $this->nullOrTrim($validated['phone'] ?? null),
                'status' => $validated['status'],
            ];

            if (array_key_exists('avatar_path', $validated)) {
                $update['avatar_path'] = $this->nullOrTrim($validated['avatar_path']);
            }

            if (! empty($validated['password'])) {
                $update['password'] = $validated['password'];
            }

            $user->forceFill($update)->save();

            if (! empty($validated['role'])) {
                $user->syncRoles([$validated['role']]);
            }
        });

        return response()->json($this->present($user->fresh('roles')));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();
        if ($actor && (int) $actor->id === (int) $user->id) {
            throw ValidationException::withMessages(['user' => ['You cannot delete your own account.']]);
        }

        $user->delete();

        return response()->json(['message' => 'User deleted']);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function translate(array $body, ?User $existing): array
    {
        $isActive = $body['isActive'] ?? $body['is_active'] ?? null;
        $status = $body['status'] ?? null;
        if ($status === null && $isActive !== null) {
            $status = $isActive ? 'active' : 'disabled';
        }

        $payload = [
            'name' => $body['name'] ?? $existing?->name,
            'email' => $body['email'] ?? $existing?->email,
            'phone' => $body['phone'] ?? $existing?->phone,
            'avatar_path' => $body['avatar_path'] ?? $body['avatarUrl'] ?? $body['avatarPath'] ?? $existing?->avatar_path,
            'role' => $body['role'] ?? ($existing ? optional($existing->roles->first())->name : null),
            'status' => $status ?? ($existing?->status ?? 'active'),
        ];

        if (array_key_exists('password', $body)) {
            $payload['password'] = $body['password'];
        }

        return $payload;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(?User $existing): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:120', Rule::unique('users', 'email')->ignore($existing?->id)],
            'phone' => ['nullable', 'string', 'max:60'],
            'avatar_path' => ['nullable', 'string', 'max:1024'],
            'role' => ['required', Rule::exists('roles', 'name')],
            'status' => ['required', Rule::in(['active', 'disabled'])],
        ];
    }

    private function nullOrTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $t = trim($value);

        return $t === '' ? null : $t;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(User $u): array
    {
        $role = optional($u->roles->first())->name;

        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'phone' => $u->phone,
            'avatarUrl' => $u->avatar_path,
            'status' => $u->status,
            'isActive' => $u->status === 'active',
            'role' => $role,
            'roles' => $u->roles->pluck('name')->all(),
            'createdAt' => optional($u->created_at)->toIso8601String(),
            'updatedAt' => optional($u->updated_at)->toIso8601String(),
        ];
    }
}
