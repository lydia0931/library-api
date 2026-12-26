<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private OrderService $orders)
    {
    }

    // POST /orders
    public function store(StoreOrderRequest $request)
    {
        $order = $this->orders->create($request->user(), $request->validated());

        return response()->json(OrderResource::make($order)->resolve(), 201);
    }

    // GET /orders/my
    public function my(Request $request)
    {
        $orders = $request->user()->orders()->with('items.book')->latest()->get();

        return response()->json(OrderResource::collection($orders)->resolve());
    }

    // GET /orders
    public function index(Request $request)
    {
        $orders = Order::with('items.book', 'user')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->status))
            ->latest()
            ->get();

        return response()->json(OrderResource::collection($orders)->resolve());
    }

    // GET /orders/{order}
    public function show(Order $order)
    {
        $order->load('items.book', 'user');

        return response()->json(OrderResource::make($order)->resolve());
    }

    // PATCH /orders/{id}/status  (preparing → sent → received)
    public function updateStatus(Request $request, int $id)
    {
        $data = $request->validate(['status' => 'required|in:sent,received']);

        $order = $this->orders->changeStatus($id, $data['status']);

        return response()->json($order->only('id', 'status'));
    }

    // PATCH /orders/{order}/payment
    public function updatePayment(Request $request, Order $order)
    {
        $data = $request->validate(['payment_status' => 'required|in:unpaid,paid']);

        // طلبيات المحفظة مدفوعة تلقائياً وما بتتغير
        abort_if($order->payment_method === 'wallet', 422, 'الطلبية مدفوعة من المحفظة');

        $order->update($data);

        return response()->json($order->only('id', 'payment_status'));
    }

    // PATCH /orders/my/{id}/received  (المستعير بيأكد الاستلام)
    public function confirmReceived(Request $request, int $id)
    {
        $order = $request->user()->orders()->findOrFail($id);
        $order = $this->orders->changeStatus($order->id, Order::STATUS_RECEIVED);

        return response()->json($order->only('id', 'status'));
    }
}
