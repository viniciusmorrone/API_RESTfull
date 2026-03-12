<?php

namespace Tests\Unit;

use App\Models\Client;
use App\Models\Gateway;
use App\Models\Product;
use App\Models\Transaction;
use App\Services\GatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GatewayServiceTest extends TestCase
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

    public function test_gateway_service_processes_transaction_successfully()
    {
        $client = Client::create([
            'name' => 'Test Client',
            'email' => 'test@example.com',
        ]);

        $transaction = Transaction::create([
            'client_id' => $client->id,
            'amount' => 10.99,
            'card_last_numbers' => '6063',
            'status' => 'pending',
        ]);

        $gatewayService = new GatewayService();
        $cardData = [
            'cardNumber' => '5569000000006063',
            'cvv' => '010',
        ];

        $result = $gatewayService->processTransaction($transaction, $cardData);

        $this->assertTrue($result['success']);
        $this->assertArrayHasKey('gateway', $result);
        $this->assertArrayHasKey('external_id', $result);

        $transaction->refresh();
        $this->assertEquals('completed', $transaction->status);
        $this->assertNotNull($transaction->external_id);
    }

    public function test_gateway_service_fails_with_invalid_card()
    {
        $client = Client::create([
            'name' => 'Test Client',
            'email' => 'test@example.com',
        ]);

        $transaction = Transaction::create([
            'client_id' => $client->id,
            'amount' => 10.99,
            'card_last_numbers' => '6063',
            'status' => 'pending',
        ]);

        $gatewayService = new GatewayService();
        $cardData = [
            'cardNumber' => '5569000000006063',
            'cvv' => '100',
        ];

        $result = $gatewayService->processTransaction($transaction, $cardData);

        $this->assertFalse($result['success']);

        $transaction->refresh();
        $this->assertEquals('failed', $transaction->status);
    }

    public function test_gateway_service_refunds_transaction()
    {
        $client = Client::create([
            'name' => 'Test Client',
            'email' => 'test@example.com',
        ]);

        $gateway = Gateway::where('name', 'Gateway 1')->first();

        $transaction = Transaction::create([
            'client_id' => $client->id,
            'gateway_id' => $gateway->id,
            'amount' => 10.99,
            'card_last_numbers' => '6063',
            'status' => 'completed',
            'external_id' => 'test-transaction-id',
        ]);

        $gatewayService = new GatewayService();
        $result = $gatewayService->refundTransaction($transaction);

        $this->assertTrue($result['success']);

        $transaction->refresh();
        $this->assertEquals('refunded', $transaction->status);
    }
}
