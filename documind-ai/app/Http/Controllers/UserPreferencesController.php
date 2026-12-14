<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserPreferencesController extends Controller
{
    public function show(Request $request)
    {
        return response()->json([
            'theme_preference' => $request->user()->theme_preference
                ?? 'light',
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'theme_preference' => [
                'required',
                'string',
                Rule::in(['light', 'dark', 'system']),
            ],
        ]);

        $user = $request->user();

        $user->forceFill([
            'theme_preference' => $validated['theme_preference'],
        ])->save();

        return response()->json([
            'message' => 'Appearance preference saved successfully.',
            'theme_preference' => $user->theme_preference,
        ]);
    }
}
