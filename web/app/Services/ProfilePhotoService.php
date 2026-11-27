<?php

namespace App\Services;

use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Everybody's own profile photo (doctor, patient or administrator, from the app or the website). Real images only
 * (validated by the caller), stored under a random name, and the previous file is deleted.
 *
 * Doctors keep it on their doctor profile, patients on their customer profile and everybody else (administrators) on the
 * user row, so a photo set from the doctor form in the console and one set here are the same photo.
 */
class ProfilePhotoService
{
    /** Validation rules shared by the API and the website. */
    public const RULES = ['required', 'bail', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072', 'dimensions:max_width=5000,max_height=5000'];

    /** The largest photo this server will really accept, in MB: our 3 MB rule, or less when PHP's upload limit is lower (many shared hosts: 2 MB). */
    public static function limitMb(): float
    {
        $ini = trim((string) ini_get('upload_max_filesize'));
        $bytes = (int) $ini;
        $bytes *= match (strtolower(substr($ini, -1))) { 'g' => 1073741824, 'm' => 1048576, 'k' => 1024, default => 1 };

        return $bytes > 0 ? min(3.0, round($bytes / 1048576, 1)) : 3.0;
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        $mb = rtrim(rtrim(number_format(self::limitMb(), 1), '0'), '.');

        return [
            'photo.uploaded' => "The photo could not be uploaded. Choose a smaller picture (up to {$mb} MB).",
            'photo.max' => "The photo must be {$mb} MB or smaller.",
            'photo.image' => 'Please choose a JPG, PNG or WebP image.',
            'photo.mimes' => 'Please choose a JPG, PNG or WebP image.',
            'photo.dimensions' => 'The photo is too large in pixels (5000 x 5000 at most).',
        ];
    }

    public function set(User $user, UploadedFile $file): string
    {
        $path = $file->store($this->folder($user), 'public');
        $this->replace($user, $path);

        return $path;
    }

    public function remove(User $user): void
    {
        $this->replace($user, null);
    }

    private function folder(User $user): string
    {
        return match (true) {
            $user->isDoctor() => 'doctors',
            $user->isPatient() => 'patients',
            default => 'admins',
        };
    }

    private function replace(User $user, ?string $path): void
    {
        if ($user->isDoctor()) {
            $holder = $user->doctorProfile;
            abort_if($holder === null, 403, 'This account has no profile.');
        } elseif ($user->isPatient()) {
            $holder = $user->customerProfile ?? CustomerProfile::create(['user_id' => $user->id]);
        } else {
            $holder = $user;
        }

        $old = $holder->profile_photo;
        $holder->forceFill(['profile_photo' => $path])->save();
        if ($old && $old !== $path) {
            Storage::disk('public')->delete($old);
        }
    }
}
