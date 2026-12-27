<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\ActivityLogPresenter;
use App\Support\ListFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class SecurityController extends Controller
{
    public function index(Request $request): View
    {
        $action = trim((string) $request->query('action'));
        $entity = trim((string) $request->query('entity'));
        $userId = trim((string) $request->query('user_id'));

        $period = ListFilters::periodKey($request->query('period'));

        $logs = ActivityLog::query()
            ->with('user')
            // Suche nach dem deutschen Text („Angebot erstellt“) oder dem gespeicherten Schlüssel.
            ->when($action !== '', fn ($query) => $query->where(fn ($subQuery) => $subQuery
                ->where('action', 'like', "%{$action}%")
                ->orWhereIn('action', ActivityLogPresenter::actionsMatching($action))))
            ->when($period !== '', fn ($query) => ListFilters::period($query, $period))
            ->when($entity !== '', fn ($query) => $query->where('entity', $entity))
            ->when($userId !== '', fn ($query) => $query->where('user_id', $userId))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $users = User::query()
            ->orderByRaw("CASE role WHEN 'admin' THEN 1 WHEN 'manager' THEN 2 WHEN 'warehouse' THEN 3 WHEN 'sales' THEN 4 ELSE 99 END")
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $entities = ActivityLog::query()
            ->whereNotNull('entity')
            ->distinct()
            ->orderBy('entity')
            ->pluck('entity');

        return view('pages.security.index', [
            'logs' => $logs,
            'logRows' => app(ActivityLogPresenter::class)->present($logs->getCollection()),
            'userList' => $userList = $this->filteredUsers($request, $users),
            'userFilters' => $userList['filters'],
            'statusCounts' => $userList['counts'],
            'users' => $users,
            'entities' => $entities,
            'filters' => [
                'action' => $action,
                'entity' => $entity,
                'user_id' => $userId,
                'period' => $period,
            ],
        ]);
    }

    /** Suche, Rolle und Status der Benutzerliste. */
    private function filteredUsers(Request $request, Collection $users): array
    {
        $search = trim((string) $request->query('search'));
        $field = (string) $request->query('search_field', 'all');
        $field = in_array($field, ['name', 'username', 'email'], true) ? $field : 'all';
        $exact = $request->boolean('exact');
        $role = (string) $request->query('role');
        $role = array_key_exists($role, User::ROLE_LABELS) ? $role : '';
        $status = (string) $request->query('status');
        $status = in_array($status, ['active', 'inactive'], true) ? $status : '';
        $needle = mb_strtolower($search);

        $matching = $users
            ->when($search !== '', fn (Collection $items) => $items->filter(function (User $user) use ($field, $needle, $exact): bool {
                $values = $field === 'all' ? [$user->name, $user->username, $user->email] : [$user->{$field}];

                return collect($values)->contains(fn ($value) => $exact
                    ? mb_strtolower((string) $value) === $needle
                    : str_contains(mb_strtolower((string) $value), $needle));
            }))
            ->when($role !== '', fn (Collection $items) => $items->where('role', $role));

        $active = $matching->filter(fn (User $user) => (bool) $user->is_active);

        return [
            'rows' => match ($status) {
                'active' => $active->values(),
                'inactive' => $matching->reject(fn (User $user) => (bool) $user->is_active)->values(),
                default => $matching->values(),
            },
            'filters' => compact('search', 'field', 'exact', 'role', 'status'),
            'counts' => ['active' => $active->count(), 'inactive' => $matching->count() - $active->count()],
        ];
    }
}
