<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class AccountThemeController extends Controller
{
    /** Speichert nur die Darstellung des angemeldeten Benutzers. */
    public function update(Request $request): Response|RedirectResponse
    {
        $data = $request->validate([
            'theme' => ['required', Rule::in(User::THEMES)],
        ]);

        // Ohne Model-Ereignisse und ohne updated_at: keine fachliche Änderung am Benutzerkonto.
        User::query()->whereKey($request->user()->getKey())->toBase()->update(['theme' => $data['theme']]);

        return $request->expectsJson() ? response()->noContent() : back();
    }
}
