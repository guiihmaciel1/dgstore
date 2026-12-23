<section class="bg-surface-raised rounded-[14px] border border-emerald-500/30 p-4 sm:p-5 space-y-3">
    <div class="flex items-center justify-between gap-3">
        <h2 class="text-base font-semibold text-dg-100">Sua comissão aproximada</h2>
        <strong class="text-[28px] leading-tight font-bold text-emerald-400 whitespace-nowrap" x-text="'R$ ' + fmt(commissionEstimate.total)"></strong>
    </div>

    <div class="border-t border-border-strong pt-3">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <span class="block text-sm font-semibold text-dg-100">Aparelho</span>
                <span class="block text-[13px] text-dg-300"
                      x-text="productPrice > 0 && productCost > 0 ? 'Pode mudar se o custo subir até a venda' : 'Escolha um produto da lista para calcular'"></span>
            </div>
            <strong class="text-base font-semibold text-dg-100 whitespace-nowrap" x-text="'R$ ' + fmt(commissionEstimate.profit)"></strong>
        </div>
        @if(auth()->user()->canViewFinancials())
        <div x-show="productPrice > 0 && productCost > 0" class="flex justify-between mt-1.5 text-[13px]">
            <span class="text-dg-300" x-text="'Lucro R$ ' + fmt(Math.max(0, productPrice - productCost))"></span>
            <span :class="((productPrice - productCost) / productCost) >= 0.17 ? 'text-emerald-400' : 'text-red-400'"
                  x-text="productCost > 0 ? ((productPrice - productCost) / productCost * 100).toFixed(0) + '% margem' : ''"></span>
        </div>
        @endif
    </div>

    <div class="border-t border-border-strong pt-3">
        <div class="flex items-center justify-between gap-3 mb-2">
            <span class="text-sm font-semibold text-dg-100">Capinhas</span>
            <strong class="text-base font-semibold text-dg-100 whitespace-nowrap" x-text="'R$ ' + fmt(commissionEstimate.caseComm)"></strong>
        </div>
        <div class="grid grid-cols-3 gap-2">
            <template x-for="combo in caseCombos" :key="combo.qty">
                <button type="button" @click="toggleCaseCombo(combo)" :aria-pressed="caseQty === combo.qty"
                        class="min-h-[60px] px-1 py-2 rounded-[10px] border border-border-strong text-[13px] sm:text-sm font-semibold cursor-pointer transition-colors"
                        :class="caseQty === combo.qty ? 'bg-dg-100 text-surface' : 'bg-surface-overlay text-dg-100 hover:border-dg-400'">
                    <span class="block whitespace-nowrap" x-text="combo.qty + ' por R$ ' + combo.total"></span>
                    <span class="block font-bold whitespace-nowrap" x-text="'+R$ ' + combo.commission"></span>
                </button>
            </template>
        </div>
    </div>

    <div class="border-t border-border-strong pt-1">
        <div class="flex items-center justify-between gap-3">
            <label class="min-h-[44px] flex items-center gap-2.5 text-sm font-semibold text-dg-100 cursor-pointer">
                <input type="checkbox" x-model="chargerEnabled" @change="accessoryChargerPrice = chargerEnabled ? 150 : 0"
                       class="w-5 h-5 rounded bg-surface border-dg-400 text-emerald-600 cursor-pointer">
                Carregador
            </label>
            <strong class="text-base font-semibold text-dg-100 whitespace-nowrap" x-text="'R$ ' + fmt(commissionEstimate.chargerComm)"></strong>
        </div>
        <div x-show="chargerEnabled" x-cloak>
            <label class="flex items-center gap-3 text-[13px] text-dg-300">
                <span class="whitespace-nowrap" x-text="'Vender por R$ ' + accessoryChargerPrice"></span>
                <input type="range" x-model.number="accessoryChargerPrice" min="150" max="200" step="10"
                       class="flex-1 min-w-0 h-10 cursor-pointer accent-emerald-500">
            </label>
            @if(auth()->user()->canViewFinancials())
            <p class="text-[13px] text-dg-300" x-text="'Lucro R$ ' + fmt(accessoryChargerPrice - 80)"></p>
            @endif
        </div>
    </div>
</section>
