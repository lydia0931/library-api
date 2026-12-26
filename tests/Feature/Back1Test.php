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
    }

    public function test_wallet_payment(): void
    {
        $borrower = $this->makeUser('borrower', '0944444444');
        $owner    = $this->makeUser('owner', '0955555555');
        $book     = Book::create(['name' => 'Paid Book', 'quantity' => 5, 'price' => 100]);

        $order = [
            'items'    => [[
                'book_id'     => $book->id,
                'quantity'    => 2,
                'return_date' => now()->addWeek()->toDateString(),
            ]],
            'location' => ['address' => 'Damascus'],
            'payment'  => ['method' => 'wallet'],
        ];

        $this->actingAs($borrower, 'sanctum')->postJson('/api/orders', $order)->assertUnprocessable();
        $this->assertDatabaseCount('orders', 0);

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/wallet/top-up', ['phone' => '0944444444', 'amount' => 500])
            ->assertOk();

        $this->actingAs($borrower, 'sanctum')->postJson('/api/orders', $order)
            ->assertCreated()->assertJsonPath('payment_status', 'paid');

        $this->assertEquals(300, $borrower->fresh()->balance);
    }

    public function test_top_up_request(): void
    {
        $borrower = $this->makeUser('borrower', '0966666666');
        $owner    = $this->makeUser('owner', '0977777777');

        $id = $this->actingAs($borrower, 'sanctum')
            ->postJson('/api/wallet/requests', ['amount' => 500, 'reference' => 'TX-1'])
            ->assertCreated()->assertJsonPath('status', 'pending')->json('id');

        $this->patchJson("/api/wallet/requests/{$id}", ['status' => 'approved'])->assertForbidden();

        $this->actingAs($owner, 'sanctum')
            ->patchJson("/api/wallet/requests/{$id}", ['status' => 'approved'])->assertOk();
        $this->patchJson("/api/wallet/requests/{$id}", ['status' => 'approved'])->assertUnprocessable();

        $this->assertEquals(500, $borrower->fresh()->balance);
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
