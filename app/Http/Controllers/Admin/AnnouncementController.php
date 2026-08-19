<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateAnnouncementRequest;
use App\Models\Announcement;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function edit(): View
    {
        return view('admin.announcement.edit', [
            'announcement' => Announcement::current(),
        ]);
    }

    public function update(UpdateAnnouncementRequest $request): RedirectResponse
    {
        $announcement = Announcement::current();

        $announcement->fill($request->validated());
        $announcement->is_active = $request->boolean('is_active');
        $announcement->require_consent = $request->boolean('require_consent');
        // Bump on every save so a session that already dismissed the prior
        // content sees the popup again, see Announcement's version column.
        $announcement->version++;
        $announcement->save();

        AuditLog::record(
            $request->user(),
            'announcement.updated',
            $announcement->is_active ? 'active, version '.$announcement->version : 'inactive, version '.$announcement->version,
        );

        return redirect()->route('admin.announcement.edit')->with('status', 'Announcement saved.');
    }
}
