<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use App\Models\Transaction;
use App\Models\Package;
use App\Models\User;
use Illuminate\Support\Str;

class PaymentController extends BaseController
{
    /**
     * Memproses permintaan pembayaran
     */
    public function process(Request $request)
    {
        try {
            $validator = \Validator::make($request->all(), [
                'package_id' => 'required|exists:packages,id',
            ]);
            
            if ($validator->fails()) {
                return $this->errorResponse('Invalid package ID', $validator->errors(), 422);
            }

            $package = Package::find($request->package_id);
            
            if (!$package) {
                return $this->errorResponse('Package not found', [], 404);
            }

            $transaction = Transaction::create([
                'user_id' => $request->user()->id,
                'product_id' => $package->id,
                'price' => $package->price,
                'status' => 'pending',
            ]);

            // Midtrans configuration
            \Midtrans\Config::$serverKey = config('midtrans.serverKey');
            \Midtrans\Config::$isProduction = (bool) config('midtrans.isProduction', false);
            \Midtrans\Config::$isSanitized = true;
            \Midtrans\Config::$is3ds = true;

            // Gunakan UUID untuk order_id yang aman dan unik
            $orderId = $transaction->id . '-' . Str::uuid()->toString();
            
            $params = array(
                'transaction_details' => array(
                    'order_id' => $orderId,
                    'gross_amount' => $transaction->price,
                ),
                'customer_details' => array(
                    'first_name' => $request->user()->firstname,
                    'last_name' => $request->user()->lastname,
                    'email' => $request->user()->email,
                ),
            );

            $snapToken = \Midtrans\Snap::getSnapToken($params);

            $transaction->snap_token = $snapToken;
            $transaction->order_id = $orderId; // Simpan order_id untuk referensi nanti
            $transaction->save();

            return $this->successResponse('Payment initiated successfully', [
                'transaction' => $transaction,
                'snap_token' => $snapToken
            ]);
        } catch (\Exception $e) {
            return $this->errorResponse('Failed to process payment: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Handle callback dari Midtrans
     */
    public function callback(Request $request)
    {
        try {
            $serverKey = config('midtrans.serverKey');
            $hashed = hash("sha512", $request->order_id . $request->status_code . $request->gross_amount . $serverKey);
            
            if ($hashed == $request->signature_key) {
                // Ekstrak ID transaksi dari order_id (format: {id}-{uuid})
                $transactionId = explode('-', $request->order_id)[0];
                $transaction = Transaction::where('id', $transactionId)->first();
                
                if (!$transaction) {
                    \Log::error('Callback: Transaction not found', ['order_id' => $request->order_id]);
                    return $this->errorResponse('Transaction not found', [], 404);
                }
                
                $transaction->status = $request->transaction_status;
                $transaction->save();
                
                // If payment successful, update user package
                if (in_array($request->transaction_status, ['settlement', 'capture'])) {
                    $user = User::find($transaction->user_id);
                    if ($user) {
                        $user->package_expired_at = Carbon::now()->addMonth(1);
                        $user->tier = 'PRO';
                        $user->ischatting = null; // Set to null for PRO users (unlimited)
                        $user->save();
                    }
                }
                
                return $this->successResponse('Callback processed successfully');
            }
            
            return $this->errorResponse('Invalid signature', [], 403);
        } catch (\Exception $e) {
            \Log::error('Callback error: ' . $e->getMessage());
            return $this->errorResponse('Failed to process callback: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Mendapatkan daftar transaksi pengguna
     */
    public function getTransactions(Request $request)
    {
        try {
            $transactions = Transaction::where('user_id', $request->user()->id)
                ->with('package:id,name,price') // Eager load package details
                ->latest()
                ->get();
            
            return $this->successResponse('Transactions retrieved successfully', $transactions);
        } catch (\Exception $e) {
            return $this->errorResponse('Failed to retrieve transactions: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Mendapatkan detail transaksi
     */
    public function getTransaction(Request $request, $id)
    {
        try {
            $transaction = Transaction::where('id', $id)
                ->where('user_id', $request->user()->id)
                ->with('package:id,name,price')
                ->first();
                
            if (!$transaction) {
                return $this->errorResponse('Transaction not found', [], 404);
            }
            
            return $this->successResponse('Transaction retrieved successfully', $transaction);
        } catch (\Exception $e) {
            return $this->errorResponse('Failed to retrieve transaction: ' . $e->getMessage(), [], 500);
        }
    }
}