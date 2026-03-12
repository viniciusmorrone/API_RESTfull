<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Gateway;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class TransactionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        
        Gateway::create([
            'name' => 'Gateway 1',
            'is_active' => true,
            'priority' => 1,
        ]);

        Gateway::create([
            'name' => 'Gateway 2',
            'is_active' => true,
            'priority' => 2,
        ]);

        Product::create([
            'name' => 'Test Product',
            'amount' => 10.99,
        ]);
    }

    public function test_purchase_successfully()
    {
        $response = $this->postJson('/api/purchase', [
            'client_name' => 'John Doe',
            'client_email' => 'john@example.com',
            'products' => [
                [
                    'product_id' => 1,
                    'quantity' => 2,
                ],
            ],
            'card_number' => '5569000000006063',
            'cvv' => '010',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'transaction' => [
                    'id',
                    'amount',
                    'status',
                    'gateway',
                    'external_id',
                    'client',
                    'products',
                ],
            ]);

        $this->assertDatabaseHas('clients', [
            'email' => 'john@example.com',
        ]);

        $this->assertDatabaseHas('transactions', [
            'amount' => 21.98,
            'status' => 'completed',
        ]);

        $this->assertDatabaseHas('transaction_products', [
            'product_id' => 1,
            'quantity' => 2,
        ]);
    }

    public function test_purchase_with_invalid_card_fails()
    {
        $response = $this->postJson('/api/purchase', [
            'client_name' => 'John Doe',
            'client_email' => 'john@example.com',
            'products' => [
                [
                    'product_id' => 1,
                    'quantity' => 1,
                ],
            ],
            'card_number' => '5569000000006063',
            'cvv' => '100',
        ]);

        $response->assertStatus(500);

        $this->assertDatabaseHas('transactions', [
            'status' => 'failed',
        ]);
    }

    public function test_purchase_with_invalid_data()
    {
        $response = $this->postJson('/api/purchase', [
            'client_name' => '',
            'client_email' => 'invalid-email',
            'products' => [],
            'card_number' => '123',
            'cvv' => '12',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'client_name',
                'client_email',
                'products',
                'card_number',
                'cvv',
            ]);
    }

    public function test_admin_can_list_transactions()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $token = auth('api')->login($admin);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/admin/transactions');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'data' => [],
                    'current_page',
                    'total',
                ],
            ]);
    }

    public function test_non_admin_cannot_access_admin_routes()
    {
        $user = User::factory()->create(['role' => 'user']);
        $token = auth('api')->login($user);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/admin/transactions');

        $response->assertStatus(403);
    }

    public function test_admin_can_refund_transaction()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $token = auth('api')->login($admin);

        $purchaseResponse = $this->postJson('/api/purchase', [
            'client_name' => 'John Doe',
            'client_email' => 'john@example.com',
            'products' => [
                [
                    'product_id' => 1,
                    'quantity' => 1,
                ],
            ],
            'card_number' => '5569000000006063',
            'cvv' => '010',
        ]);

        $transactionId = $purchaseResponse->json('transaction.id');

        $refundResponse = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->postJson("/api/admin/transactions/{$transactionId}/refund");

        $refundResponse->assertStatus(200);

        $this->assertDatabaseHas('transactions', [
            'id' => $transactionId,
            'status' => 'refunded',
        ]);
    }
}
