<?php

declare(strict_types=1);

namespace App\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'exists:customers,id'],
            'product_description' => ['required', 'string', 'max:255'],
            'product_price' => ['required', 'numeric', 'min:0.01'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'deposit_amount' => ['required', 'numeric', 'min:0'],
            'expires_at' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            'negotiation_snapshot_id' => ['nullable', 'exists:negotiation_snapshots,id'],
            'trade_in_model' => ['nullable', 'string', 'max:255'],
            'trade_in_storage' => ['nullable', 'string', 'max:50'],
            'trade_in_color' => ['nullable', 'string', 'max:100'],
            'trade_in_battery' => ['nullable', 'integer', 'min:0', 'max:100'],
            'trade_in_value' => ['nullable', 'numeric', 'min:0'],
            'payment_simulation' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'customer_id' => 'cliente',
            'product_description' => 'descrição do produto',
            'product_price' => 'preço de venda',
            'cost_price' => 'preço de custo',
            'deposit_amount' => 'valor do sinal',
            'expires_at' => 'data limite',
            'notes' => 'observações',
            'trade_in_model' => 'modelo do trade-in',
            'trade_in_storage' => 'armazenamento do trade-in',
            'trade_in_color' => 'cor do trade-in',
            'trade_in_battery' => 'bateria do trade-in',
            'trade_in_value' => 'valor do trade-in',
            'payment_simulation' => 'condição de pagamento',
        ];
    }
}
