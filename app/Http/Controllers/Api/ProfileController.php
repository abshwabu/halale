<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateSeekerProfileRequest;
use App\Http\Requests\Profile\UploadSeekerPhotoRequest;
use App\Models\SeekerPhoto;
use App\Models\SeekerProfile;
use App\Models\User;
use App\Services\Photos\PhotoPrivacyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class ProfileController extends Controller
{
    public function __construct(
        private readonly PhotoPrivacyService $photoService,
    ) {}

    public function updateProfile(UpdateSeekerProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->isSeeker()) {
            abort(403, 'Only seekers have matchmaking profiles.');
        }

        $profile = SeekerProfile::query()->updateOrCreate(
            ['user_id' => $user->id],
            $request->validated(),
        );

        return response()->json([
            'data' => [
                'city' => $profile->city,
                'country' => $profile->country,
                'education' => $profile->education,
                'occupation' => $profile->occupation,
                'religiosity_summary' => $profile->religiosity_summary,
                'marriage_timeline' => $profile->marriage_timeline,
                'bio' => $profile->bio,
            ],
        ]);
    }

    public function uploadPhoto(UploadSeekerPhotoRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('photo');

        $photo = $this->photoService->uploadPhoto(
            seeker: $user,
            file: $file,
            isPrimary: $request->boolean('is_primary'),
        );

        // Never expose storage_disk or original_path.
        return response()->json([
            'data' => [
                'id' => $photo->id,
                'is_primary' => $photo->is_primary,
                'mime_type' => $photo->mime_type,
                'created_at' => $photo->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function deletePhoto(Request $request, SeekerPhoto $photo): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->photoService->deletePhoto($user, $photo);

        return response()->json(status: 204);
    }
}
