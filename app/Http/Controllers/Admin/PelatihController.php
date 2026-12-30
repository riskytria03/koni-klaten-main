<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CabangOlahraga;
use App\Models\Pelatih;
use App\Support\AccountProvisioner;
use App\Support\CustomFields\CustomFieldManager;
use App\Support\ProfileChanges\ProfileChangeFileManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class PelatihController extends Controller
{
    /**
     * Daftar pelatih.
     */
    public function index(Request $request): View
    {
        $query = Pelatih::with('cabangOlahraga');

        $search = trim((string) $request->query('q', ''));
        $status = $request->query('status', '');
        $caborId = $request->query('cabor_id', '');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('no_telepon', 'like', "%{$search}%")
                    ->orWhere('spesialisasi', 'like', "%{$search}%")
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

        $pelatihs = $query
            ->orderBy('nama_lengkap')
            ->paginate(10)
            ->withQueryString();

        $total = Pelatih::count();

        $aktif = Pelatih::where('status', 'aktif')->count();

        $nonaktif = Pelatih::where('status', 'nonaktif')->count();

        $cabors = CabangOlahraga::orderBy('nama')->get();

        return view('admin.pelatih.index', compact(
            'pelatihs',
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
     * Form tambah pelatih.
     */
    public function create(): View
    {
        $cabors = CabangOlahraga::where('status', 'aktif')
            ->orderBy('nama')
            ->get();

        return view('admin.pelatih.create', [
            'pelatih' => new Pelatih,
            'cabors' => $cabors,
            'customFields' => app(CustomFieldManager::class)->activeFields('pelatih'),
        ]);
    }

    /**
     * Simpan pelatih baru.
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
            'jenis_kelamin' => ['required', Rule::in(['L', 'P'])],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['nullable', 'date', 'before_or_equal:today'],
            'alamat' => ['nullable', 'string', 'max:2000'],
            'no_telepon' => ['nullable', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'pendidikan_terakhir' => ['nullable', 'string', 'max:150'],
            'spesialisasi' => ['nullable', 'string', 'max:150'],
            'sertifikasi' => ['nullable', 'string', 'max:5000'],
            'pengalaman_tahun' => ['nullable', 'integer', 'min:0', 'max:60'],
            'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], $fieldManager->validationRules('pelatih')));
        $validated['custom_data'] = $fieldManager->validatedValues($request, 'pelatih');

        $photoPath = null;
        $documentChanges = null;
        if ($request->hasFile('foto')) {
            $photoPath = $request->file('foto')->store('pelatih', 'public');
            $validated['foto_path'] = $photoPath;
        }
        unset($validated['foto']);

        try {
            DB::transaction(function () use ($validated, &$pelatih, &$documentChanges, $fileManager, $request) {
                $pelatih = Pelatih::create($validated);
                $documentChanges = $fileManager->storeProfileDocuments(
                    $request,
                    'pelatih',
                    (int) $pelatih->id,
                    $validated['custom_data']
                );
                $pelatih->update([
                    'custom_data' => $documentChanges['custom_data'],
                ]);

                $user = AccountProvisioner::create(
                    $pelatih->nama_lengkap,
                    $pelatih->email,
                    'pelatih',
                    null,
                    $pelatih->status === 'aktif',
                );

                $pelatih->user()->associate($user);
                $pelatih->save();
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
            ->route('admin.pelatih.index')
            ->with('success', 'Data pelatih dan akun login berhasil dibuat. Login: '.$validated['email'].'. Password awal: '.config('account_defaults.passwords.pelatih').'.');
    }

    /**
     * Form edit pelatih.
     */
    public function edit(Pelatih $pelatih): View
    {
        $cabors = CabangOlahraga::orderBy('nama')->get();

        return view('admin.pelatih.edit', [
            'pelatih' => $pelatih,
            'cabors' => $cabors,
            'customFields' => app(CustomFieldManager::class)->activeFields('pelatih'),
        ]);
    }

    /**
     * Update data pelatih.
     */
    public function update(
        Request $request,
        Pelatih $pelatih
    ): RedirectResponse {
        $hadAccount = $pelatih->user_id !== null;
        $emailUnique = Rule::unique('users', 'email');
        if ($pelatih->user_id) {
            $emailUnique->ignore($pelatih->user_id);
        }

        $fieldManager = app(CustomFieldManager::class);
        $fileManager = app(ProfileChangeFileManager::class);
        $existingCustomData = $pelatih->custom_data ?? [];
        $validated = $request->validate(array_merge([
            'cabang_olahraga_id' => ['required', 'integer', 'exists:cabang_olahraga,id'],
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'jenis_kelamin' => ['required', Rule::in(['L', 'P'])],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['nullable', 'date', 'before_or_equal:today'],
            'alamat' => ['nullable', 'string', 'max:2000'],
            'no_telepon' => ['nullable', 'string', 'max:30'],
            'email' => [
                'required',
                'email',
                'max:255',
                $emailUnique,
            ],
            'pendidikan_terakhir' => ['nullable', 'string', 'max:150'],
            'spesialisasi' => ['nullable', 'string', 'max:150'],
            'sertifikasi' => ['nullable', 'string', 'max:5000'],
            'pengalaman_tahun' => ['nullable', 'integer', 'min:0', 'max:60'],
            'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], $fieldManager->validationRules('pelatih', $existingCustomData)));
        $validated['custom_data'] = $fieldManager->validatedValues($request, 'pelatih', $existingCustomData);

        $photoPath = null;
        $documentChanges = null;
        if ($request->hasFile('foto')) {
            $photoPath = $request->file('foto')->store('pelatih', 'public');
            $validated['foto_path'] = $photoPath;
        }
        unset($validated['foto']);

        $oldPhoto = $pelatih->foto_path;

        try {
            DB::transaction(function () use ($pelatih, &$validated, &$documentChanges, $fileManager, $request) {
                $documentChanges = $fileManager->storeProfileDocuments(
                    $request,
                    'pelatih',
                    (int) $pelatih->id,
                    $validated['custom_data']
                );
                $validated['custom_data'] = $documentChanges['custom_data'];
                $pelatih->update($validated);

                $user = $pelatih->user;
                if ($user) {
                    $user->update([
                        'name' => $pelatih->nama_lengkap,
                        'email' => mb_strtolower(trim($pelatih->email)),
                        'is_active' => $pelatih->status === 'aktif',
                    ]);
                } else {
                    $user = AccountProvisioner::create(
                        $pelatih->nama_lengkap,
                        $pelatih->email,
                        'pelatih',
                        null,
                        $pelatih->status === 'aktif',
                    );
                    $pelatih->user()->associate($user);
                    $pelatih->save();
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
            ? 'Data pelatih dan akun login berhasil diperbarui.'
            : 'Data pelatih dan akun login berhasil dibuat. Login: '.$validated['email'].'. Password awal: '.config('account_defaults.passwords.pelatih').'.';

        return redirect()
            ->route('admin.pelatih.index')
            ->with('success', $successMessage);
    }

    /**
     * Hapus pelatih.
     */
    public function destroy(Pelatih $pelatih): RedirectResponse
    {
        if ($pelatih->foto_path) {
            Storage::disk('public')->delete($pelatih->foto_path);
        }

        $pelatih->user?->update(['is_active' => false]);
        $pelatih->delete();

        return redirect()
            ->route('admin.pelatih.index')
            ->with('success', 'Data pelatih berhasil dihapus.');
    }
}
