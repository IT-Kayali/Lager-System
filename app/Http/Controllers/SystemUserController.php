<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\UserSessionService;
use App\Support\ActivityLogPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class SystemUserController extends Controller
{
    public function create(): View
    {
        return view('pages.security.users.create', [
            'user' => new User([
                'role' => User::ROLE_WAREHOUSE,
                'is_active' => true,
            ]),
            'roles' => $this->roles(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->normalizeUsername($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'required_without:email', 'string', 'min:2', 'max:40', 'regex:/\A[a-z0-9][a-z0-9._-]*\z/', 'unique:users,username'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(array_keys($this->roles()))],
            'is_active' => ['nullable', 'boolean'],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        $user = User::create($data);

        ActivityLog::record('user.created', $user, [
            'username' => $user->username,
            'email' => $user->email,
            'role' => $user->role,
        ]);

        return redirect()
            ->route('security.index')
            ->with('success', 'Benutzer wurde erstellt.');
    }

    public function show(User $user): View
    {
        $activities = ActivityLog::query()
            ->with('user')
            ->where('user_id', $user->id)
            ->latest()
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return view('pages.security.users.show', [
            'user' => $user,
            'activities' => app(ActivityLogPresenter::class)->present($activities),
        ]);
    }

    public function edit(User $user): View
    {
        return view('pages.security.users.edit', [
            'user' => $user,
            'roles' => $this->roles(),
        ]);
    }

    public function update(
        Request $request,
        User $user,
        UserSessionService $userSessions
    ): RedirectResponse
    {
        if (! $request->exists('username')) {
            $request->merge(['username' => $user->username]);
        }

        $this->normalizeUsername($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:2', 'max:40', 'regex:/\A[a-z0-9][a-z0-9._-]*\z/', Rule::unique('users', 'username')->ignore($user->id)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(array_keys($this->roles()))],
            'is_active' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string', Password::default(), 'confirmed'],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        if ($this->wouldRemoveLastActiveAdmin($user, $data)) {
            return back()
                ->withInput()
                ->with('error', 'Der letzte aktive Admin darf nicht deaktiviert oder zu einer anderen Rolle geändert werden.');
        }

        if ($user->id === auth()->id() && ! $data['is_active']) {
            return back()
                ->withInput()
                ->with('error', 'Du kannst deinen eigenen Account nicht deaktivieren.');
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $oldRole = $user->role;
        $oldActive = $user->is_active;

        $passwordChanged = array_key_exists('password', $data);
        $roleChanged = $oldRole !== $data['role'];
        $activeChanged = (bool) $oldActive !== (bool) $data['is_active'];

        $identityChanged = $user->username !== $data['username']
            || (array_key_exists('email', $data) && $user->email !== $data['email']);

        if (array_key_exists('email', $data) && $user->email !== $data['email']) {
            $user->email_verified_at = null;
        }

        $user->update($data);

        $sessionsRevoked = $passwordChanged || $roleChanged || $activeChanged || $identityChanged;

        if ($sessionsRevoked) {
            $userSessions->revoke($user);
        }

        ActivityLog::record('user.updated', $user, [
            'username' => $user->username,
            'email' => $user->email,
            'old_role' => $oldRole,
            'new_role' => $user->role,
            'old_active' => $oldActive,
            'new_active' => $user->is_active,
            'sessions_revoked' => $sessionsRevoked,
        ]);

        return redirect()
            ->route('security.index')
            ->with('success', 'Benutzer wurde aktualisiert.');
    }

    public function destroy(
        User $user,
        UserSessionService $userSessions
    ): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return redirect()
                ->route('security.index')
                ->with('error', 'Du kannst deinen eigenen Account nicht löschen.');
        }

        if ($this->isLastActiveAdmin($user)) {
            return redirect()
                ->route('security.index')
                ->with('error', 'Der letzte aktive Admin darf nicht gelöscht werden.');
        }

        $email = $user->email;
        $role = $user->role;

        $userSessions->revoke($user);

        ActivityLog::record('user.deleted', $user, [
            'email' => $email,
            'role' => $role,
        ]);

        $user->delete();

        return redirect()
            ->route('security.index')
            ->with('success', 'Benutzer wurde gelöscht.');
    }

    private function wouldRemoveLastActiveAdmin(User $user, array $data): bool
    {
        if (! $user->isAdmin() || ! $user->is_active) {
            return false;
        }

        $staysActiveAdmin = ($data['role'] ?? null) === User::ROLE_ADMIN
            && (bool) ($data['is_active'] ?? false);

        if ($staysActiveAdmin) {
            return false;
        }

        return User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->where('id', '!=', $user->id)
            ->doesntExist();
    }

    private function isLastActiveAdmin(User $user): bool
    {
        if (! $user->isAdmin() || ! $user->is_active) {
            return false;
        }

        return User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->where('id', '!=', $user->id)
            ->doesntExist();
    }

    private function normalizeUsername(Request $request): void
    {
        $username = $request->input('username');

        if (is_string($username)) {
            $request->merge([
                'username' => strtolower(trim($username)),
            ]);
        }
    }

    private function roles(): array
    {
        return User::ROLE_LABELS;
    }
}
