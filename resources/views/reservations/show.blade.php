<x-app-layout>
    <x-slot name="title">Detalhes da Reserva</x-slot>
    <div class="py-4">
        <div class="px-6 lg:px-8">
            @if(session('success'))
                <div class="mb-4">
                    <x-alert type="success">{{ session('success') }}</x-alert>
                </div>
            @endif

            @if(session('error'))
                <div class="mb-4">
                    <x-alert type="error">{{ session('error') }}</x-alert>
                </div>
            @endif

            <!-- Cabeçalho -->
            <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 1.5rem;">
                <div style="display: flex; align-items: center;">
                    <a href="{{ route('reservations.index') }}" style="margin-right: 1rem; padding: 0.5rem; color: #818181; border-radius: 0.5rem;"
                       onmouseover="this.style.backgroundColor='#222222'" onmouseout="this.style.backgroundColor='transparent'">
                        <svg style="height: 1.5rem; width: 1.5rem;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                        </svg>
                    </a>
                    <div>
                        <h1 style="font-size: 1.5rem; font-weight: 700; color: #e3e3e3;">{{ $reservation->reservation_number }}</h1>
                        <p style="font-size: 0.875rem; color: #818181;">Criada em {{ $reservation->created_at->format('d/m/Y H:i') }}</p>
                    </div>
                </div>
                <div style="display: flex; gap: 0.5rem;">
                    @if($reservation->status !== App\Domain\Reservation\Enums\ReservationStatus::Converted && 
                        $reservation->status !== App\Domain\Reservation\Enums\ReservationStatus::Cancelled)
                        <a href="{{ route('reservations.edit', $reservation) }}"
                           style="display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.5rem 1rem; background: rgba(59,130,246,0.1); color: #2563eb; font-weight: 500; font-size: 0.875rem; border-radius: 0.5rem; text-decoration: none; border: 1px solid rgba(59,130,246,0.35);"
                           onmouseover="this.style.background='rgba(59,130,246,0.15)'" onmouseout="this.style.background='rgba(59,130,246,0.15)'">
                            <svg style="width: 1rem; height: 1rem;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                            Editar
                        </a>
                    @endif
                    @if($reservation->canConvert())
                        <a href="{{ route('reservations.convert', $reservation) }}" 
                           style="display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.5rem 1rem; background: #16a34a; color: white; font-weight: 500; font-size: 0.875rem; border-radius: 0.5rem; text-decoration: none;"
                           onmouseover="this.style.background='#15803d'" onmouseout="this.style.background='#16a34a'">
                            <svg style="width: 1rem; height: 1rem;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                            Converter em Venda
                        </a>
                    @endif
                </div>
            </div>

            <!-- Status Banner -->
            @php
                $statusColors = [
                    'active' => ['bg' => 'rgba(16,185,129,0.15)', 'border' => '#86efac', 'color' => '#16a34a', 'icon' => 'M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z'],
                    'converted' => ['bg' => 'rgba(59,130,246,0.15)', 'border' => '#93c5fd', 'color' => '#2563eb', 'icon' => 'M5 13l4 4L19 7'],
                    'cancelled' => ['bg' => 'rgba(239,68,68,0.15)', 'border' => 'rgba(239,68,68,0.35)', 'color' => '#dc2626', 'icon' => 'M6 18L18 6M6 6l12 12'],
                    'expired' => ['bg' => '#1a1a1a', 'border' => 'rgba(255,255,255,0.08)', 'color' => '#6b7280', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
                ];
                $sc = $statusColors[$reservation->status->value] ?? $statusColors['active'];
            @endphp
            <div style="background: {{ $sc['bg'] }}; border: 1px solid {{ $sc['border'] }}; border-radius: 0.75rem; padding: 1rem; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 0.75rem;">
                <svg style="width: 1.5rem; height: 1.5rem; color: {{ $sc['color'] }};" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $sc['icon'] }}"/>
                </svg>
                <div style="flex: 1;">
                    <span style="font-weight: 600; color: {{ $sc['color'] }};">{{ $reservation->status->label() }}</span>
                    @if($reservation->status->isActive())
                        @if($reservation->is_overdue)
                            <span style="margin-left: 0.5rem; font-size: 0.875rem; color: #fca5a5;">- Vencida!</span>
                        @elseif($reservation->is_expiring_soon)
                            <span style="margin-left: 0.5rem; font-size: 0.875rem; color: #d97706;">- Vence em {{ $reservation->days_until_expiration }} dias</span>
                        @else
                            <span style="margin-left: 0.5rem; font-size: 0.875rem; color: #818181;">- Vence em {{ $reservation->expires_at->format('d/m/Y') }}</span>
                        @endif
                    @endif
                </div>
                @if($reservation->convertedSale)
                    <a href="{{ route('sales.show', $reservation->convertedSale) }}" style="font-size: 0.875rem; color: #2563eb; text-decoration: none;">
                        Ver Venda #{{ $reservation->convertedSale->sale_number }}
                    </a>
                @endif
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem;">
                <!-- Coluna Esquerda -->
                <div>
                    <!-- Cliente -->
                    <div style="background: #141414; border-radius: 0.75rem; border: 1px solid rgba(255,255,255,0.06); overflow: hidden; margin-bottom: 1.5rem;">
                        <div style="padding: 1rem; border-bottom: 1px solid rgba(255,255,255,0.06);">
                            <h3 style="font-weight: 600; color: #e3e3e3;">Cliente</h3>
                        </div>
                        <div style="padding: 1.25rem;">
                            <div style="font-size: 1.125rem; font-weight: 600; color: #e3e3e3;">{{ $reservation->customer?->name ?? 'Não informado' }}</div>
                            @if($reservation->customer)
                                <div style="margin-top: 0.5rem; font-size: 0.875rem; color: #818181;">
                                    @if($reservation->customer->phone)
                                        <div>{{ $reservation->customer->formatted_phone }}</div>
                                    @endif
                                    @if($reservation->customer->instagram)
                                        <div>{{ $reservation->customer->formatted_instagram }}</div>
                                    @endif
                                </div>
                                <a href="{{ route('customers.show', $reservation->customer) }}" style="display: inline-block; margin-top: 0.75rem; font-size: 0.875rem; color: #2563eb; text-decoration: none;">
                                    Ver perfil do cliente
                                </a>
                            @endif
                        </div>
                    </div>

                    <!-- Produto -->
                    <div style="background: #141414; border-radius: 0.75rem; border: 1px solid rgba(255,255,255,0.06); overflow: hidden; margin-bottom: 1.5rem;">
                        <div style="padding: 1rem; border-bottom: 1px solid rgba(255,255,255,0.06); display: flex; justify-content: space-between; align-items: center;">
                            <h3 style="font-weight: 600; color: #e3e3e3;">Produto Reservado</h3>
                            @php
                                $sourceColors = [
                                    'stock' => ['bg' => 'rgba(16,185,129,0.15)', 'color' => '#16a34a', 'label' => 'Estoque'],
                                    'quotation' => ['bg' => 'rgba(59,130,246,0.15)', 'color' => '#2563eb', 'label' => 'Cotação'],
                                    'manual' => ['bg' => 'rgba(245,158,11,0.15)', 'color' => '#d97706', 'label' => 'Manual'],
                                ];
                                $src = $sourceColors[$reservation->source ?? 'stock'] ?? $sourceColors['stock'];
                            @endphp
                            <span style="font-size: 0.625rem; padding: 0.125rem 0.5rem; border-radius: 1rem; font-weight: 500; background: {{ $src['bg'] }}; color: {{ $src['color'] }};">
                                {{ $src['label'] }}
                            </span>
                        </div>
                        <div style="padding: 1.25rem;">
                            <div style="font-size: 1.125rem; font-weight: 600; color: #e3e3e3;">{{ $reservation->product_name }}</div>
                            @if($reservation->product)
                                <div style="margin-top: 0.5rem; font-size: 0.875rem; color: #818181;">
                                    <div>SKU: {{ $reservation->product->sku }}</div>
                                    @if($reservation->product->imei)
                                        <div>IMEI: {{ $reservation->product->imei }}</div>
                                    @endif
                                </div>
                            @endif
                            <div style="margin-top: 0.75rem; font-size: 1.25rem; font-weight: 700; color: #16a34a;">
                                {{ $reservation->formatted_product_price }}
                            </div>
                        </div>
                    </div>

                    <!-- Melhor Cotação -->
                    @if($bestQuotations->isNotEmpty())
                        @php
                            $best = $bestQuotations->first();
                            $hasManySuppliers = $bestQuotations->count() > 1;
                        @endphp
                        <div style="background: #141414; border-radius: 0.75rem; border: 1px solid rgba(255,255,255,0.06); overflow: hidden; margin-bottom: 1.5rem;">
                            <div style="padding: 1rem; background: rgba(59,130,246,0.1); border-bottom: 1px solid rgba(59,130,246,0.35); display: flex; justify-content: space-between; align-items: center;">
                                <h3 style="font-weight: 600; color: #93c5fd;">
                                    <svg style="width: 1.25rem; height: 1.25rem; display: inline; vertical-align: text-bottom; margin-right: 0.375rem;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/>
                                    </svg>
                                    Melhor Cotação
                                </h3>
                                @if($hasManySuppliers)
                                    <span style="font-size: 0.625rem; padding: 0.125rem 0.5rem; border-radius: 1rem; font-weight: 500; background: rgba(59,130,246,0.15); color: #2563eb;">
                                        {{ $bestQuotations->count() }} fornecedores
                                    </span>
                                @endif
                            </div>
                            <div style="padding: 1.25rem;">
                                {{-- Melhor fornecedor --}}
                                <div style="display: flex; align-items: start; gap: 0.75rem; margin-bottom: 1rem;">
                                    <div style="padding: 0.5rem; background: rgba(16,185,129,0.15); border-radius: 0.5rem; min-width: 2.25rem; text-align: center;">
                                        <svg style="width: 1.25rem; height: 1.25rem; color: #16a34a; margin: 0 auto;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                        </svg>
                                    </div>
                                    <div style="flex: 1;">
                                        <div style="font-size: 0.75rem; color: #818181;">Comprar de</div>
                                        <div style="font-weight: 700; color: #e3e3e3; font-size: 1.05rem;">{{ $best->supplier->name }}</div>
                                        <div style="font-size: 0.7rem; color: #666666; margin-top: 0.125rem;">
                                            {{ $best->supplier->origin?->label() ?? '' }}
                                            &middot; Cotado em {{ $best->quoted_at->format('d/m/Y') }}
                                        </div>
                                    </div>
                                </div>

                                {{-- Detalhamento de custos --}}
                                <div style="background: #1a1a1a; border-radius: 0.5rem; padding: 0.875rem; margin-bottom: 0.75rem;">
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem; font-size: 0.875rem;">
                                        <span style="color: #818181;">Preço do produto</span>
                                        <span style="font-weight: 500; color: #e3e3e3;">R$ {{ number_format((float) $best->unit_price, 2, ',', '.') }}</span>
                                    </div>
                                    @if($best->price_usd)
                                        <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem; font-size: 0.8rem;">
                                            <span style="color: #666666;">Preço USD</span>
                                            <span style="color: #818181;">US$ {{ number_format((float) $best->price_usd, 2, ',', '.') }}</span>
                                        </div>
                                    @endif
                                    @if($best->freight_percent > 0)
                                        <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem; font-size: 0.875rem;">
                                            <span style="color: #818181;">Frete ({{ number_format($best->freight_percent * 100, 0) }}%)</span>
                                            <span style="font-weight: 500; color: #d97706;">+ R$ {{ number_format($best->freight_cost, 2, ',', '.') }}</span>
                                        </div>
                                    @endif
                                    <div style="display: flex; justify-content: space-between; padding-top: 0.5rem; border-top: 1px solid rgba(255,255,255,0.06); font-size: 1rem;">
                                        <span style="font-weight: 700; color: #e3e3e3;">Total com frete</span>
                                        <span style="font-weight: 700; color: #16a34a;">R$ {{ number_format($best->total_cost, 2, ',', '.') }}</span>
                                    </div>
                                </div>

                                {{-- Comparação com custo da reserva --}}
                                @if($reservation->cost_price > 0)
                                    @php
                                        $costDiff = (float) $reservation->cost_price - $best->total_cost;
                                    @endphp
                                    @if(abs($costDiff) > 0.01)
                                        <div style="padding: 0.5rem 0.75rem; border-radius: 0.375rem; font-size: 0.8rem; display: flex; justify-content: space-between; align-items: center; {{ $costDiff > 0 ? 'background: rgba(16,185,129,0.1); color: #16a34a;' : 'background: rgba(239,68,68,0.1); color: #fca5a5;' }}">
                                            <span>{{ $costDiff > 0 ? 'Mais barato que o custo da reserva' : 'Mais caro que o custo da reserva' }}</span>
                                            <span style="font-weight: 700;">{{ $costDiff > 0 ? '-' : '+' }} R$ {{ number_format(abs($costDiff), 2, ',', '.') }}</span>
                                        </div>
                                    @endif
                                @endif

                                {{-- Outros fornecedores --}}
                                @if($hasManySuppliers)
                                    <details style="margin-top: 0.75rem;">
                                        <summary style="font-size: 0.8rem; color: #2563eb; cursor: pointer; font-weight: 500;">
                                            Ver outros {{ $bestQuotations->count() - 1 }} fornecedor(es)
                                        </summary>
                                        <div style="margin-top: 0.5rem;">
                                            @foreach($bestQuotations->skip(1) as $alt)
                                                <div style="display: flex; justify-content: space-between; align-items: center; padding: 0.5rem 0; border-bottom: 1px solid rgba(255,255,255,0.04); font-size: 0.8rem;">
                                                    <div>
                                                        <span style="font-weight: 500; color: #a4a4a4;">{{ $alt->supplier->name }}</span>
                                                        <span style="color: #666666; margin-left: 0.25rem;">{{ $alt->supplier->origin?->label() ?? '' }}</span>
                                                    </div>
                                                    <div style="text-align: right;">
                                                        <div style="font-weight: 600; color: #e3e3e3;">R$ {{ number_format($alt->total_cost, 2, ',', '.') }}</div>
                                                        @if($alt->freight_percent > 0)
                                                            <div style="font-size: 0.7rem; color: #666666;">
                                                                R$ {{ number_format((float) $alt->unit_price, 2, ',', '.') }} + {{ number_format($alt->freight_percent * 100, 0) }}% frete
                                                            </div>
                                                        @endif
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </details>
                                @endif
                            </div>
                        </div>
                    @endif

                    <!-- Pagamentos -->
                    <div style="background: #141414; border-radius: 0.75rem; border: 1px solid rgba(255,255,255,0.06); overflow: hidden;">
                        <div style="padding: 1rem; border-bottom: 1px solid rgba(255,255,255,0.06); display: flex; justify-content: space-between; align-items: center;">
                            <h3 style="font-weight: 600; color: #e3e3e3;">Pagamentos do Sinal</h3>
                        </div>
                        <div>
                            @if($reservation->payments->isEmpty())
                                <div style="padding: 2rem; text-align: center; color: #818181;">
                                    Nenhum pagamento registrado.
                                </div>
                            @else
                                <div style="overflow-x: auto;">
                                    <table style="width: 100%; border-collapse: collapse;">
                                        <thead>
                                            <tr style="border-bottom: 1px solid rgba(255,255,255,0.06);">
                                                <th style="padding: 0.5rem 1rem; text-align: left; font-size: 0.75rem; font-weight: 600; color: #818181;">Data</th>
                                                <th style="padding: 0.5rem 1rem; text-align: left; font-size: 0.75rem; font-weight: 600; color: #818181;">Forma</th>
                                                <th style="padding: 0.5rem 1rem; text-align: right; font-size: 0.75rem; font-weight: 600; color: #818181;">Valor</th>
                                                @if($reservation->isActive())
                                                    <th style="padding: 0.5rem 0.5rem; text-align: center; font-size: 0.75rem; font-weight: 600; color: #818181; width: 70px;"></th>
                                                @endif
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($reservation->payments as $payment)
                                                <tr style="border-bottom: 1px solid rgba(255,255,255,0.04);">
                                                    <td style="padding: 0.5rem 1rem; font-size: 0.875rem;">{{ $payment->paid_at->format('d/m/Y H:i') }}</td>
                                                    <td style="padding: 0.5rem 1rem; font-size: 0.875rem;">{{ $payment->payment_method->label() }}</td>
                                                    <td style="padding: 0.5rem 1rem; font-size: 0.875rem; text-align: right; font-weight: 600; color: #16a34a;">{{ $payment->formatted_amount }}</td>
                                                    @if($reservation->isActive())
                                                        <td style="padding: 0.5rem 0.5rem; text-align: center;">
                                                            <form method="POST" action="{{ route('reservations.payments.destroy', [$reservation, $payment]) }}"
                                                                  onsubmit="return confirm('Tem certeza que deseja estornar este pagamento de {{ $payment->formatted_amount }}?');"
                                                                  style="display: inline;">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit" title="Estornar pagamento"
                                                                        style="padding: 0.25rem 0.5rem; background: none; color: #fca5a5; font-size: 0.7rem; font-weight: 500; border: 1px solid rgba(239,68,68,0.35); border-radius: 0.25rem; cursor: pointer;"
                                                                        onmouseover="this.style.background='rgba(239,68,68,0.15)'" onmouseout="this.style.background='transparent'">
                                                                    Estornar
                                                                </button>
                                                            </form>
                                                        </td>
                                                    @endif
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif

                            @if($reservation->canReceivePayment())
                                <div style="padding: 1.25rem; border-top: 1px solid rgba(255,255,255,0.06);">
                                    <form method="POST" action="{{ route('reservations.payments.store', $reservation) }}" style="display: flex; gap: 0.75rem; flex-wrap: wrap; align-items: flex-end;">
                                        @csrf
                                        <div style="flex: 1; min-width: 100px;">
                                            <label style="display: block; font-size: 0.75rem; font-weight: 500; color: #818181; margin-bottom: 0.25rem;">Valor</label>
                                            <input type="number" name="amount" required min="0.01" step="0.01" value="{{ $reservation->deposit_pending }}"
                                                   style="width: 100%; padding: 0.5rem 0.625rem; background: #1a1a1a; color: #e3e3e3; border: 1px solid rgba(255,255,255,0.08); border-radius: 0.375rem; font-size: 0.875rem;">
                                        </div>
                                        <div style="flex: 1; min-width: 120px;">
                                            <label style="display: block; font-size: 0.75rem; font-weight: 500; color: #818181; margin-bottom: 0.25rem;">Forma</label>
                                            <select name="payment_method" required style="width: 100%; padding: 0.5rem 0.625rem; border: 1px solid rgba(255,255,255,0.08); border-radius: 0.375rem; font-size: 0.875rem; background: #141414;">
                                                @foreach($paymentMethods as $method)
                                                    <option value="{{ $method->value }}">{{ $method->label() }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <button type="submit" style="padding: 0.5rem 1rem; background: #111827; color: white; font-size: 0.875rem; font-weight: 500; border-radius: 0.375rem; border: none; cursor: pointer;">
                                            Registrar
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Coluna Direita -->
                <div>
                    <!-- Resumo Financeiro -->
                    <div style="background: #111827; border-radius: 0.75rem; padding: 1.25rem; color: white; margin-bottom: 1.5rem;">
                        <h3 style="font-weight: 600; margin-bottom: 1rem;">Resumo Financeiro</h3>

                        @if($reservation->cost_price > 0)
                            <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem; font-size: 0.8rem; opacity: 0.7;">
                                <span>Custo:</span>
                                <span>{{ $reservation->formatted_cost_price }}</span>
                            </div>
                        @endif
                        
                        <div style="display: flex; justify-content: space-between; margin-bottom: 0.75rem; font-size: 0.875rem;">
                            <span style="opacity: 0.8;">Valor de Venda:</span>
                            <span style="font-weight: 500;">{{ $reservation->formatted_product_price }}</span>
                        </div>

                        @if($reservation->cost_price > 0)
                            <div style="display: flex; justify-content: space-between; margin-bottom: 0.75rem; font-size: 0.8rem; color: {{ $reservation->profit >= 0 ? '#86efac' : '#fca5a5' }};">
                                <span>Lucro:</span>
                                <span style="font-weight: 600;">{{ $reservation->formatted_profit }}</span>
                            </div>
                        @endif
                        
                        <div style="display: flex; justify-content: space-between; margin-bottom: 0.75rem; font-size: 0.875rem; border-top: 1px solid rgba(255,255,255,0.1); padding-top: 0.75rem;">
                            <span style="opacity: 0.8;">Sinal Combinado:</span>
                            <span style="font-weight: 500;">{{ $reservation->formatted_deposit_amount }}</span>
                        </div>
                        
                        <div style="display: flex; justify-content: space-between; margin-bottom: 0.75rem; font-size: 0.875rem;">
                            <span style="opacity: 0.8;">Sinal Pago:</span>
                            <span style="font-weight: 600; color: #86efac;">{{ $reservation->formatted_deposit_paid }}</span>
                        </div>

                        <!-- Barra de progresso -->
                        <div style="margin: 1rem 0;">
                            <div style="display: flex; justify-content: space-between; margin-bottom: 0.25rem; font-size: 0.75rem; opacity: 0.8;">
                                <span>Progresso do sinal</span>
                                <span>{{ number_format($reservation->deposit_percent_paid, 0) }}%</span>
                            </div>
                            <div style="height: 8px; background: rgba(255,255,255,0.2); border-radius: 4px; overflow: hidden;">
                                <div style="height: 100%; background: #86efac; width: {{ $reservation->deposit_percent_paid }}%; transition: width 0.3s ease;"></div>
                            </div>
                        </div>

                        @if($reservation->deposit_pending > 0)
                            <div style="display: flex; justify-content: space-between; padding-top: 0.75rem; border-top: 1px solid rgba(255,255,255,0.2); font-size: 0.875rem; color: #fcd34d;">
                                <span>Sinal Pendente:</span>
                                <span style="font-weight: 600;">R$ {{ number_format($reservation->deposit_pending, 2, ',', '.') }}</span>
                            </div>
                        @endif

                        <div style="display: flex; justify-content: space-between; padding-top: 0.75rem; margin-top: 0.75rem; border-top: 1px solid rgba(255,255,255,0.2); font-size: 1.125rem;">
                            <span style="font-weight: 600;">Restante para Venda:</span>
                            <span style="font-weight: 700;">{{ $reservation->formatted_remaining_amount }}</span>
                        </div>
                    </div>

                    <!-- Informações -->
                    <div style="background: #141414; border-radius: 0.75rem; border: 1px solid rgba(255,255,255,0.06); overflow: hidden; margin-bottom: 1.5rem;">
                        <div style="padding: 1rem; border-bottom: 1px solid rgba(255,255,255,0.06);">
                            <h3 style="font-weight: 600; color: #e3e3e3;">Informações</h3>
                        </div>
                        <div style="padding: 1rem;">
                            <dl style="display: flex; flex-direction: column; gap: 0.75rem; font-size: 0.875rem;">
                                <div style="display: flex; justify-content: space-between;">
                                    <dt style="color: #818181;">Vendedor:</dt>
                                    <dd style="font-weight: 500; color: #e3e3e3;">{{ $reservation->user?->name }}</dd>
                                </div>
                                <div style="display: flex; justify-content: space-between;">
                                    <dt style="color: #818181;">Data da Reserva:</dt>
                                    <dd style="font-weight: 500; color: #e3e3e3;">{{ $reservation->created_at->format('d/m/Y H:i') }}</dd>
                                </div>
                                <div style="display: flex; justify-content: space-between;">
                                    <dt style="color: #818181;">Data Limite:</dt>
                                    <dd style="font-weight: 500; color: {{ $reservation->is_overdue ? '#dc2626' : ($reservation->is_expiring_soon ? '#d97706' : '#e3e3e3') }};">
                                        {{ $reservation->expires_at->format('d/m/Y') }}
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    </div>

                    @if($reservation->trade_in_model || $reservation->payment_simulation)
                        <div style="background: #141414; border-radius: 0.75rem; border: 1px solid rgba(255,255,255,0.06); overflow: hidden; margin-bottom: 1.5rem;">
                            <div style="padding: 1rem; border-bottom: 1px solid rgba(255,255,255,0.06);">
                                <h3 style="font-weight: 600; color: #e3e3e3;">Simulação feita para o cliente</h3>
                            </div>
                            <div style="padding: 1rem; display: flex; flex-direction: column; gap: 0.5rem; font-size: 0.875rem; color: #a4a4a4;">
                                @if($reservation->trade_in_model)
                                    <div>
                                        <span style="color: #c4b5fd; font-weight: 600;">Trade-in:</span>
                                        {{ collect([$reservation->trade_in_model, $reservation->trade_in_storage, $reservation->trade_in_color])->filter()->implode(' · ') }}
                                        @if($reservation->trade_in_battery)
                                            · bateria {{ $reservation->trade_in_battery }}%
                                        @endif
                                        @if($reservation->trade_in_value)
                                            — <strong style="color: #e3e3e3;">R$ {{ number_format((float) $reservation->trade_in_value, 2, ',', '.') }}</strong>
                                        @endif
                                    </div>
                                @endif
                                @if($reservation->payment_simulation)
                                    <div style="white-space: pre-line;"><span style="color: #93c5fd; font-weight: 600;">Pagamento:</span> {{ $reservation->payment_simulation }}</div>
                                @endif
                            </div>
                        </div>
                    @endif

                    @if($reservation->notes)
                        <div style="background: #141414; border-radius: 0.75rem; border: 1px solid rgba(255,255,255,0.06); overflow: hidden; margin-bottom: 1.5rem;">
                            <div style="padding: 1rem; border-bottom: 1px solid rgba(255,255,255,0.06);">
                                <h3 style="font-weight: 600; color: #e3e3e3;">Observações</h3>
                            </div>
                            <div style="padding: 1rem;">
                                <p style="font-size: 0.875rem; color: #a4a4a4; white-space: pre-line;">{{ $reservation->notes }}</p>
                            </div>
                        </div>
                    @endif

                    <!-- WhatsApp do Cliente -->
                    @if($reservation->customer?->phone)
                        @php
                            $waPhone = preg_replace('/\D/', '', $reservation->customer->phone);
                            if (strlen($waPhone) <= 11) $waPhone = '55' . $waPhone;
                            $waText = urlencode(
                                "Ola {$reservation->customer->name}! Sua reserva na DG Store:\n\n"
                                . "Reserva: #{$reservation->reservation_number}\n"
                                . "Produto: {$reservation->product_name}\n"
                                . "Valor: {$reservation->formatted_product_price}\n"
                                . "Sinal: {$reservation->formatted_deposit_amount}\n"
                                . "Pago: {$reservation->formatted_deposit_paid}\n"
                                . "Validade: {$reservation->expires_at->format('d/m/Y')}\n\n"
                                . "DG Store"
                            );
                        @endphp
                        <a href="https://wa.me/{{ $waPhone }}?text={{ $waText }}" target="_blank"
                           style="display: flex; align-items: center; justify-content: center; gap: 0.5rem; width: 100%; padding: 0.625rem; background: #16a34a; color: white; font-size: 0.875rem; font-weight: 600; border-radius: 0.5rem; text-decoration: none; margin-bottom: 0.75rem;"
                           onmouseover="this.style.background='#15803d'" onmouseout="this.style.background='#16a34a'">
                            <svg style="width: 1rem; height: 1rem;" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                            WhatsApp do Cliente
                        </a>
                    @endif

                    @if($reservation->canCancel())
                        <form method="POST" action="{{ route('reservations.cancel', $reservation) }}"
                              onsubmit="return confirm('Tem certeza que deseja cancelar esta reserva? O produto será liberado.');">
                            @csrf
                            <button type="submit" style="width: 100%; padding: 0.5rem; color: #fca5a5; font-size: 0.875rem; background: none; border: 1px solid rgba(239,68,68,0.35); border-radius: 0.5rem; cursor: pointer;"
                                    onmouseover="this.style.background='rgba(239,68,68,0.15)'" onmouseout="this.style.background='transparent'">
                                Cancelar Reserva
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <style>
        @media (max-width: 768px) {
            div[style*="grid-template-columns: 1fr 1fr"] {
                grid-template-columns: 1fr !important;
            }
        }
    </style>
</x-app-layout>
