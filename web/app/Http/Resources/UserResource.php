<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The authenticated user, including the role and permissions the mobile app uses for routing. */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role->value,
            'status' => $this->status->value,
            'email_verified' => $this->email_verified_at !== null,
            'permissions' => $this->permissionKeys(),
            'must_change_password' => $this->must_change_password,
            'photo_url' => $this->photoUrl(),
            'timezone' => $this->customerProfile?->timezone ?? app(\App\Services\SettingsService::class)->timezone(),
            'profile' => $this->when($this->isPatient(), fn () => [
                'date_of_birth' => $this->customerProfile?->date_of_birth?->toDateString(),
                'gender' => $this->customerProfile?->gender,
            ]),
            'doctor' => $this->when($this->isDoctor() && $this->doctorProfile, fn () => new DoctorResource($this->doctorProfile)),
            'can_manage_availability' => $this->when($this->isDoctor(), fn () => (bool) $this->doctorProfile?->can_manage_availability),
        ];
    }
}
