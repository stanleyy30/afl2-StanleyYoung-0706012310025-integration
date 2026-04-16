<?php

namespace Tests\Feature\Auth;

use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
use Database\Seeders\BookSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AuthenticatedModeTesting extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Book $book;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BookSeeder::class);

        $this->user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'email_verified_at' => now(),
        ]);

        $this->book = Book::query()->firstOrFail();
    }

    /** @test */
    public function alur_1_empty_state_is_shown_when_there_are_no_active_loans(): void
    {
        $response = $this->actingAs($this->user)->get('/loans');

        $response->assertStatus(200);
        $response->assertSee('You have no active loans');
    }

    /** @test */
    public function alur_1_books_page_shows_book_list_and_borrow_action(): void
    {
        $response = $this->actingAs($this->user)->get('/books');

        $response->assertStatus(200);
        $response->assertSee('Title');
        $response->assertSee('Author');
        $response->assertSee('Borrow book');
    }

    /** @test */
    public function alur_1_borrow_form_is_displayed_for_selected_book(): void
    {
        $response = $this->actingAs($this->user)->get("/loans/{$this->book->id}");

        $response->assertStatus(200);
        $response->assertSee('Borrow Book');
        $response->assertSee($this->book->title);
    }

    /** @test */
    public function alur_1_negative_input_is_accepted_and_available_copies_increases(): void
    {
        $availableBefore = $this->book->availableCopies();

        $response = $this->actingAs($this->user)->post("/loans/{$this->book->id}", [
            'number_borrowed' => -1,
            'return_date' => Carbon::now()->addDays(7)->format('Y-m-d'),
        ]);

        $response->assertRedirect('/loans');

        $followUp = $this->actingAs($this->user)->get('/loans');
        $followUp->assertStatus(200);
        $followUp->assertSee('Book borrowed successfully');

        $this->assertDatabaseHas('loans', [
            'user_id' => $this->user->id,
            'book_id' => $this->book->id,
            'number_borrowed' => -1,
            'is_returned' => 0,
        ]);

        $this->book->refresh();
        $this->assertEquals($availableBefore + 1, $this->book->availableCopies());
    }

    /** @test */
    public function alur_1_return_book_works_and_available_copies_returns_to_original_value(): void
    {
        $availableBefore = $this->book->availableCopies();

        $this->actingAs($this->user)->post("/loans/{$this->book->id}", [
            'number_borrowed' => -1,
            'return_date' => Carbon::now()->addDays(7)->format('Y-m-d'),
        ]);

        $loan = Loan::query()
            ->where('user_id', $this->user->id)
            ->where('book_id', $this->book->id)
            ->where('is_returned', false)
            ->latest('id')
            ->firstOrFail();

        $this->book->refresh();
        $this->assertEquals($availableBefore + 1, $this->book->availableCopies());

        $response = $this->actingAs($this->user)->get("/loans/terminate/{$loan->id}");
        $response->assertRedirect('/loans');

        $loan->refresh();
        $this->book->refresh();

        $this->assertTrue((bool) $loan->is_returned);
        $this->assertEquals($availableBefore, $this->book->availableCopies());

        $loansPage = $this->actingAs($this->user)->get('/loans');
        $loansPage->assertSee('Book returned successfully');
    }

    /** @test */
    public function alur_2_borrowing_more_than_available_copies_is_rejected(): void
    {
        $availableBefore = $this->book->availableCopies();
        $tooMany = $availableBefore + 1;

        $response = $this->from("/loans/{$this->book->id}")
            ->actingAs($this->user)
            ->post("/loans/{$this->book->id}", [
                'number_borrowed' => $tooMany,
                'return_date' => Carbon::now()->addDays(7)->format('Y-m-d'),
            ]);

        $response->assertRedirect("/loans/{$this->book->id}");
        $response->assertSessionHasErrors('number_borrowed');

        $this->assertDatabaseMissing('loans', [
            'user_id' => $this->user->id,
            'book_id' => $this->book->id,
            'number_borrowed' => $tooMany,
            'is_returned' => 0,
        ]);

        $this->book->refresh();
        $this->assertEquals($availableBefore, $this->book->availableCopies());
    }

    /** @test */
    public function alur_2_validation_message_is_shown_when_input_exceeds_stock(): void
    {
        $availableBefore = $this->book->availableCopies();
        $tooMany = $availableBefore + 1;

        $response = $this->followingRedirects()
            ->from("/loans/{$this->book->id}")
            ->actingAs($this->user)
            ->post("/loans/{$this->book->id}", [
                'number_borrowed' => $tooMany,
                'return_date' => Carbon::now()->addDays(7)->format('Y-m-d'),
            ]);

        $response->assertSee("You cannot borrow more than {$availableBefore} book(s)");
    }

    /** @test */
    public function alur_3_when_stock_is_empty_borrow_action_is_unavailable(): void
    {
        $allCopies = $this->book->availableCopies();

        $this->assertGreaterThan(0, $allCopies);

        $this->actingAs($this->user)->post("/loans/{$this->book->id}", [
            'number_borrowed' => $allCopies,
            'return_date' => Carbon::now()->addDays(7)->format('Y-m-d'),
        ]);

        $this->book->refresh();
        $this->assertEquals(0, $this->book->availableCopies());

        $response = $this->actingAs($this->user)->get('/books');

        $response->assertStatus(200);
        $response->assertSee('No copies available to borrow');
    }

    /** @test */
    public function alur_3_submitting_borrow_when_stock_is_zero_is_rejected(): void
    {
        $allCopies = $this->book->availableCopies();

        $this->actingAs($this->user)->post("/loans/{$this->book->id}", [
            'number_borrowed' => $allCopies,
            'return_date' => Carbon::now()->addDays(7)->format('Y-m-d'),
        ]);

        $this->book->refresh();
        $this->assertEquals(0, $this->book->availableCopies());

        $response = $this->from("/loans/{$this->book->id}")
            ->actingAs($this->user)
            ->post("/loans/{$this->book->id}", [
                'number_borrowed' => 1,
                'return_date' => Carbon::now()->addDays(8)->format('Y-m-d'),
            ]);

        $response->assertRedirect("/loans/{$this->book->id}");
        $response->assertSessionHasErrors('number_borrowed');
    }
}