<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SchoolSettingRequest;
use App\Models\SchoolSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SchoolSettingController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->hasRole(UserRole::Admin->value), 403);

        return Inertia::render('Admin/Settings/Index', [
            'setting' => SchoolSetting::current(),
        ]);
    }

    public function update(SchoolSettingRequest $request): RedirectResponse
    {
        $setting = SchoolSetting::current();
        $setting->update($request->validated());

        return back()->with('status', 'Pengaturan sekolah berhasil diperbarui.');
    }
}
