<?php

namespace App\Services;

use App\Models\Gateway;
use App\Models\Transaction;
use Illuminate\Support\Facades\Http;
use Exception;

class GatewayService
{
    protected $gateway1Url;
    protected $gateway2Url;
    protected $gateway2Token;
    protected $gateway2Secret;

    public function __construct()
    {
        $this->gateway1Url = env('GATEWAY_1_URL', 'http://localhost:3001');
        $this->gateway2Url = env('GATEWAY_2_URL', 'http://localhost:3002');
        $this->gateway2Token = env('GATEWAY_2_TOKEN');
        $this->gateway2Secret = env('GATEWAY_2_SECRET');
    }

    public function processTransaction(Transaction $transaction, $cardData)
    {
        $gateways = Gateway::active()->orderedByPriority()->get();
        
        foreach ($gateways as $gateway) {
            try {
                $result = $this->processWithGateway($gateway, $transaction, $cardData);
                
                if ($result['success']) {
                    $transaction->update([
                        'external_id' => $result['external_id'],
                        'status' => 'completed',
                        'gateway_id' => $gateway->id,
                    ]);
                    
                    return [
                        'success' => true,
                        'gateway' => $gateway->name,
                        'external_id' => $result['external_id'],
                    ];
                }
            } catch (Exception $e) {
                \Log::error("Gateway {$gateway->name} failed: " . $e->getMessage());
                continue;
            }
        }

        $transaction->update(['status' => 'failed']);
        
        return [
            'success' => false,
            'error' => 'All gateways failed to process the transaction',
        ];
    }

    private function processWithGateway(Gateway $gateway, Transaction $transaction, $cardData)
    {
        if ($gateway->name === 'Gateway 1') {
            return $this->processWithGateway1($transaction, $cardData);
        } elseif ($gateway->name === 'Gateway 2') {
            return $this->processWithGateway2($transaction, $cardData);
        }

        throw new Exception("Unknown gateway: {$gateway->name}");
    }

    private function processWithGateway1(Transaction $transaction, $cardData)
    {
        $loginResponse = Http::post("{$this->gateway1Url}/login", [
            'email' => 'dev@betalent.tech',
            'token' => 'FEC9BB078BF338F464F96B48089EB498',
        ]);

        if (!$loginResponse->successful()) {
            throw new Exception('Gateway 1 login failed');
        }

        $token = $loginResponse->json('token');

        $response = Http::withToken($token)
            ->post("{$this->gateway1Url}/transactions", [
                'amount' => (int)($transaction->amount * 100),
                'name' => $transaction->client->name,
                'email' => $transaction->client->email,
                'cardNumber' => $cardData['cardNumber'],
                'cvv' => $cardData['cvv'],
            ]);

        if (!$response->successful()) {
            throw new Exception('Gateway 1 transaction failed: ' . $response->body());
        }

        $data = $response->json();

        return [
            'success' => true,
            'external_id' => $data['id'] ?? null,
        ];
    }

    private function processWithGateway2(Transaction $transaction, $cardData)
    {
        $response = Http::withHeaders([
            'Gateway-Auth-Token' => $this->gateway2Token,
            'Gateway-Auth-Secret' => $this->gateway2Secret,
        ])->post("{$this->gateway2Url}/transacoes", [
            'valor' => (int)($transaction->amount * 100),
            'nome' => $transaction->client->name,
            'email' => $transaction->client->email,
            'numeroCartao' => $cardData['cardNumber'],
            'cvv' => $cardData['cvv'],
        ]);

        if (!$response->successful()) {
            throw new Exception('Gateway 2 transaction failed: ' . $response->body());
        }

        $data = $response->json();

        return [
            'success' => true,
            'external_id' => $data['id'] ?? null,
        ];
    }

    public function refundTransaction(Transaction $transaction)
    {
        $gateway = $transaction->gateway;

        if ($gateway->name === 'Gateway 1') {
            return $this->refundWithGateway1($transaction);
        } elseif ($gateway->name === 'Gateway 2') {
            return $this->refundWithGateway2($transaction);
        }

        throw new Exception("Unknown gateway for refund: {$gateway->name}");
    }

    private function refundWithGateway1(Transaction $transaction)
    {
        $loginResponse = Http::post("{$this->gateway1Url}/login", [
            'email' => 'dev@betalent.tech',
            'token' => 'FEC9BB078BF338F464F96B48089EB498',
        ]);

        if (!$loginResponse->successful()) {
            throw new Exception('Gateway 1 login failed for refund');
        }

        $token = $loginResponse->json('token');

        $response = Http::withToken($token)
            ->post("{$this->gateway1Url}/transactions/{$transaction->external_id}/charge_back");

        if (!$response->successful()) {
            throw new Exception('Gateway 1 refund failed: ' . $response->body());
        }

        $transaction->update(['status' => 'refunded']);

        return ['success' => true];
    }

    private function refundWithGateway2(Transaction $transaction)
    {
        $response = Http::withHeaders([
            'Gateway-Auth-Token' => $this->gateway2Token,
            'Gateway-Auth-Secret' => $this->gateway2Secret,
        ])->post("{$this->gateway2Url}/transacoes/reembolso", [
            'id' => $transaction->external_id,
        ]);

        if (!$response->successful()) {
            throw new Exception('Gateway 2 refund failed: ' . $response->body());
        }

        $transaction->update(['status' => 'refunded']);

        return ['success' => true];
    }
}
