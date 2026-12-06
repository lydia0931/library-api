<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    private function range(Request $request): array
    {
        $data = $request->validate([
            'from' => 'required|date',
            'to'   => 'required|date|after_or_equal:from',
        ]);

        return [$data['from'], $data['to']];
    }

    // GET /reports/orders
    public function orders(Request $request)
    {
        [$from, $to] = $this->range($request);
        $user = $request->user();

        $query = Order::whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59']);

        if ($user->role === 'borrower') {
            $query->where('user_id', $user->id);
        }

        $byStatus = (clone $query)
            ->select('status', DB::raw('count(*) as count'))
            ->groupBy('status')
            ->pluck('count', 'status');

        return response()->json([
            'from'         => $from,
            'to'           => $to,
            'total_orders' => (clone $query)->count(),
            'by_status'    => [
                'preparing' => (int) ($byStatus['preparing'] ?? 0),
                'sent'      => (int) ($byStatus['sent'] ?? 0),
                'received'  => (int) ($byStatus['received'] ?? 0),
            ],
        ]);
    }

    // GET /reports/books
    public function books(Request $request)
    {
        [$from, $to] = $this->range($request);
        $user = $request->user();

        // الكتب المستعارة فعلياً = طلبيات بحالة sent أو received
        $query = OrderItem::join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereBetween('orders.created_at', [$from . ' 00:00:00', $to . ' 23:59:59'])
            ->whereIn('orders.status', ['sent', 'received']);

        if ($user->role === 'borrower') {
            $query->where('orders.user_id', $user->id);
        }

        $total = (int) (clone $query)->sum('order_items.quantity');

        $top = (clone $query)
            ->join('books', 'books.id', '=', 'order_items.book_id')
            ->select('books.id as book_id', 'books.name as book_name', DB::raw('SUM(order_items.quantity) as borrowed'))
            ->groupBy('books.id', 'books.name')
            ->orderByDesc('borrowed')
            ->limit(5)
            ->get()
            ->map(fn ($r) => [
                'book_id'   => $r->book_id,
                'book_name' => $r->book_name,
                'borrowed'  => (int) $r->borrowed,
            ]);

        return response()->json([
            'from'                 => $from,
            'to'                   => $to,
            'total_books_borrowed' => $total,
            'top_books'            => $top,
        ]);
    }
}