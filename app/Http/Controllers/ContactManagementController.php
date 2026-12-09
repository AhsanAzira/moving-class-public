<?php
namespace App\Http\Controllers;

use App\Support\Whatsapp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ContactManagementController extends Controller
{
    public function index(Request $request): View | RedirectResponse
    {
        $user = $request->user();
        if ($user->canManageAccess()) {
            return redirect()->route('admin.users');
        }

        abort_unless($user->isProgramAdmin(), 403);

        $prodi = DB::table('prodi')
            ->where('id_prodi', $user->id_prodi)
            ->first(['id_prodi', 'nama_prodi']);
        $contact = DB::table('narahubung')
            ->where('scope_key', "prodi:{$user->id_prodi}")
            ->first(['no_hp']);

        return view('admin.contacts.index', compact('prodi', 'contact'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isProgramAdmin(), 403);

        $data = $request->validate([
            'no_hp' => ['required', 'string', 'max:30', 'regex:/^[0-9+().\\s-]+$/'],
        ], [
            'no_hp.regex' => 'Nomor WhatsApp hanya boleh berisi angka dan tanda pemisah nomor.',
        ]);

        if (! Whatsapp::normalize($data['no_hp'])) {
            throw ValidationException::withMessages([
                'no_hp' => 'Masukkan nomor WhatsApp yang valid, minimal 10 digit.',
            ]);
        }

        $scopeKey = "prodi:{$user->id_prodi}";
        DB::table('narahubung')->updateOrInsert(
            ['scope_key' => $scopeKey],
            [
                'id_prodi'   => $user->id_prodi,
                'nama'       => 'Narahubung Prodi',
                'no_hp'      => trim($data['no_hp']),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        return redirect()->route('admin.contacts')->with('success', 'Nomor narahubung berhasil disimpan.');
    }
}
