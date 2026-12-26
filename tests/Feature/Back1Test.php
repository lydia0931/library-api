<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Back1Test extends TestCase
{
    use RefreshDatabase;

    public function test_register_verify_login_and_logout(): void
    {
        Mail::fake();

        $this->postJson('/api/auth/register', [
            'name'                  => 'Test User',
            'email'                 => 'test@example.com',
            'phone'                 => '0911111111',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertCreated();

        $code = User::where('email', 'test@example.com')->value('otp_code');

        $this->postJson('/api/auth/verify-email', [
            'email'    => 'test@example.com',
            'otp_code' => $code,
        ])->assertOk()->assertJsonPath('user.role', 'borrower');

        $token = $this->postJson('/api/auth/login', [
            'phone'    => '0911111111',
            'password' => 'secret123',
        ])->assertOk()->json('token');

        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();
    }

    public function test_order_flow_and_stock(): void
    {
        $borrower = $this->makeUser('borrower', '0922222222');
        $owner    = $this->makeUser('owner', '0933333333');
        $book     = Book::create(['name' => 'Test Book', 'quantity' => 5]);

        $orderId = $this->actingAs($borrower, 'sanctum')->postJson('/api/orders', [
            'items'    => [[
                'book_id'     => $book->id,
                'quantity'    => 2,
                'return_date' => now()->addWeek()->toDateString(),
            ]],
            'location' => ['address' => 'Damascus'],
            'payment'  => ['method' => 'cash'],
        ])->assertCreated()->assertJsonPath('status', 'preparing')->json('id');

        $this->getJson('/api/orders/my')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/orders')->assertForbidden();

        $this->actingAs($owner, 'sanctum');

        $this->getJson('/api/orders')->assertOk()->assertJsonPath('0.user.phone', '0922222222');
        $this->getJson("/api/orders/{$orderId}")->assertOk();
        $this->patchJson("/api/orders/{$orderId}/status", ['status' => 'sent'])->assertOk();
        $this->assertSame(3, (int) $book->fresh()->quantity);

        $this->patchJson("/api/orders/{$orderId}/status", ['status' => 'sent'])->assertUnprocessable();
        $this->patchJson("/api/orders/{$orderId}/payment", ['payment_status' => 'paid'])
            ->assertOk()->assertJsonPath('payment_status', 'paid');
            $this->actingAs($borrower, 'sanctum')
    ->patchJson("/api/orders/my/{$orderId}/received")
    ->assertOk()->assertJsonPath('status', 'received');
    }

    private function makeUser(string $role, string $phone): User
    {
        return User::create([
            'name'              => $role,
            'email'             => "{$role}@example.com",
            'phone'             => $phone,
            'password'          => 'secret123',
            'role'              => $role,
            'email_verified_at' => now(),
        ]);
    }
}
