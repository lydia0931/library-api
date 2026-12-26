<?php

namespace App\Services;

use App\Models\Book;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function create(User $borrower, array $data): Order
    {
        $total = $this->calculateTotal($data['items']);

        return DB::transaction(function () use ($borrower, $data, $total) {
            $paidByWallet = $data['payment']['method'] === 'wallet';

            if ($paidByWallet) {
                $this->payFromWallet($borrower, $total);
            }

            $order = $borrower->orders()->create([
                'total'          => $total,
                'payment_status' => $paidByWallet ? 'paid' : 'unpaid',
                'payment_method' => $data['payment']['method'],
                'payment_info'   => $data['payment']['info'] ?? null,
                'address'        => $data['location']['address'],
                'latitude'       => $data['location']['latitude'] ?? null,
                'longitude'      => $data['location']['longitude'] ?? null,
            ]);

            $order->items()->createMany($data['items']);

            // لقراءة القيم الافتراضية من قاعدة البيانات (status, payment_status)
            return $order->refresh();
        });
    }

    public function changeStatus(int $orderId, string $status): Order
    {
        return DB::transaction(function () use ($orderId, $status) {
            $order = Order::with('items')->lockForUpdate()->findOrFail($orderId);

            if ((Order::NEXT_STATUS[$order->status] ?? null) !== $status) {
                throw ValidationException::withMessages([
                    'status' => ['انتقال غير مسموح للحالة الحالية'],
                ]);
            }

            // الكمية تنقص مرة واحدة فقط، عند الإرسال
            if ($status === Order::STATUS_SENT) {
                $this->decrementStock($order);
            }

            $order->update(['status' => $status]);

            return $order;
        });
    }

    private function calculateTotal(array $items): float
    {
        $total = 0;

        foreach ($items as $item) {
            $book = Book::findOrFail($item['book_id']);

            if ($book->quantity < $item['quantity']) {
                throw ValidationException::withMessages([
                    'items' => ["الكمية غير كافية للكتاب: {$book->name}"],
                ]);
            }

            $total += $book->price * $item['quantity'];
        }

        return round($total, 2);
    }

    private function payFromWallet(User $borrower, float $total): void
    {
        // القفل بيمنع صرف نفس الرصيد بطلبيتين بنفس اللحظة
        $user = User::lockForUpdate()->findOrFail($borrower->id);

        if ($user->balance < $total) {
            throw ValidationException::withMessages([
                'payment' => ['رصيد المحفظة غير كافٍ'],
            ]);
        }

        $user->decrement('balance', $total);
    }

    private function decrementStock(Order $order): void
    {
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
}
