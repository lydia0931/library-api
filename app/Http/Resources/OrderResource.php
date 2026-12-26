<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('items.book');

        $data = [
            'id'             => $this->id,
            'status'         => $this->status,
            'payment_status' => $this->payment_status,
            'payment_method' => $this->payment_method,
            'total'          => (float) $this->total,
            'address'        => $this->address,
            'items'          => $this->items->map(fn ($item) => [
                'book_id'     => $item->book_id,
                'book_name'   => $item->book?->name,
                'quantity'    => $item->quantity,
                'return_date' => $item->return_date,
            ])->values()->all(),
            'created_at'     => $this->created_at->toISOString(),
        ];

        // بيانات المستعير تظهر فقط عندما يتم تحميلها (شاشات صاحب المكتبة)
        if ($this->resource->relationLoaded('user')) {
            $data['user'] = $this->user->only('id', 'name', 'phone');
        }

        return $data;
    }
}
