<section class="bg-surface-raised rounded-[14px] border border-border p-4 sm:p-5">
    <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
        <div>
            <h2 class="text-base font-semibold text-dg-100">Pagamento</h2>
            <p class="text-sm text-dg-300">Saldo à vista <strong class="text-emerald-400" x-text="'R$ ' + fmt(cardBalance)"></strong></p>
        </div>
        <div class="inline-flex gap-1 p-1 rounded-xl bg-surface border border-border-strong">
            <button type="button" @click="paymentMode = 'single'" :aria-pressed="paymentMode === 'single'"
                    class="min-h-[40px] px-3 whitespace-nowrap rounded-lg text-sm font-semibold border-none cursor-pointer transition-colors" :class="paymentMode === 'single' ? 'bg-dg-100 text-surface' : 'bg-transparent text-dg-300 hover:text-white'">1 cartão</button>
            <button type="button" @click="paymentMode = 'split'" :aria-pressed="paymentMode === 'split'"
                    class="min-h-[40px] px-3 whitespace-nowrap rounded-lg text-sm font-semibold border-none cursor-pointer transition-colors" :class="paymentMode === 'split' ? 'bg-dg-100 text-surface' : 'bg-transparent text-dg-300 hover:text-white'">Vários cartões</button>
        </div>
    </div>

    <p x-show="cardBalance <= 0" class="py-6 text-center text-sm text-dg-300"
       x-text="productPrice > 0 ? 'A entrada e o trade-in cobrem o valor. Nada a passar no cartão.' : 'Escolha um produto ou digite o preço para montar a proposta.'"></p>

    {{-- 1 cartão: tabela de parcelas --}}
    <div x-show="paymentMode === 'single' && cardBalance > 0">
        <div class="flex flex-wrap gap-2 mb-2">
            <template x-for="p in presets" :key="p.key">
                <button type="button" @click="setSelection(p.key)" :aria-pressed="activePreset === p.key"
                        class="min-h-[40px] px-3.5 rounded-[10px] text-[13px] font-semibold border border-border-strong cursor-pointer transition-colors"
                        :class="activePreset === p.key ? 'bg-dg-100 text-surface' : 'bg-surface-overlay text-dg-100 hover:border-dg-400'"
                        x-text="p.label"></button>
            </template>
        </div>
        <p x-show="cardResults.length === 0" class="py-6 text-center text-sm text-dg-300"
           x-text="cardLoading ? 'Calculando...' : 'Não foi possível calcular as parcelas. Tente novamente.'"></p>
        <div class="grid sm:grid-cols-2 gap-x-6 transition-opacity" :class="cardLoading ? 'opacity-50' : ''">
            <template x-for="row in cardResults" :key="row.installments">
                <label class="min-h-[44px] grid grid-cols-[18px_34px_1fr_auto] gap-2.5 items-center border-b border-border cursor-pointer"
                       :class="row.selected ? 'text-white' : 'text-dg-400'" :title="'Taxa ' + fmt(row.mdr_rate) + '% — R$ ' + fmt(row.fee_amount)">
                    <input type="checkbox" x-model="row.selected" @change="activePreset = null"
                           class="w-[18px] h-[18px] rounded bg-surface border-dg-400 text-emerald-600 cursor-pointer">
                    <span class="text-[15px] font-semibold" x-text="row.installments + 'x'"></span>
                    <span class="text-[15px] font-semibold whitespace-nowrap" x-text="'R$ ' + fmt(row.installment_value)"></span>
                    <span class="text-[13px] text-dg-300 whitespace-nowrap" x-text="'total ' + fmt(row.gross_amount)"></span>
                </label>
            </template>
        </div>
    </div>

    {{-- Vários cartões --}}
    <div x-show="paymentMode === 'split' && cardBalance > 0" x-cloak>
        @include('tools.negotiation._split-cards')
    </div>
</section>
