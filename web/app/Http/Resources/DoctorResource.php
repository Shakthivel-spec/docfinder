<?php

namespace App\Http\Resources;

use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Public view of a doctor (source: DoctorProfile). `id` is the doctor's USER id, which is what
 * the booking and availability endpoints expect. Contact details are never exposed.
 */
class DoctorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->user_id,
            'name' => $this->user->name,
            'display_name' => $this->displayName(),
            'title' => $this->title,
            'specialty' => $this->whenLoaded('specialty', fn () => ['id' => $this->specialty->id, 'name' => $this->specialty->name]),
            'hospital' => $this->user->hospital ? ['id' => $this->user->hospital->id, 'name' => $this->user->hospital->name, 'city' => $this->user->hospital->city] : null,
            'qualifications' => $this->qualifications,
            'experience_years' => $this->experience_years,
            'bio' => $this->bio,
            'consultation_fee' => $this->consultation_fee,
            'currency' => app(SettingsService::class)->currency(),
            'duration_minutes' => $this->duration_minutes,
            'consultation_modes' => collect($this->modes())->map(fn ($m) => ['value' => $m->value, 'label' => $m->label()])->values(),
            'photo_url' => $this->profile_photo ? Storage::disk('public')->url($this->profile_photo) : null,
        ];
    }
}
