<?php

namespace App\Http\Controllers;

use App\Models\TopUpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TopUpRequestController extends Controller
{
    // POST /wallet/requests  (المستعير بيطلب شحن)
    public function store(Request $request)
    {
        $data = $request->validate([
            'amount'    => 'required|numeric|min:1|max:1000000',
            'reference' => 'required|string|max:100|unique:top_up_requests,reference',
        ]);

        $topUp = TopUpRequest::create($data + ['user_id' => $request->user()->id]);

        return response()->json($topUp->refresh(), 201);
    }

    // GET /wallet/requests/my
    public function my(Request $request)
    {
        return response()->json(
            TopUpRequest::where('user_id', $request->user()->id)->latest()->get()
        );
    }

    // GET /wallet/requests  (صاحب المكتبة)
    public function index()
    {
        return response()->json(TopUpRequest::with('user:id,name,phone')->latest()->get());
    }

    // PATCH /wallet/requests/{id}  (موافقة أو رفض)
    public function update(Request $request, int $id)
    {
        $data = $request->validate(['status' => 'required|in:approved,rejected']);

        $topUp = DB::transaction(function () use ($data, $id) {
            $topUp = TopUpRequest::lockForUpdate()->findOrFail($id);

            // كل طلب بينعالج مرة وحدة، حتى ما ينشحن الرصيد مرتين
            abort_if($topUp->status !== 'pending', 422, 'الطلب معالج من قبل');

            if ($data['status'] === 'approved') {
                $topUp->user->increment('balance', $topUp->amount);
            }

            $topUp->update($data);

            return $topUp;
        });

        return response()->json($topUp->only('id', 'status'));
    }
}
