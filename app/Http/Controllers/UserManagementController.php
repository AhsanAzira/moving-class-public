<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Whatsapp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canManageAccess(), 403);
        $requests = DB::table('account_access_requests')
            ->leftJoin('users as requester', 'account_access_requests.requested_by', '=', 'requester.id')
            ->leftJoin('users as reviewer', 'account_access_requests.reviewed_by', '=', 'reviewer.id')
            ->leftJoin('prodi', 'account_access_requests.id_prodi', '=', 'prodi.id_prodi')
            ->orderByDesc('account_access_requests.created_at')
            ->limit(100)
            ->get([
                'account_access_requests.id',
                'account_access_requests.name',
                'account_access_requests.email',
                'account_access_requests.role',
                'account_access_requests.id_prodi',
                'account_access_requests.requested_by',
                'account_access_requests.status',
                'account_access_requests.reviewed_by',
                'account_access_requests.reviewed_at',
                'account_access_requests.created_at',
                DB::raw('COALESCE(account_access_requests.requested_by_name, requester.name) as requester_name'),
                DB::raw('COALESCE(account_access_requests.requested_by_email, requester.email) as requester_email'),
                DB::raw('COALESCE(account_access_requests.reviewed_by_name, reviewer.name) as reviewer_name'),
                DB::raw('COALESCE(account_access_requests.reviewed_by_email, reviewer.email) as reviewer_email'),
                'prodi.nama_prodi',
            ]);

        $prodi    = DB::table('prodi')->orderBy('nama_prodi')->get(['id_prodi', 'nama_prodi']);
        $accounts = DB::table('users')
            ->leftJoin('prodi', 'users.id_prodi', '=', 'prodi.id_prodi')
            ->whereIn('users.role', ['admin_akademik', 'admin_prodi'])
            ->orderBy('users.role')
            ->orderBy('users.name')
            ->get([
                'users.id',
                'users.name',
                'users.email',
                'users.role',
                'users.id_prodi',
                'users.is_main_admin',
                'prodi.nama_prodi',
            ]);
        $contacts = DB::table('narahubung')->get(['scope_key', 'no_hp'])->keyBy('scope_key');
        $accounts->each(function (object $account) use ($contacts): void {
            $scopeKey = $account->is_main_admin || strcasecmp($account->email, User::MAIN_ADMIN_EMAIL) === 0
                ? 'academic'
                : "prodi:{$account->id_prodi}";
            $account->no_hp = $contacts->get($scopeKey)?->no_hp;
        });

        return view('admin.users.index', [
            'prodi'    => $prodi,
            'requests' => $requests,
            'accounts' => $accounts,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canManageAccess(), 403);
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'email'    => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
            ],
            'id_prodi' => ['required', 'integer', 'exists:prodi,id_prodi'],
            'no_hp'    => ['required', 'string', 'max:30', 'regex:/^[0-9+().\\s-]+$/'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'email.unique'       => 'Email tersebut sudah digunakan oleh akun yang aktif.',
            'id_prodi.required'  => 'Pilih program studi untuk akun admin prodi.',
            'no_hp.regex'        => 'Nomor WhatsApp hanya boleh berisi angka dan tanda pemisah nomor.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'password.min'       => 'Kata sandi harus terdiri dari minimal 8 karakter.',
        ]);

        $this->validateWhatsappNumber($data['no_hp']);

        DB::transaction(function () use ($data, $request): void {
            $email   = strtolower(trim($data['email']));
            $actor   = $request->user();
            $idProdi = (int) $data['id_prodi'];
            $this->lockQuota(false, $idProdi);

            $this->ensureCapacity($idProdi);

            $role     = 'admin_prodi';
            $password = Hash::make($data['password']);
            User::query()->create([
                'name'     => trim($data['name']),
                'email'    => $email,
                'password' => $password,
                'role'     => $role,
                'id_prodi' => $idProdi,
            ]);

            DB::table('account_access_requests')->insert([
                'name'               => trim($data['name']),
                'email'              => $email,
                'role'               => $role,
                'id_prodi'           => $idProdi,
                'password'           => '',
                'requested_by'       => $actor->id,
                'requested_by_name'  => $actor->name,
                'requested_by_email' => $actor->email,
                'status'             => 'created',
                'reviewed_by'        => $actor->id,
                'reviewed_by_name'   => $actor->name,
                'reviewed_by_email'  => $actor->email,
                'reviewed_at'        => now(),
                'created_at'         => now(),
                'updated_at'         => now(),
            ]);

            $this->saveAccountContact($idProdi, trim($data['no_hp']));
        });

        return redirect()
            ->route('admin.users')
            ->with('success', 'Akun baru berhasil ditambahkan dan langsung aktif.');
    }

    public function update(Request $request, int $userId): RedirectResponse
    {
        abort_unless($request->user()->canManageAccess(), 403);
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        DB::transaction(function () use ($request, $userId): void {
            $account = User::query()->whereKey($userId)->lockForUpdate()->first();
            abort_unless($account && in_array($account->role, ['admin_akademik', 'admin_prodi'], true), 404);

            $isMainAdmin  = $account->isMainAdmin();
            $programRules = $isMainAdmin
                ? ['prohibited']
                : ['required', 'integer', 'exists:prodi,id_prodi'];
            $data = $request->validate([
                'name'     => ['required', 'string', 'max:255'],
                'email'    => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($account->id)],
                'id_prodi' => $programRules,
                'no_hp'    => ['required', 'string', 'max:30', 'regex:/^[0-9+().\\s-]+$/'],
                'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            ], [
                'no_hp.regex'        => 'Nomor WhatsApp hanya boleh berisi angka dan tanda pemisah nomor.',
                'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
                'password.min'       => 'Kata sandi harus terdiri dari minimal 8 karakter.',
            ]);
            $this->validateWhatsappNumber($data['no_hp']);

            $oldProgramId = $isMainAdmin ? null : ($account->id_prodi === null ? null : (int) $account->id_prodi);
            $newProgramId = $isMainAdmin ? null : (int) $data['id_prodi'];
            if ($newProgramId !== null) {
                $this->lockQuota(false, $newProgramId);
                $this->ensureCapacity($newProgramId, excludeUserId: $account->id);
            }

            $account->name  = trim($data['name']);
            $account->email = strtolower(trim($data['email']));
            if (! $isMainAdmin) {
                $account->id_prodi = $newProgramId;
            } else {
                $account->is_main_admin = true;
            }
            if (! empty($data['password'])) {
                $account->password = Hash::make($data['password']);
            }
            $account->save();

            $actor     = $request->user();
            $updatedAt = now();
            DB::table('account_access_requests')->insert([
                'name'               => $account->name,
                'email'              => $account->email,
                'role'               => $account->role,
                'id_prodi'           => $account->id_prodi,
                'password'           => '',
                'requested_by'       => $actor->id,
                'requested_by_name'  => $actor->name,
                'requested_by_email' => $actor->email,
                'status'             => 'updated',
                'reviewed_by'        => null,
                'reviewed_at'        => null,
                'created_at'         => $updatedAt,
                'updated_at'         => $updatedAt,
            ]);

            if ($oldProgramId !== null && $oldProgramId !== $newProgramId) {
                DB::table('narahubung')->where('scope_key', "prodi:{$oldProgramId}")->delete();
            }
            $this->saveAccountContact($newProgramId, trim($data['no_hp']), $isMainAdmin);
        });

        return redirect()->route('admin.users')->with('success', 'Akun berhasil diperbarui.');
    }

    public function destroy(Request $request, int $userId): RedirectResponse
    {
        abort_unless($request->user()->canManageAccess(), 403);

        DB::transaction(function () use ($request, $userId): void {
            $account = User::query()->whereKey($userId)->lockForUpdate()->first();
            abort_unless($account, 404);

            abort_if(
                (int) $account->id === (int) $request->user()->id
                || $account->isMainAdmin()
                || ! in_array($account->role, ['admin_akademik', 'admin_prodi'], true),
                403,
                'Akun utama, akun Anda sendiri, atau akun non-admin tidak dapat dihapus dari sini.'
            );

            DB::table('account_access_requests')
                ->where('requested_by', $account->id)
                ->where('status', 'pending')
                ->update([
                    'status'            => 'cancelled',
                    'password'          => '',
                    'reviewed_by'       => $request->user()->id,
                    'reviewed_by_name'  => $request->user()->name,
                    'reviewed_by_email' => $request->user()->email,
                    'reviewed_at'       => now(),
                    'updated_at'        => now(),
                ]);

            $deletedAt = now();
            DB::table('account_access_requests')->insert([
                'name'              => $account->name,
                'email'             => $account->email,
                'role'              => $account->role,
                'id_prodi'          => $account->id_prodi,
                'password'          => '',
                'requested_by'      => null,
                'status'            => 'deleted',
                'reviewed_by'       => $request->user()->id,
                'reviewed_by_name'  => $request->user()->name,
                'reviewed_by_email' => $request->user()->email,
                'reviewed_at'       => $deletedAt,
                'created_at'        => $deletedAt,
                'updated_at'        => $deletedAt,
            ]);

            $account->delete();

            if ($account->id_prodi !== null) {
                DB::table('narahubung')->where('scope_key', "prodi:{$account->id_prodi}")->delete();
            }
        });

        return redirect()->route('admin.users')->with(
            'success',
            'Akun berhasil dihapus. Riwayat pengajuan, persetujuan, dan penghapusan telah disimpan.'
        );
    }

    private function ensureCapacity(
        ?int $idProdi,
        ?int $excludeUserId = null,
    ): void {
        $activeAccounts = User::query()
            ->whereIn('role', ['admin_akademik', 'admin_prodi'])
            ->where('id_prodi', $idProdi)
            ->when($excludeUserId !== null, fn($query) => $query->where('id', '<>', $excludeUserId))
            ->count();

        if ($activeAccounts >= 1) {
            throw ValidationException::withMessages([
                'id_prodi' => 'Program studi tersebut sudah memiliki satu akun admin.',
            ]);
        }
    }

    private function validateWhatsappNumber(string $phone): void
    {
        if (! Whatsapp::normalize($phone)) {
            throw ValidationException::withMessages([
                'no_hp' => 'Masukkan nomor WhatsApp yang valid, minimal 10 digit.',
            ]);
        }
    }

    private function saveAccountContact(?int $idProdi, string $phone, bool $isMainAdmin = false): void
    {
        $scopeKey    = $isMainAdmin ? 'academic' : "prodi:{$idProdi}";
        $existing    = DB::table('narahubung')->where('scope_key', $scopeKey)->exists();
        $contactData = [
            'id_prodi'   => $idProdi,
            'nama'       => $isMainAdmin ? 'Narahubung Akademik' : 'Narahubung Prodi',
            'no_hp'      => $phone,
            'updated_at' => now(),
        ];

        if ($existing) {
            DB::table('narahubung')->where('scope_key', $scopeKey)->update($contactData);
        } else {
            DB::table('narahubung')->insert([
                'scope_key'  => $scopeKey,
                ...$contactData,
                'created_at' => now(),
            ]);
        }
    }

    private function lockQuota(bool $isAcademic, ?int $idProdi): void
    {
        if ($isAcademic) {
            $mainAdmin = User::query()
                ->where(function ($query): void {
                    $query->where('is_main_admin', true)
                        ->orWhere('email', User::MAIN_ADMIN_EMAIL);
                })
                ->lockForUpdate()
                ->first();

            if (! $mainAdmin) {
                throw ValidationException::withMessages([
                    'account_type' => 'Kuota akun Akademik tidak dapat diperiksa karena akun admin utama belum tersedia.',
                ]);
            }

            return;
        }

        $programStudy = DB::table('prodi')
            ->where('id_prodi', $idProdi)
            ->lockForUpdate()
            ->first();

        if (! $programStudy) {
            throw ValidationException::withMessages([
                'id_prodi' => 'Program studi akun yang diminta sudah tidak tersedia.',
            ]);
        }
    }
}
