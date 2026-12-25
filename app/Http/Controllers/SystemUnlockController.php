<?php

namespace App\Http\Controllers;

use App\Support\SystemLock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SystemUnlockController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if (! SystemLock::isLocked()) {
            return redirect()->route('landing');
        }

        return view('system-unlock', [
            'token' => (string) $request->query('token', ''),
            'reason' => SystemLock::reason(),
        ]);
    }

    public function unlock(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'min:10', 'max:128'],
        ]);

        if (! SystemLock::verifyBypassToken($validated['token'])) {
            return back()->withErrors([
                'token' => 'Invalid emergency unlock token.',
            ]);
        }

        SystemLock::unlock($request->user()?->id);

        return redirect()->route('landing')->with('status', 'System operations have been safely restored.');
    }
}
