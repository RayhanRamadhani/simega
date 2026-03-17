<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ProfileController extends Controller
{
    public function update(Request $request)
    {
        $user = Auth::user();

        $request->validate([
            'firstname' => 'required',
            'lastname' => 'required',
            'username' => 'required',
            'photo' => 'nullable|image|max:2048',
            'address' => 'required',
        ]);

        // Proses username: hapus spasi dan ubah ke huruf kecil
        $cleanUsername = Str::lower(
            Str::replace(' ', '', $request->username)
        );

        if ($request->hasFile('photo')) {
            $path = $request->file('photo')->store('images', 'public');
            $user->photo = '/storage/' . $path;
        }

        // Update user dengan data yang sudah diproses
        $user->update([
            'firstname' => $request->firstname,
            'lastname' => $request->lastname,
            'address' => $request->address,
            'username' => $cleanUsername, // Gunakan username yang sudah dibersihkan
        ]);

        return redirect()->back()->with('success', 'Profil berhasil diperbarui.');
    }

    function show()
    {
        return view('profile');
    }
}
