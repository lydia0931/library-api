<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    // ---------- أدوات مساعدة ----------

    private function requireRole(Request $request, string $role): void
    {
        if ($request->user()->role !== $role) {
            abort(response()->json(['message' => 'غير مسموح لهذا الدور'], 403));
        }
    }

    private function format(Order $order, bool $withUser = false): array
    {
        $order->loadMissing('items.book', 'user');

        $data = [
            'id'             => $order->id,
            'status'         => $order->status,
            'payment_status' => $order->payment_status,
            'address'        => $order->address,
            'items'          => $order->items->map(fn ($i) => [
                'book_id'     => $i->book_id,
                'book_name'   => $i->book?->name,
                'quantity'    => $i->quantity,
                'return_date' => $i->return_date,
            ])->values(),
            'created_at'     => $order->created_at->toISOString(),
        ];

        if ($withUser) {
            $data['user'] = $order->user->only('id', 'name', 'phone');
        }

        return $data;
    }

    // ---------- المستعير ----------

    // POST /orders
    public function store(Request $request)
    {
        $this->requireRole($request, 'borrower');

        $data = $request->validate([
            'items'                => 'required|array|min:1',
            'items.*.book_id'      => 'required|integer|distinct|exists:books,id',
            'items.*.quantity'     => 'required|integer|min:1',
            'items.*.return_date'  => 'required|date|after:today',
            'location.address'     => 'required|string|max:255',
            'location.latitude'    => 'nullable|numeric',
            'location.longitude'   => 'nullable|numeric',
            'payment.method'       => 'required|string|max:50',
            'payment.info'         => 'nullable|string|max:255',
        ]);

        // التأكد من الكمية المتوفرة
        foreach ($data['items'] as $item) {
            $book = Book::find($item['book_id']);
            if ($book->quantity < $item['quantity']) {
                throw ValidationException::withMessages([
                    'items' => ["الكمية غير كافية للكتاب: {$book->name}"],
                ]);
            }
        }

        $order = DB::transaction(function () use ($request, $data) {
            $order = Order::create([
                'user_id'        => $request->user()->id,
                'payment_method' => $data['payment']['method'],
                'payment_info'   => $data['payment']['info'] ?? null,
                'address'        => $data['location']['address'],
                'latitude'       => $data['location']['latitude'] ?? null,
                'longitude'      => $data['location']['longitude'] ?? null,
            ]);

            foreach ($data['items'] as $item) {
                $order->items()->create([
                    'book_id'     => $item['book_id'],
                    'quantity'    => $item['quantity'],
                    'return_date' => $item['return_date'],
                ]);
            }

            return $order;
        });
        return response()->json($this->format($order->fresh()), 201);
    }

    // GET /orders/my
    public function my(Request $request)
    {
        $this->requireRole($request, 'borrower');

        $orders = Order::with('items.book')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get()
            ->map(fn ($o) => $this->format($o));

        return response()->json($orders);
    }

    // ---------- صاحب المكتبة ----------

    // GET /orders
    public function index(Request $request)
    {
        $this->requireRole($request, 'owner');

        $query = Order::with('items.book', 'user')->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return response()->json(
            $query->get()->map(fn ($o) => $this->format($o, true))
        );
    }

    // GET /orders/{id}
    public function show(Request $request, $id)
    {
        $this->requireRole($request, 'owner');

        $order = Order::with('items.book', 'user')->findOrFail($id);

        return response()->json($this->format($order, true));
    }
    // PATCH /orders/{id}/status  (preparing → sent → received)
    public function updateStatus(Request $request, $id)
    {
        $this->requireRole($request, 'owner');

        $data = $request->validate(['status' => 'required|in:sent,received']);

        $order = DB::transaction(function () use ($id, $data) {
            $order = Order::with('items')->lockForUpdate()->findOrFail($id);

            $next = ['preparing' => 'sent', 'sent' => 'received'];

            if (($next[$order->status] ?? null) !== $data['status']) {
                throw ValidationException::withMessages([
                    'status' => ['انتقال غير مسموح للحالة الحالية'],
                ]);
            }

            // تنقيص الكمية يصير مرة وحدة، عند الانتقال إلى sent فقط
            if ($data['status'] === 'sent') {
                foreach ($order->items as $item) {
                    $book = Book::lockForUpdate()->find($item->book_id);

                    if (!$book || $book->quantity < $item->quantity) {
                        throw ValidationException::withMessages([
                            'status' => ['كمية غير كافية للكتاب: ' . ($book->name ?? $item->book_id)],
                        ]);
                    }

                    $book->decrement('quantity', $item->quantity);
                }
            }

            $order->update(['status' => $data['status']]);

            return $order;
        });

        return response()->json(['id' => $order->id, 'status' => $order->status]);
    }

    // PATCH /orders/{id}/payment
    public function updatePayment(Request $request, $id)
    {
        $this->requireRole($request, 'owner');

        $data = $request->validate(['payment_status' => 'required|in:unpaid,paid']);

        $order = Order::findOrFail($id);
        $order->update(['payment_status' => $data['payment_status']]);

        return response()->json([
            'id'             => $order->id,
            'payment_status' => $order->payment_status,
        ]);
    }
}