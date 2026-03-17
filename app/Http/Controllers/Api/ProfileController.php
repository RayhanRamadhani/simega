<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProfileController extends BaseController
{
    /**
     * Menampilkan data profil pengguna
     */
    public function show(Request $request)
    {
        try {
            $user = $request->user();
            
            // Tambahkan field tambahan jika diperlukan
            $userData = $user->toArray();
            $userData['full_name'] = $user->firstname . ' ' . $user->lastname;
            
            return $this->successResponse('Profile retrieved successfully', $userData);
        } catch (\Exception $e) {
            return $this->errorResponse('Failed to retrieve profile: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Memperbarui profil pengguna
     */
    public function update(Request $request)
    {
        try {
            $user = $request->user();

            $validator = \Validator::make($request->all(), [
                'username' => [
                    Rule::unique('users')->ignore($user->id),
                ],
                'firstname' => 'string|max:100',
                'lastname' => 'string|max:100',
                'photo_base64' => 'nullable|string',
                'address' => 'nullable|string',
            ]);
            
            if ($validator->fails()) {
                return $this->errorResponse('Profile update failed', $validator->errors(), 422);
            }

            // Proses username secara konsisten
            $cleanUsername = Str::lower(
                Str::replace(' ', '', $request->username)
            );

            // Persiapkan data untuk update
            $data = [
                'firstname' => $request->firstname,
                'lastname' => $request->lastname,
                'address' => $request->address,
                'username' => $cleanUsername,
            ];

            // Prioritaskan base64 untuk API
            if ($request->filled('photo_base64')) {
                try {
                    // Validasi ukuran base64 (estimasi max 2MB)
                    $base64Size = (int) (strlen(rtrim($request->photo_base64, '=')) * 3 / 4);
                    if ($base64Size > 2097152) { // 2MB dalam bytes
                        return $this->errorResponse('Image size exceeds maximum limit (2MB)', [], 422);
                    }
                    
                    // Decode dan simpan gambar
                    $imageData = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $request->photo_base64));
                    $fileName = 'user_' . $user->id . '_' . time() . '.png';
                    Storage::disk('public')->put('images/' . $fileName, $imageData);
                    $data['photo'] = 'images/' . $fileName; // Perbaiki path
                } catch (\Exception $e) {
                    return $this->errorResponse('Failed to process image: ' . $e->getMessage(), [], 400);
                }
            }

            // Update profil
            $user->update($data);

            return $this->successResponse('Profile updated successfully', $user);
        } catch (\Exception $e) {
            return $this->errorResponse('Failed to update profile: ' . $e->getMessage(), [], 500);
        }
    }
    
    /**
     * Mengupload foto profil (endpoint terpisah)
     */
    public function uploadPhoto(Request $request)
    {
        try {
            $user = $request->user();
            
            $validator = \Validator::make($request->all(), [
                'photo' => 'required|image|max:2048', // Untuk upload file reguler
                'photo_base64' => 'required_without:photo|string', // Untuk upload base64
            ]);
            
            if ($validator->fails()) {
                return $this->errorResponse('Photo upload failed', $validator->errors(), 422);
            }
            
            if ($request->hasFile('photo')) {
                // Handle file upload
                $path = $request->file('photo')->store('images', 'public');
                $user->photo = $path;
            } elseif ($request->filled('photo_base64')) {
                // Handle base64 upload
                $imageData = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $request->photo_base64));
                $fileName = 'user_' . $user->id . '_' . time() . '.png';
                Storage::disk('public')->put('images/' . $fileName, $imageData);
                $user->photo = 'images/' . $fileName;
            }
            
            $user->save();
            
            return $this->successResponse('Photo uploaded successfully', [
                'photo_url' => $user->photo
            ]);
        } catch (\Exception $e) {
            return $this->errorResponse('Failed to upload photo: ' . $e->getMessage(), [], 500);
        }
    }
}