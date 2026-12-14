<?php

namespace App\Http\Controllers;

use App\Models\Dompet;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/** Menangani registrasi akun, login token, dan logout pengguna. */
class AuthController extends Controller
{
    /** Membuat akun, profil, dan dompet pengemudi dalam satu proses registrasi. */
    public function register(Request $request)
    {
        // 1. Validasi input dari frontend (tambahkan nomor_telepon dan alamat)
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|regex:/^(?=.*[A-Za-z])(?=.*\d).+$/',
            'nomor_telepon' => ['required', 'string', 'regex:/^[0-9]{8,15}$/'],
            'alamat' => 'required|string|max:255',
            'tanggal_lahir' => 'required|date',
        ], [
            'email.unique' => 'Email sudah digunakan.',
            'nomor_telepon.regex' => 'Nomor telepon 8 sampai 15 digit angka.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.regex' => 'Password harus mengandung huruf dan angka.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 422);
        }

        DB::beginTransaction();

        try {
            // Registrasi publik hanya membuat akun Driver. Akun Admin dan Operator
            // dikelola melalui proses administrasi yang terpisah.
            $prefix = 'DRV';

            // Generate ID otomatis (ADM, OPS, DRV) - format char(13)
            $lastUser = User::where('id_user', 'LIKE', "{$prefix}%")
                ->orderBy('id_user', 'desc')
                ->first();

            $nextNumber = 1;
            if ($lastUser) {
                $cleaned = preg_replace('/[^0-9]/', '', $lastUser->id_user);
                $nextNumber = ((int) $cleaned) + 1;
            }

            $paddedNumber = str_pad($nextNumber, 10, '0', STR_PAD_LEFT);
            $customId = "{$prefix}{$paddedNumber}";

            // 2. Simpan ke tabel Users
            $user = User::create([
                'id_user' => $customId,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'peran' => 'driver',
                'status_akun' => 'Aktif',
            ]);

            // 3. Simpan ke tabel User_Profile (dengan data lengkap)
            UserProfile::create([
                'id_user' => $user->id_user,
                'nama_lengkap' => $request->name,
                'nomor_telepon' => $request->nomor_telepon,
                'alamat' => $request->alamat,
                'tanggal_lahir' => $request->tanggal_lahir,
            ]);

            // 4. Buat Dompet Digital EVChargeHub otomatis (PRD 7.1)
            Dompet::firstOrCreate(
                ['id_user' => $user->id_user],
                ['saldo' => 0, 'saldo_hold' => 0, 'status_dompet' => 'Aktif']
            );

            DB::commit();

            return response()->json([
                'message' => 'Registrasi berhasil!',
                'user' => $user,
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            logger()->error('Registrasi driver gagal.', ['exception' => $e]);

            return response()->json([
                'message' => 'Terjadi kesalahan pada server.',
            ], 500);
        }
    }

    /** Memvalidasi kredensial dan menerbitkan token akses Sanctum. */
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Email atau password salah.',
            ], 401);
        }

        if ($user->status_akun !== 'Aktif') {
            return response()->json([
                'message' => 'Akun Anda tidak aktif. Hubungi admin.',
            ], 403);
        }

        // Hapus token lama supaya tidak menumpuk setiap kali login
        $user->tokens()->delete();

        $token = $user->createToken('web')->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil!',
            'token' => $token,
            'user' => $user->load('profile'),
        ]);
    }

    /** Menghapus token yang sedang dipakai agar sesi saat ini berakhir. */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Berhasil keluar.',
        ]);
    }
}
