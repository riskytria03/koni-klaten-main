<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DashboardSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class DashboardAppearanceController extends Controller
{
    public function edit(): View
    {
        return view('admin.pengaturan.tampilan-dashboard', [
            'settings' => DashboardSetting::current(),
            'dashboardOptions' => DashboardSetting::dashboardOptions(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'backdrop' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'dashboard_backdrops' => ['nullable', 'array:ketua_koni,sekretaris_koni,staff_koni,admin_cabor,atlet,pelatih,atlet_pelatih'],
            'dashboard_backdrops.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'overlay_opacity' => ['required', 'integer', 'min:15', 'max:85'],
            'background_position' => ['required', 'in:center,top,bottom'],
            'remove_backdrop' => ['nullable', 'boolean'],
            'remove_dashboard_backdrops' => ['nullable', 'array:ketua_koni,sekretaris_koni,staff_koni,admin_cabor,atlet,pelatih,atlet_pelatih'],
            'remove_dashboard_backdrops.*' => ['nullable', 'boolean'],
        ]);

        $settings = DashboardSetting::current();
        $dashboardBackdrops = $settings->dashboard_backdrops ?? [];
        $newPaths = [];
        $oldPaths = [];

        foreach (array_keys(DashboardSetting::dashboardOptions()) as $dashboard) {
            if ($dashboard === 'admin_koni') {
                continue;
            }

            $file = $request->file('dashboard_backdrops.'.$dashboard);
            $oldPath = $dashboardBackdrops[$dashboard] ?? null;

            if ($file) {
                $newPath = $file->store('dashboard-backdrops/'.$dashboard, 'public');

                if (! $newPath) {
                    foreach ($newPaths as $storedPath) {
                        Storage::disk('public')->delete($storedPath);
                    }

                    return back()->withInput()->withErrors([
                        'dashboard_backdrops.'.$dashboard => 'Gambar backdrop gagal disimpan. Silakan coba kembali.',
                    ]);
                }

                if ($oldPath) {
                    $oldPaths[] = $oldPath;
                }

                $dashboardBackdrops[$dashboard] = $newPath;
                $newPaths[] = $newPath;
            } elseif ($request->boolean('remove_dashboard_backdrops.'.$dashboard)) {
                if ($oldPath) {
                    $oldPaths[] = $oldPath;
                }

                unset($dashboardBackdrops[$dashboard]);
            }
        }

        $adminFile = $request->file('backdrop');
        $newAdminPath = null;
        $oldAdminPath = null;

        if ($adminFile) {
            $newAdminPath = $adminFile->store('dashboard-backdrops', 'public');

            if (! $newAdminPath) {
                foreach ($newPaths as $storedPath) {
                    Storage::disk('public')->delete($storedPath);
                }

                return back()->withInput()->withErrors([
                    'backdrop' => 'Gambar backdrop gagal disimpan. Silakan coba kembali.',
                ]);
            }

            $oldAdminPath = $settings->backdrop_path;
            $newPaths[] = $newAdminPath;
        } elseif ($request->boolean('remove_backdrop')) {
            $oldAdminPath = $settings->backdrop_path;
        }

        if ($oldAdminPath) {
            $oldPaths[] = $oldAdminPath;
        }

        $adminBackdropPath = $adminFile
            ? $newAdminPath
            : ($request->boolean('remove_backdrop') ? null : $settings->backdrop_path);

        try {
            $settings->update([
                'backdrop_path' => $adminBackdropPath,
                'dashboard_backdrops' => $dashboardBackdrops ?: null,
                'overlay_opacity' => $validated['overlay_opacity'],
                'background_position' => $validated['background_position'],
                'updated_by' => $request->user()->id,
            ]);
        } catch (Throwable $exception) {
            foreach ($newPaths as $storedPath) {
                Storage::disk('public')->delete($storedPath);
            }

            throw $exception;
        }

        $pathsStillUsed = array_filter([
            $adminBackdropPath,
            ...array_values($dashboardBackdrops),
        ]);

        foreach (array_unique($oldPaths) as $oldPath) {
            if (! in_array($oldPath, $pathsStillUsed, true)) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        return redirect()->route('admin.dashboard-appearance.edit')
            ->with('success', 'Tampilan dashboard berhasil diperbarui.');
    }
}
