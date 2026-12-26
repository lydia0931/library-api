<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'items'               => 'required|array|min:1',
            'items.*.book_id'     => 'required|integer|distinct|exists:books,id',
            'items.*.quantity'    => 'required|integer|min:1',
            'items.*.return_date' => 'required|date|after:today',
            'location.address'    => 'required|string|max:255',
            'location.latitude'   => 'nullable|numeric|between:-90,90',
            'location.longitude'  => 'nullable|numeric|between:-180,180',
            'payment.method'      => 'required|in:cash,wallet',
            'payment.info'        => 'nullable|string|max:255',
        ];
    }
}
