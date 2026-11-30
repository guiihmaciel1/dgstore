{{--
    Simulação feita para o cliente na reserva: trade-in e condição de pagamento.
    Uso: o x-data do pai deve espalhar ...reservationSimulation({...}) no objeto
    retornado e chamar loadSimulations(customerId) ao escolher o cliente.
    Opcional no pai: onSimulationApplied(snapshot) para preencher o valor de venda.
--}}
@php
    $simLabel = 'display: block; font-size: 0.75rem; font-weight: 500; color: #a4a4a4; margin-bottom: 0.25rem;';
    $simInput = 'width: 100%; padding: 0.5rem 0.625rem; background: #1a1a1a; color: #e3e3e3; border: 1px solid rgba(255,255,255,0.08); border-radius: 0.5rem; font-size: 0.8125rem; box-sizing: border-box;';
@endphp

<div style="display: flex; flex-direction: column; gap: 0.75rem;">
    <input type="hidden" name="negotiation_snapshot_id" :value="sim.negotiation_snapshot_id || ''">

    {{-- Simulações salvas no Simulador para o cliente --}}
    <div x-show="simulations.length > 0" x-cloak
         style="padding: 0.625rem 0.75rem; background: rgba(59,130,246,0.08); border: 1px solid rgba(59,130,246,0.25); border-radius: 0.5rem;">
        <div style="font-size: 0.75rem; font-weight: 600; color: #93c5fd; margin-bottom: 0.375rem;">Simulações salvas deste cliente</div>
        <template x-for="s in simulations" :key="s.id">
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; padding: 0.25rem 0; font-size: 0.75rem; color: #a4a4a4;">
                <span style="min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"
                      x-text="simulationLabel(s)"></span>
                <button type="button" @click="applySimulation(s)"
                        :style="sim.negotiation_snapshot_id === s.id
                            ? 'flex-shrink: 0; padding: 0.2rem 0.5rem; background: #2563eb; color: #fff; border: none; border-radius: 0.375rem; font-size: 0.7rem; font-weight: 600; cursor: pointer;'
                            : 'flex-shrink: 0; padding: 0.2rem 0.5rem; background: transparent; color: #93c5fd; border: 1px solid rgba(59,130,246,0.4); border-radius: 0.375rem; font-size: 0.7rem; font-weight: 600; cursor: pointer;'"
                        x-text="sim.negotiation_snapshot_id === s.id ? 'Aplicada' : 'Usar'"></button>
            </div>
        </template>
    </div>

    {{-- Trade-in --}}
    <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.8125rem; color: #e3e3e3; cursor: pointer;">
        <input type="checkbox" x-model="sim.has_trade_in" style="width: 1rem; height: 1rem; accent-color: #8b5cf6;">
        Teve trade-in (aparelho como entrada)
    </label>
    <template x-if="!sim.has_trade_in">
        <input type="hidden" name="trade_in_model" value="">
    </template>
    <div x-show="sim.has_trade_in" x-cloak
         style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.625rem; padding: 0.75rem; background: rgba(139,92,246,0.06); border: 1px solid rgba(139,92,246,0.25); border-radius: 0.5rem;">
        <div style="grid-column: span 2;">
            <label style="{{ $simLabel }}">Modelo do aparelho</label>
            <input type="text" x-model="sim.trade_in_model" :name="sim.has_trade_in ? 'trade_in_model' : null"
                   placeholder="Ex: iPhone 13 Pro" maxlength="255" style="{{ $simInput }}">
        </div>
        <div>
            <label style="{{ $simLabel }}">Armazenamento</label>
            <input type="text" x-model="sim.trade_in_storage" :name="sim.has_trade_in ? 'trade_in_storage' : null"
                   placeholder="Ex: 128GB" maxlength="50" style="{{ $simInput }}">
        </div>
        <div>
            <label style="{{ $simLabel }}">Cor</label>
            <input type="text" x-model="sim.trade_in_color" :name="sim.has_trade_in ? 'trade_in_color' : null"
                   placeholder="Ex: Azul" maxlength="100" style="{{ $simInput }}">
        </div>
        <div>
            <label style="{{ $simLabel }}">Bateria (%)</label>
            <input type="number" x-model="sim.trade_in_battery" :name="sim.has_trade_in ? 'trade_in_battery' : null"
                   min="0" max="100" placeholder="Ex: 85" style="{{ $simInput }}">
        </div>
        <div>
            <label style="{{ $simLabel }}">Valor do trade-in (R$)</label>
            <input type="number" x-model="sim.trade_in_value" :name="sim.has_trade_in ? 'trade_in_value' : null"
                   min="0" step="0.01" placeholder="0,00" style="{{ $simInput }}">
        </div>
    </div>

    {{-- Condição de pagamento combinada --}}
    <div>
        <label style="{{ $simLabel }}">Condição de pagamento simulada</label>
        <textarea x-model="sim.payment_simulation" name="payment_simulation" rows="2" maxlength="2000"
                  placeholder="Ex: Entrada R$ 1.000 no PIX + saldo em 10x no cartão"
                  style="{{ $simInput }} resize: vertical;"></textarea>
    </div>
</div>

@once
    <script>
        function reservationSimulation(initial = {}) {
            const money = (v) => 'R$ ' + (parseFloat(v) || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

            return {
                simulations: [],
                sim: {
                    negotiation_snapshot_id: initial.negotiation_snapshot_id || '',
                    has_trade_in: !!initial.trade_in_model,
                    trade_in_model: initial.trade_in_model || '',
                    trade_in_storage: initial.trade_in_storage || '',
                    trade_in_color: initial.trade_in_color || '',
                    trade_in_battery: initial.trade_in_battery ?? '',
                    trade_in_value: initial.trade_in_value ?? '',
                    payment_simulation: initial.payment_simulation || '',
                },

                async loadSimulations(customerId) {
                    this.simulations = [];
                    if (!customerId) return;
                    try {
                        const url = '{{ route('simulations.for-customer', '__ID__') }}'.replace('__ID__', encodeURIComponent(customerId));
                        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                        if (res.ok) this.simulations = await res.json();
                    } catch (e) {
                        console.error('Erro ao carregar simulações:', e);
                    }
                },

                simulationLabel(s) {
                    const date = s.created_at ? new Date(s.created_at).toLocaleDateString('pt-BR') : '';
                    const tradeIn = s.trade_in_model ? ' · trade-in ' + s.trade_in_model : '';
                    return [date, s.product_description, money(s.product_price)].filter(Boolean).join(' · ') + tradeIn;
                },

                simulationPaymentText(s) {
                    const parts = [];
                    if (parseFloat(s.down_payment) > 0) parts.push('Entrada ' + money(s.down_payment));
                    if (parseFloat(s.card_balance) > 0) parts.push('saldo ' + money(s.card_balance) + ' no cartão');
                    if (s.notes) parts.push(s.notes);
                    return parts.join(' + ');
                },

                applySimulation(s) {
                    this.sim.negotiation_snapshot_id = s.id;
                    this.sim.has_trade_in = !!s.trade_in_model;
                    this.sim.trade_in_model = s.trade_in_model || '';
                    this.sim.trade_in_storage = s.trade_in_storage || '';
                    this.sim.trade_in_color = '';
                    this.sim.trade_in_battery = s.trade_in_battery ?? '';
                    this.sim.trade_in_value = s.trade_in_value ?? '';
                    this.sim.payment_simulation = this.simulationPaymentText(s);
                    if (typeof this.onSimulationApplied === 'function') this.onSimulationApplied(s);
                },

                simulationPayload() {
                    const t = this.sim.has_trade_in;
                    return {
                        negotiation_snapshot_id: this.sim.negotiation_snapshot_id || null,
                        trade_in_model: t ? this.sim.trade_in_model : null,
                        trade_in_storage: t ? this.sim.trade_in_storage : null,
                        trade_in_color: t ? this.sim.trade_in_color : null,
                        trade_in_battery: t && this.sim.trade_in_battery !== '' ? this.sim.trade_in_battery : null,
                        trade_in_value: t && this.sim.trade_in_value !== '' ? this.sim.trade_in_value : null,
                        payment_simulation: this.sim.payment_simulation || null,
                    };
                },
            };
        }
    </script>
@endonce
