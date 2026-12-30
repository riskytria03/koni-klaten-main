<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Atlet;
use App\Models\CabangOlahraga;
use App\Models\CustomField;
use App\Support\AccountProvisioner;
use App\Support\CustomFields\CustomFieldManager;
use App\Support\ProfileChanges\ProfileChangeFileManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AtletController extends Controller
{
    /**
     * Daftar atlet.
     */
    public function index(Request $request): View
    {
        $query = Atlet::with('cabangOlahraga');

        $search = trim((string) $request->query('q', ''));
        $status = $request->query('status', '');
        $caborId = $request->query('cabor_id', '');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                    ->orWhere('nik', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('no_telepon', 'like', "%{$search}%")
                    ->orWhereHas('cabangOlahraga', function ($cabor) use ($search) {
                        $cabor->where('nama', 'like', "%{$search}%")
                            ->orWhere('singkatan', 'like', "%{$search}%");
                    });
            });
        }

        if (in_array($status, ['aktif', 'nonaktif'], true)) {
            $query->where('status', $status);
        }

        if ($caborId !== '' && ctype_digit((string) $caborId)) {
            $query->where('cabang_olahraga_id', $caborId);
        }

        $atlets = $query
            ->orderBy('nama_lengkap')
            ->paginate(10)
            ->withQueryString();

        $total = Atlet::count();

        $aktif = Atlet::where('status', 'aktif')->count();

        $nonaktif = Atlet::where('status', 'nonaktif')->count();

        $cabors = CabangOlahraga::orderBy('nama')->get();

        return view('admin.atlet.index', compact(
            'atlets',
            'cabors',
            'search',
            'status',
            'caborId',
            'total',
            'aktif',
            'nonaktif'
        ));
    }

    /**
     * Form tambah atlet.
     */
    public function create(): View
    {
        $cabors = CabangOlahraga::where('status', 'aktif')
            ->orderBy('nama')
            ->get();

        return view('admin.atlet.create', [
            'atlet' => new Atlet,
            'cabors' => $cabors,
            'customFields' => app(CustomFieldManager::class)->activeFields('atlet'),
        ]);
    }

    /**
     * Simpan atlet baru.
     */
    public function store(Request $request): RedirectResponse
    {
        $fieldManager = app(CustomFieldManager::class);
        $fileManager = app(ProfileChangeFileManager::class);
        $validated = $request->validate(array_merge([
            'cabang_olahraga_id' => [
                'required',
                'integer',
                Rule::exists('cabang_olahraga', 'id')->where('status', 'aktif'),
            ],
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'nik' => ['required', 'regex:/^[0-9]{16}$/', Rule::unique('atlets', 'nik')],
            'jenis_kelamin' => ['required', Rule::in(['L', 'P'])],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['required', 'date', 'before_or_equal:today'],
            'alamat' => ['nullable', 'string', 'max:2000'],
            'no_telepon' => ['nullable', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], $fieldManager->validationRules('atlet')));
        $validated['custom_data'] = $fieldManager->validatedValues($request, 'atlet');

        $photoPath = null;
        $documentChanges = null;
        if ($request->hasFile('foto')) {
            $photoPath = $request->file('foto')->store('atlet', 'public');
            $validated['foto_path'] = $photoPath;
        }

        unset($validated['foto']);

        try {
            DB::transaction(function () use ($validated, &$atlet, &$documentChanges, $fileManager, $request) {
                $atlet = Atlet::create($validated);
                $documentChanges = $fileManager->storeProfileDocuments(
                    $request,
                    'atlet',
                    (int) $atlet->id,
                    $validated['custom_data']
                );
                $atlet->update([
                    'custom_data' => $documentChanges['custom_data'],
                ]);

                $user = AccountProvisioner::create(
                    $atlet->nama_lengkap,
                    $atlet->email,
                    'atlet',
                    null,
                    $atlet->status === 'aktif',
                    $atlet->tanggal_lahir->format('dmY'),
                );

                $atlet->user()->associate($user);
                $atlet->save();
            });
        } catch (Throwable $exception) {
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }
            if ($documentChanges !== null) {
                $fileManager->deletePaths(array_merge(
                    $documentChanges['temporary_paths'],
                    $documentChanges['permanent_paths']
                ));
            }
            throw $exception;
        }

        $fileManager->deletePaths($documentChanges['temporary_paths']);

        return redirect()
            ->route('admin.atlet.index')
            ->with('success', 'Data dan akun atlet berhasil dibuat. Gunakan NIK dan tanggal lahir (DDMMYYYY) untuk login pertama, lalu ganti password.');
    }

    /**
     * Form edit atlet.
     */
    public function edit(Atlet $atlet): View
    {
        $cabors = CabangOlahraga::orderBy('nama')->get();

        return view('admin.atlet.edit', [
            'atlet' => $atlet,
            'cabors' => $cabors,
            'customFields' => app(CustomFieldManager::class)->activeFields('atlet'),
        ]);
    }

    /**
     * Detail data atlet.
     */
    public function show(Request $request, Atlet $atlet): View
    {
        $routePrefix = $this->authorizeAtletRead($request, $atlet);
        $atlet->load('cabangOlahraga');
        $customData = $atlet->custom_data ?? [];
        $customData = is_array($customData) ? $customData : [];
        $customFields = CustomField::query()
            ->forEntity('atlet')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $downloadableDocuments = [];
        $documentPrefix = sprintf('profile-documents/atlet/%d/', $atlet->id);

        foreach ($customFields->where('type', 'file') as $field) {
            $path = $customData[$field->field_key] ?? null;

            if (
                is_string($path)
                && str_starts_with($path, $documentPrefix)
                && Storage::disk('local')->exists($path)
            ) {
                $downloadableDocuments[$field->field_key] = true;
            }
        }

        return view('admin.atlet.show', compact(
            'atlet',
            'customData',
            'customFields',
            'downloadableDocuments',
            'routePrefix'
        ));
    }

    /**
     * Unduh dokumen privat yang terhubung ke profil atlet.
     */
    public function downloadDocument(
        Request $request,
        Atlet $atlet,
        string $field
    ): StreamedResponse {
        $this->authorizeAtletRead($request, $atlet);

        $customField = CustomField::query()
            ->forEntity('atlet')
            ->where('field_key', $field)
            ->where('type', 'file')
            ->firstOrFail();
        $path = data_get($atlet->custom_data ?? [], $field);
        $documentPrefix = sprintf('profile-documents/atlet/%d/', $atlet->id);
        $disk = Storage::disk('local');

        abort_unless(
            is_string($path)
            && str_starts_with($path, $documentPrefix)
            && $disk->exists($path),
            404
        );

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return $disk->download(
            $path,
            Str::slug($customField->label).'.'.$extension
        );
    }

    private function authorizeAtletRead(Request $request, Atlet $atlet): string
    {
        $user = $request->user();
        $routeName = $request->route()?->getName() ?? '';

        if (str_starts_with($routeName, 'staff.')) {
            abort_unless($user?->hasRole('staff_koni'), 403);

            return 'staff';
        }

        if (str_starts_with($routeName, 'cabor.')) {
            abort_unless($user?->hasRole('admin_cabor'), 403);
            abort_unless(
                $user->cabang_olahraga_id !== null
                && (int) $user->cabang_olahraga_id === (int) $atlet->cabang_olahraga_id,
                404
            );

            return 'cabor';
        }

        abort_unless($user?->hasAnyRole(['admin_koni', 'ketua_koni']), 403);

        return 'admin';
    }

    /**
     * Update data atlet.
     */
    public function update(
        Request $request,
        Atlet $atlet
    ): RedirectResponse {
        $hadAccount = $atlet->user_id !== null;
        $emailUnique = Rule::unique('users', 'email');
        if ($atlet->user_id) {
            $emailUnique->ignore($atlet->user_id);
        }
        $nikUnique = Rule::unique('atlets', 'nik')
            ->ignore($atlet->id);

        $fieldManager = app(CustomFieldManager::class);
        $fileManager = app(ProfileChangeFileManager::class);
        $existingCustomData = $atlet->custom_data ?? [];
        $validated = $request->validate(array_merge([
            'cabang_olahraga_id' => ['required', 'integer', 'exists:cabang_olahraga,id'],
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'nik' => [$hadAccount ? 'nullable' : 'required', 'regex:/^[0-9]{16}$/', $nikUnique],
            'jenis_kelamin' => ['required', Rule::in(['L', 'P'])],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => [$hadAccount ? 'nullable' : 'required', 'date', 'before_or_equal:today'],
            'alamat' => ['nullable', 'string', 'max:2000'],
            'no_telepon' => ['nullable', 'string', 'max:30'],
            'email' => [
                'required',
                'email',
                'max:255',
                $emailUnique,
            ],
            'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], $fieldManager->validationRules('atlet', $existingCustomData)));
        $validated['custom_data'] = $fieldManager->validatedValues($request, 'atlet', $existingCustomData);

        $photoPath = null;
        $documentChanges = null;
        if ($request->hasFile('foto')) {
            $photoPath = $request->file('foto')->store('atlet', 'public');
            $validated['foto_path'] = $photoPath;
        }
        unset($validated['foto']);

        $oldPhoto = $atlet->foto_path;

        try {
            DB::transaction(function () use ($atlet, &$validated, &$documentChanges, $fileManager, $request) {
                $documentChanges = $fileManager->storeProfileDocuments(
                    $request,
                    'atlet',
                    (int) $atlet->id,
                    $validated['custom_data']
                );
                $validated['custom_data'] = $documentChanges['custom_data'];
                $atlet->update($validated);

                $user = $atlet->user;
                if ($user) {
                    $user->update([
                        'name' => $atlet->nama_lengkap,
                        'email' => mb_strtolower(trim($atlet->email)),
                        'is_active' => $atlet->status === 'aktif',
                    ]);
                } else {
                    $user = AccountProvisioner::create(
                        $atlet->nama_lengkap,
                        $atlet->email,
                        'atlet',
                        null,
                        $atlet->status === 'aktif',
                        $atlet->tanggal_lahir->format('dmY'),
                    );
                    $atlet->user()->associate($user);
                    $atlet->save();
                }
            });
        } catch (Throwable $exception) {
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }
            if ($documentChanges !== null) {
                $fileManager->deletePaths(array_merge(
                    $documentChanges['temporary_paths'],
                    $documentChanges['permanent_paths']
                ));
            }
            throw $exception;
        }

        $fileManager->deletePaths(array_merge(
            $documentChanges['temporary_paths'],
            $documentChanges['old_paths']
        ));

        if ($photoPath && $oldPhoto) {
            Storage::disk('public')->delete($oldPhoto);
        }

        $successMessage = $hadAccount
            ? 'Data atlet dan akun login berhasil diperbarui.'
            : 'Data dan akun atlet berhasil dibuat. Gunakan NIK dan tanggal lahir (DDMMYYYY) untuk login pertama, lalu ganti password.';

        return redirect()
            ->route('admin.atlet.index')
            ->with('success', $successMessage);
    }

    /**
     * Hapus atlet.
     */
    public function destroy(Atlet $atlet): RedirectResponse
    {
        if ($atlet->foto_path) {
            Storage::disk('public')->delete($atlet->foto_path);
        }

        $atlet->user?->update(['is_active' => false]);
        $atlet->delete();

        return redirect()
            ->route('admin.atlet.index')
            ->with('success', 'Data atlet berhasil dihapus.');
    }
}
