<?php

namespace Tests\Feature\Guest;

use App\Models\User;
use Database\Seeders\BookSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestModeTesting extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed only books for homepage book list
        $this->seed(BookSeeder::class);

        // Create the login user required by the task
        User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'email_verified_at' => now(),
        ]);
    }

    /** @test */
    public function homepage_shows_book_list_and_no_borrow_action_for_guest(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);

        // "Tampil list buku"
        $response->assertSee('Title');
        $response->assertSee('Author');

        // "Tidak terdapat action untuk pinjam buku"
        $response->assertDontSee('Borrow book');
    }

    /** @test */
    public function guest_accessing_protected_route_is_redirected_to_login(): void
    {
        $response = $this->get('/loans');

        $response->assertRedirect('/login');
    }

    /** @test */
    public function homepage_contains_login_and_register_links(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('/login', false);
        $response->assertSee('/register', false);
    }

    /** @test */
    public function guest_can_open_register_page_and_register_successfully(): void
    {
        $this->get('/register')->assertStatus(200);

        $response = $this->post('/register', [
            'name' => 'Integration User',
            'email' => 'integration@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect('/dashboard');

        $this->assertDatabaseHas('users', [
            'name' => 'Integration User',
            'email' => 'integration@example.com',
        ]);

        $this->assertAuthenticated();
    }

    /** @test */
    public function guest_can_open_login_page_and_login_with_registered_user(): void
    {
        $this->get('/login')->assertStatus(200);

        $response = $this->post('/login', [
            'email' => 'test@example.com',
            'password' => 'password',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();
    }
}