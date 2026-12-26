<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    // POST /wallet/top-up  (صاحب المكتبة بيشحن رصيد مستعير)
    public function topUp(Request $request)
    {
        $data = $request->validate([
            'phone'  => 'required|string',
            'amount' => 'required|numeric|min:1|max:1000000',
        ]);

        $borrower = User::where('phone', $data['phone'])->where('role', 'borrower')->firstOrFail();

        $borrower->increment('balance', $data['amount']);

        return response()->json([
            'phone'   => $borrower->phone,
            'balance' => (float) $borrower->balance,
        ]);
    }
}
