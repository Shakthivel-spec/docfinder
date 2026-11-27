<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Services\ProfilePhotoService;
use Illuminate\Http\Request;

/**
 * A doctor, a patient or an administrator sets their OWN profile photo (an administrator can still set a doctor's from the
 * web console). Real images only, bounded size and dimensions, stored under a random name, and the old file is deleted.
 */
class ProfilePhotoController extends Controller
{
    public function __construct(private readonly ProfilePhotoService $photos) {}

    public function store(Request $request): UserResource
    {
        $request->validate(['photo' => ProfilePhotoService::RULES], ProfilePhotoService::messages());

        $user = $request->user();
        $this->photos->set($user, $request->file('photo'));

        return new UserResource($user->fresh(['doctorProfile', 'customerProfile']));
    }

    public function destroy(Request $request): UserResource
    {
        $user = $request->user();
        $this->photos->remove($user);

        return new UserResource($user->fresh(['doctorProfile', 'customerProfile']));
    }
}
