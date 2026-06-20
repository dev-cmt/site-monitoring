<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AiAgentController extends Controller
{
    public function index()
    {
        $settings = getSettings();
        return view('backend.aiagent.index', compact('settings'));
    }

    public function update(Request $request)
    {
        $request->validate([
            'ai_agent_api_key' => 'nullable|string',
            'ai_agent_model' => 'nullable|string',
        ]);

        // Update settings
        $settings = getSettings();
        $settings->ai_agent_api_key = $request->input('ai_agent_api_key');
        $settings->ai_agent_model = $request->input('ai_agent_model');
        $settings->save();

        return redirect()->route('aiagent.settings.index')->with('success', 'AI Agent settings updated successfully.');
    }

}
