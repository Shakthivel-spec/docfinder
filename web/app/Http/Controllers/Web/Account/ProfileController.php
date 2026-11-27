<?php

namespace App\Http\Controllers\Web\Account;

use App\Http\Controllers\Controller;
use App\Services\ProfilePhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "My profile" for every signed-in role on the website: who you are and your profile photo. */
class ProfileController extends Controller
{
    public function __construct(private readonly ProfilePhotoService $photos) {}

    public function show(Request $request): View
    {
        return view('account.profile', ['user' => $request->user()]);
    }

    public function updatePhoto(Request $request): RedirectResponse
    {
        $request->validate(['photo' => ProfilePhotoService::RULES], ProfilePhotoService::messages());
        $this->photos->set($request->user(), $request->file('photo'));

        return redirect()->route('account.profile')->with('success', 'Your profile photo was updated.');
    }

    public function destroyPhoto(Request $request): RedirectResponse
    {
        $this->photos->remove($request->user());

        return redirect()->route('account.profile')->with('success', 'Your profile photo was removed.');
    }
}
