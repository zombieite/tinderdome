<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Appearance;
use App\User;
use App\Util;
use Log;

class ImageController extends Controller
{
	public function showProfilePhoto($profile_id, $photo_number) {
		if (Util::profile_visibility($profile_id, Auth::user()) !== 'visible') {
			abort(404);
		}

		$profile = User::find($profile_id);
		if (!$profile || $photo_number > $profile->number_photos) {
			abort(404);
		}

		return $this->serveProfilePhoto($profile_id, $photo_number);
	}

	public function showLeaderboardPhoto($rank) {
		if ($rank < 1 || $rank > Util::PUBLIC_LEADERBOARD_SIZE) {
			abort(404);
		}

		$leaders = Util::leaderboard(Util::PUBLIC_LEADERBOARD_SIZE);
		$leader = $leaders[$rank - 1] ?? null;
		if (!$leader || !$leader['number_photos']) {
			abort(404);
		}

		return $this->serveProfilePhoto($leader['profile_id'], 1);
	}

	public function showEventProfilePhoto(Request $request, string $profile_id, string $event_class, string $photo_number) {
		$appearance = Appearance::tryFrom($event_class);
		abort_if($appearance === null || Util::profile_visibility($profile_id, $request->user()) !== 'visible', 404);

		$number_photos = Util::event_profile_query($profile_id, $appearance)->value('number_photos');
		abort_if($photo_number > (int) $number_photos, 404);

		return $this->serveProfilePhoto($profile_id, $photo_number, $appearance);
	}

	public function previewEventPhoto(Request $request, string $event_class, string $photo_number) {
		$appearance = Appearance::tryFrom($event_class);
		abort_if($appearance === null, 404);

		$user_id = $request->user()->getKey();
		$number_photos = Util::event_profile_query($user_id, $appearance)->value('number_photos');
		abort_if($photo_number > (int) $number_photos, 404);

		return $this->serveProfilePhoto($user_id, $photo_number, $appearance);
	}

	private function serveProfilePhoto($profile_id, $photo_number, ?Appearance $appearance = null) {
		$path = Util::profile_photo_path($profile_id, $photo_number, $appearance);
		if (!is_file($path) || !is_readable($path)) {
			abort(404);
		}

		$response = response()->file($path, ['Content-Type' => 'image/jpeg']);
		$response->headers->set('Cache-Control', 'private, no-store');
		return $response;
	}

	public function upload(Request $request, ?string $event_class = null) {
		$appearance = $event_class === null ? null : Appearance::tryFrom($event_class);
		abort_if($event_class !== null && $appearance === null, 404);

		$profile = $request->user();
		if ($request->isMethod('post')) {
			return DB::transaction(function () use ($profile, $appearance) {
				// Serialize photo changes for this account and coordinate with account deletion.
				$profile = $profile->newQuery()->lockForUpdate()->findOrFail($profile->getKey());
				return $this->managePhotos($profile, $appearance);
			});
		}

		return $this->managePhotos($profile, $appearance);
	}

	private function managePhotos(Model $profile, ?Appearance $appearance) {
		$profile_id = $profile->id;
		$event_profile_query = $appearance ? Util::event_profile_query($profile_id, $appearance) : null;
		$event_profile = $event_profile_query?->first(['number_photos']);
		if ($appearance && !$event_profile) {
			return redirect()->route('event-profile.edit', ['event_class' => $appearance->value])
				->with('event_photo_notice', 'Save your event profile before adding photos.');
		}

		$number_photos             = (int) ($event_profile ? $event_profile->number_photos : $profile->number_photos);
		$image_height              = 500;
		$image_width               = $image_height * 3;
		$max_photos                = 5;
		$errors                    = '';
		$photos_updated            = false;
		$max_filesize_mb           = 40;
		$max_filesize              = $max_filesize_mb * 1024 * 1024;
		$max_image_dimension       = 8192;

		if (isset($_POST['delete'])) {
			if (Util::delete_profile_photo_set($profile_id, $appearance)) {
				$number_photos = 0;
				$photos_updated = true;
			} else {
				$errors = 'Could not delete all your photos. Please try again.';
			}
		} elseif (isset($_POST['upload'])) {
			if (isset($_FILES["image"])) {
				$uploaded_file = $_FILES["image"]['tmp_name'];
				if ($uploaded_file) {
					if (isset($_POST['imagenum'])) {
						$image_number = $_POST['imagenum'];
						$adding_new_image = false;
						if ($image_number === 'new') {
						   if ($number_photos < $max_photos) {
								$image_number = $number_photos + 1;
								$adding_new_image = true;
							} else {
								$errors = 'You can upload up to 5 photos. Choose a photo to replace.';
							}
						} elseif (!is_string($image_number) || !ctype_digit($image_number) || $image_number < 1 || $image_number > $number_photos) {
							$errors = 'Choose a valid photo slot.';
						}
						$destination = Util::profile_photo_path($profile_id, (int) $image_number, $appearance);
						$size = filesize($uploaded_file);
						if ($errors) {
							// Leave the existing photo set alone if the slot is invalid.
						} elseif ($size > $max_filesize) {
							$errors .= 'Image file is too large. Please <a href="https://duckduckgo.com/?q=online+image+resizer">resize it</a> and retry.';
						} elseif (($dimensions = @getimagesize($uploaded_file)) === false) {
							$errors = 'Could not read the image. Please try again with a valid image file.';
						} elseif (max($dimensions[0], $dimensions[1]) > $max_image_dimension) {
							$errors = "Images must be no more than $max_image_dimension pixels on either side. Please resize the image and try again.";
						} else {
							try {
								// Decode the temporary upload before saving the profile photo.
								$img = \Intervention\Image\ImageManagerStatic::make($uploaded_file);
								$img->orientate();
								$img->heighten($image_height);
								if ($img->width() > $image_width) {
									$img->widen($image_width);
								}
								$img->encode('jpg');
								$img->save($destination);
								$photos_updated = true;

								if ($adding_new_image) {
									$number_photos++;
								}
							} catch (\Throwable $e) {
								$errors = 'Could not save the uploaded image. Please try again with a valid image file.';
								Log::warning('Could not save profile photo', [
									'user_id' => $profile_id,
									'error' => $e->getMessage(),
								]);
							}
						}
					}
				} else {
					$errors = 'Uploaded file temp name not found, file may be too large.';
				}
			} else {
				$errors = 'Image file not found, file may be too large..';
			}
		}

		if ($photos_updated) {
			if ($event_profile_query) {
				$event_profile_query->update(['number_photos' => $number_photos]);
				DB::update('update users set profile_vetted = null, updated_at = now() where id = ?', [$profile_id]);
			} else {
				DB::update('update users set number_photos = ?, profile_vetted = null, updated_at = now() where id = ? limit 1', [$number_photos, $profile_id]);
			}
		}

		$new_user = false;
		if (isset($_GET['new_user'])) {
			$new_user = true;
		}

		return view('image_upload', [
			'profile_id'                => $profile_id,
			'max_photos'                => $max_photos,
			'number_photos'             => $number_photos,
			'errors'                    => $errors,
			'max_filesize_mb'           => $max_filesize_mb,
			'max_image_dimension'      => $max_image_dimension,
			'new_user'                  => $appearance === null && $new_user,
			'event_appearance'          => $appearance,
		]);
	}
}
