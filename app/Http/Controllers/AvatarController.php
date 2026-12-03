<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAvatarRequest;
use App\Models\User;
use App\Services\AvatarProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AvatarController extends Controller
{
    public function update(UpdateAvatarRequest $request, AvatarProcessor $processor): RedirectResponse
    {
        $user = $request->user();

        // Validates, decodes and re-encodes; throws a ValidationException for anything that isn't a real image.
        $newPath = $processor->store($request->file('avatar'));

        $oldPath = $user->avatar_path;
        $user->forceFill(['avatar_path' => $newPath])->save();

        if ($oldPath) {
            Storage::disk(AvatarProcessor::DISK)->delete($oldPath);
        }

        return redirect()->route('profile.show')->with('status', 'Profile picture updated.');
    }

    /**
     * Avatars live outside the web root, so they are streamed through here
     * with headers that stop the browser from treating them as anything but an image.
     */
    public function show(User $user): StreamedResponse
    {
        $path = $user->avatar_path;
        $disk = Storage::disk(AvatarProcessor::DISK);

        abort_unless(
            is_string($path) && str_starts_with($path, AvatarProcessor::DIRECTORY.'/') && $disk->exists($path),
            404,
        );

        $contentType = AvatarProcessor::contentTypeFor($path);

        return $disk->response($path, 'avatar.'.pathinfo($path, PATHINFO_EXTENSION), [
            'Content-Type' => $contentType,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
