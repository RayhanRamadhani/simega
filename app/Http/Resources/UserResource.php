<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'firstname' => $this->firstname,
            'lastname' => $this->lastname,
            'email' => $this->email,
            'role' => $this->role,
            'tier' => $this->tier,
            'address' => $this->address,
            'photo' => $this->photo,
            'email_verified_at' => $this->email_verified_at,
            'package_expired_at' => $this->package_expired_at,
            'ischatting' => $this->tier === 'PRO' ? 'unlimited' : $this->ischatting,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
