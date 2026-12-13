<?php

namespace Tests\Feature;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class PasswordTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    public function test_user_changes_own_password(): void
    {
        $this->setUpOrganization();
        $user = $this->users['marketer'];
        $user->update(['password' => 'mat-khau-cu']);
        $user->createToken('api');

        $new = ['password' => 'mat-khau-moi', 'password_confirmation' => 'mat-khau-moi'];
        $this->actingAs($user)->get('/account/password')->assertOk();
        $this->actingAs($user)->put('/account/password', ['current_password' => 'sai'] + $new)->assertSessionHasErrors('current_password');
        $this->actingAs($user)->put('/account/password', ['current_password' => 'mat-khau-cu'] + $new)->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('mat-khau-moi', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_reset_by_email(): void
    {
        config(['mail.default' => 'smtp', 'app.url' => 'https://mkt.example.test']);
        Notification::fake();
        $this->setUpOrganization();
        $user = $this->users['marketer'];

        $this->get('/login')->assertSee('Quên mật khẩu');
        $this->post('/forgot-password', ['email' => 'khong-co@example.com'])->assertSessionHas('status');
        Notification::assertNothingSent();

        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token, $user) {
            $token = $n->token;

            return str_starts_with($n->toMail($user)->actionUrl, 'https://mkt.example.test/reset-password/');
        });

        $this->get("/reset-password/{$token}")->assertOk();
        $data = ['email' => $user->email, 'token' => $token, 'password' => 'mat-khau-moi', 'password_confirmation' => 'mat-khau-moi'];
        $this->post('/reset-password', $data)->assertRedirect('/login');
        $this->assertTrue(Hash::check('mat-khau-moi', $user->fresh()->password));
        $this->post('/reset-password', $data)->assertSessionHasErrors('email'); // liên kết chỉ dùng 1 lần
    }

    public function test_admin_resets_another_users_password(): void
    {
        $this->setUpOrganization();
        $target = $this->users['marketer'];

        $this->actingAs($this->users['manager'])->patch("/admin/users/{$target->id}/password", ['password' => 'tam-12345678'])->assertForbidden();
        $this->actingAs($this->users['admin'])->get('/admin/users')->assertOk()->assertSee('Đặt lại mật khẩu');
        $this->actingAs($this->users['admin'])->patch("/admin/users/{$target->id}/password", ['password' => 'tam-12345678'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('tam-12345678', $target->fresh()->password));
    }
}
