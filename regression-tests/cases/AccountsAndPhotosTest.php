<?php

declare(strict_types=1);

namespace YaaRegression;

use App\Appearance;
use App\User;
use App\Util;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class AccountsAndPhotosTest extends SiteTestCase
{
    private function registration(): array
    {
        return [
            'name' => 'Fresh Account', 'email' => 'fresh@example.invalid',
            'password' => 'fixture-password', 'password_confirmation' => 'fixture-password',
            'description' => 'A new user.', 'video_id' => 'fixtureVideo',
            'signup_code' => 'fixture-signup-code',
        ];
    }

    public function test_registration_records_activity_and_does_not_assign_a_reserved_id(): void
    {
        $this->post('/register', $this->registration(), ['User-Agent' => 'YAA regression browser'])
            ->assertRedirect('/image/upload?new_user=1');
        $member = User::where('email', 'fresh@example.invalid')->firstOrFail();
        self::assertGreaterThan(Util::MAX_RESERVED_TEST_USER_ID, $member->id);
        self::assertTrue(Hash::check('fixture-password', $member->password));
        self::assertSame(0, $member->number_photos);
        self::assertSame('127.0.0.1', $member->ip);
        self::assertSame('YAA regression browser', $member->user_agent);
        self::assertNotNull($member->last_active);
    }

    public function test_invalid_signup_code_does_not_create_an_account(): void
    {
        $this->post('/register', array_replace($this->registration(), ['signup_code' => 'wrong']))
            ->assertForbidden();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_normal_login_and_logout(): void
    {
        $user = $this->user();
        $this->post('/login', ['email' => $user->email, 'password' => 'fixture-password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_owner_password_reset_updates_vetting_and_timestamp(): void
    {
        $owner = $this->owner();
        $user = $this->user(['profile_vetted' => 1, 'updated_at' => '2020-01-01 00:00:00']);
        $fields = ['user_id_to_reset' => $user->id];
        $this->signIn($user)->post('/admin/password-reset', $fields)->assertForbidden();
        $this->signIn($owner)->post('/admin/password-reset', $fields)->assertOk()->assertViewHas('temporary_password',
            fn ($password) => strlen($password) === 8 && Hash::check($password, $user->fresh()->password));
        self::assertNull($user->fresh()->profile_vetted);
        self::assertGreaterThan('2020-01-01 00:00:00', (string) $user->fresh()->updated_at);
    }

    public function test_default_profile_validation_and_successful_save_update_activity_together(): void
    {
        $user = $this->user(['name' => 'Before Edit', 'profile_vetted' => 1, 'last_active' => '2020-01-01 00:00:00']);
        $form = ['name' => 'After Edit', 'email' => $user->email, 'video_id' => 'fixtureVideo'];
        $this->signIn($user)->from('/profile/edit')->post('/profile/edit', $form + ['description' => str_repeat('a', 2001)])
            ->assertRedirect('/profile/edit')->assertSessionHasErrors('description');
        self::assertSame('Before Edit', $user->fresh()->name);
        self::assertSame(1, $user->fresh()->profile_vetted);
        $this->post('/profile/edit', $form + ['description' => 'Updated biography'], ['User-Agent' => 'Fixture browser'])
            ->assertRedirect("/profile/$user->id");
        $updated = $user->fresh();
        self::assertSame('After Edit', $updated->name);
        self::assertNull($updated->profile_vetted);
        self::assertGreaterThan('2020-01-01 00:00:00', $updated->last_active);
        self::assertSame('127.0.0.1', $updated->ip);
        self::assertSame('Fixture browser', $updated->user_agent);
        self::assertSame(1, $updated->score);
    }

    public function test_comment_approval_and_deletion_follow_ownership(): void
    {
        $author = $this->user();
        $recipient = $this->user();
        $stranger = $this->user();
        $this->signIn($author)->post('/profile/comment', ['commented_upon_user_id' => $recipient->id, 'comment' => 'See you at camp'])
            ->assertRedirect('/');
        $this->assertDatabaseCount('comment', 0);
        $this->choice($author, $recipient, -1);
        $this->choice($recipient, $author, -1);
        $this->post('/profile/comment', ['commented_upon_user_id' => $recipient->id, 'comment' => 'See you at camp'])
            ->assertRedirect("/profile/$recipient->id");
        $comment = DB::table('comment')->first();
        self::assertSame(0, $comment->approved);
        $this->signIn($stranger)->get("/profile/$recipient->id")->assertOk()->assertDontSee('See you at camp');
        $this->delete("/profile/comment/$comment->comment_id")->assertForbidden();
        $this->post('/', ['comment_id' => $comment->comment_id, 'accept' => 'Approve'])->assertOk();
        $this->assertDatabaseHas('comment', ['comment_id' => $comment->comment_id, 'approved' => 0]);
        $this->signIn($recipient)->post('/', ['comment_id' => $comment->comment_id, 'accept' => 'Approve'])->assertOk();
        $this->get("/profile/$recipient->id")->assertOk()->assertSee('See you at camp');
        $this->signIn($author)->delete("/profile/comment/$comment->comment_id")->assertRedirect();
        $this->assertDatabaseCount('comment', 0);
    }

    public function test_themed_upload_replacement_and_delete_do_not_touch_default_photo(): void
    {
        $user = $this->user(['profile_vetted' => 1]);
        $default = $this->photo($user);
        $this->signIn($user)->get('/image/upload/neotropolis')->assertRedirect('/profile/edit/neotropolis');
        $this->themedProfile($user, Appearance::Neotropolis);
        $themed = Util::profile_photo_path($user->id, 1, Appearance::Neotropolis);
        $this->upload('/image/upload/neotropolis', UploadedFile::fake()->image('picture.jpg', 20, 30))->assertOk();
        $this->assertDatabaseHas('event_profiles', ['user_id' => $user->id, 'event_class' => 'neotropolis', 'number_photos' => 1]);
        self::assertFileExists($themed);
        self::assertNull($user->fresh()->profile_vetted);
        $before = file_get_contents($themed);
        $this->upload('/image/upload/neotropolis', UploadedFile::fake()->image('replacement.jpg', 45, 20), '1')->assertOk();
        self::assertNotSame($before, file_get_contents($themed));
        $this->get('/image/upload/neotropolis/1')->assertOk();
        $this->post('/image/upload/neotropolis', ['delete' => '1'])->assertOk();
        self::assertFileDoesNotExist($themed);
        self::assertFileExists($default);
        $this->assertDatabaseHas('event_profiles', ['user_id' => $user->id, 'event_class' => 'neotropolis', 'number_photos' => 0]);
        self::assertSame(1, $user->fresh()->number_photos);
    }

    public function test_invalid_or_oversized_upload_leaves_old_file_and_vetting_untouched(): void
    {
        $user = $this->user(['profile_vetted' => 1]);
        $path = $this->photo($user);
        $before = file_get_contents($path);
        $this->signIn($user);
        $this->upload('/image/upload', UploadedFile::fake()->createWithContent('not.jpg', 'Not an image'), '1')
            ->assertOk()->assertSee('Could not read the image');
        $this->upload('/image/upload', UploadedFile::fake()->image('too-wide.jpg', 8193, 2), '1')
            ->assertOk()->assertSee('8192 pixels');
        self::assertSame($before, file_get_contents($path));
        self::assertSame(1, $user->fresh()->profile_vetted);
    }

    public function test_account_deletion_removes_data_and_marks_unfinished_assignment_for_replacement(): void
    {
        $user = $this->user();
        $hunter = $this->user();
        $event = $this->event(['bounty_hunt' => 1]);
        $this->attend($user, $event);
        $this->attend($hunter, $event, $user);
        $this->themedProfile($user, Appearance::Neotropolis, ['number_photos' => 1]);
        $default = $this->photo($user);
        $themed = $this->photo($user, Appearance::Neotropolis);
        $this->choice($user, $hunter, 1);
        DB::table('comment')->insert(['comment_content' => 'Old comment', 'commenting_user_id' => $hunter->id, 'commented_on_user_id' => $user->id]);
        $this->signIn($user)->get('/profile/delete')->assertOk();
        self::assertNotNull($user->fresh());
        $this->delete('/profile/delete')->assertRedirect('/');
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('event_profiles', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('attending', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('choose', ['chooser_id' => $user->id]);
        $this->assertDatabaseCount('comment', 0);
        self::assertFileDoesNotExist($default);
        self::assertFileDoesNotExist($themed);
        self::assertSame(1, $this->attendance($hunter, $event)->rematch_eligible);
        self::assertNull($this->attendance($hunter, $event)->user_id_of_match);
        $this->signIn($hunter)->get("/profile/match?event_id=$event")->assertOk()
            ->assertSee('is no longer available')->assertSee('Choose a new quarry');
    }

    private function upload(string $url, UploadedFile $file, string $slot = 'new')
    {
        return $this->call('POST', $url, ['upload' => '1', 'imagenum' => $slot], [], ['image' => $file]);
    }
}
