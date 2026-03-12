<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionProduct;
use App\Services\GatewayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class TransactionController extends Controller
{
    protected $gatewayService;

    public function __construct(GatewayService $gatewayService)
    {
        $this->gatewayService = $gatewayService;
    }

    public function purchase(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'client_name' => 'required|string|max:255',
            'client_email' => 'required|email|max:255',
            'products' => 'required|array|min:1',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.quantity' => 'required|integer|min:1',
            'card_number' => 'required|string|size:16',
            'cvv' => 'required|string|size:3',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            DB::beginTransaction();

            $client = Client::firstOrCreate(
                ['email' => $request->client_email],
                ['name' => $request->client_name]
            );

            $totalAmount = 0;
            $productData = [];

            foreach ($request->products as $productRequest) {
                $product = Product::findOrFail($productRequest['product_id']);
                $subtotal = $product->amount * $productRequest['quantity'];
                $totalAmount += $subtotal;
                
                $productData[] = [
                    'product_id' => $product->id,
                    'quantity' => $productRequest['quantity'],
                    'subtotal' => $subtotal,
                ];
            }

            $transaction = Transaction::create([
                'client_id' => $client->id,
                'amount' => $totalAmount,
                'card_last_numbers' => substr($request->card_number, -4),
                'status' => 'pending',
            ]);

            foreach ($productData as $data) {
                TransactionProduct::create([
                    'transaction_id' => $transaction->id,
                    'product_id' => $data['product_id'],
                    'quantity' => $data['quantity'],
                ]);
            }

            $cardData = [
                'cardNumber' => $request->card_number,
                'cvv' => $request->cvv,
            ];

            $result = $this->gatewayService->processTransaction($transaction, $cardData);

            DB::commit();

            if ($result['success']) {
                return response()->json([
                    'success' => true,
                    'message' => 'Purchase completed successfully',
                    'transaction' => [
                        'id' => $transaction->id,
                        'amount' => $transaction->amount,
                        'status' => $transaction->status,
                        'gateway' => $result['gateway'],
                        'external_id' => $result['external_id'],
                        'client' => [
                            'name' => $client->name,
                            'email' => $client->email,
                        ],
                        'products' => $transaction->products()->get()->map(function ($product) use ($productData) {
                            $productDataItem = collect($productData)->firstWhere('product_id', $product->id);
                            return [
                                'id' => $product->id,
                                'name' => $product->name,
                                'amount' => $product->amount,
                                'quantity' => $productDataItem['quantity'],
                                'subtotal' => $productDataItem['subtotal'],
                            ];
                        }),
                    ]
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => $result['error'],
                    'transaction_id' => $transaction->id,
                ], 500);
            }

        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'message' => 'Purchase failed: ' . $e->getMessage()
            ], 500);
        }
    }

    public function index(Request $request)
    {
        if (!auth()->user()->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        $transactions = Transaction::with(['client', 'gateway', 'products'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $transactions
        ]);
    }

    public function show(Request $request, $id)
    {
        if (!auth()->user()->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        $transaction = Transaction::with(['client', 'gateway', 'products'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $transaction
        ]);
    }

    public function refund(Request $request, $id)
    {
        if (!auth()->user()->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        $transaction = Transaction::findOrFail($id);

        if (!$transaction->isCompleted()) {
            return response()->json([
                'success' => false,
                'message' => 'Only completed transactions can be refunded'
            ], 422);
        }

        if ($transaction->isRefunded()) {
            return response()->json([
                'success' => false,
                'message' => 'Transaction already refunded'
            ], 422);
        }

        try {
            $result = $this->gatewayService->refundTransaction($transaction);

            return response()->json([
                'success' => true,
                'message' => 'Refund completed successfully',
                'transaction' => $transaction->fresh()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Refund failed: ' . $e->getMessage()
            ], 500);
        }
    }
}
