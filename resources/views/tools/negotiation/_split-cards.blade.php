<div class="space-y-3">
    <template x-for="(card, index) in splitCards" :key="card.id">
        <div class="bg-surface-overlay border border-border-strong rounded-xl p-3.5 flex flex-wrap items-end gap-x-5 gap-y-3">
            <div class="flex-[1_1_260px] min-w-0">
                <div class="flex items-center justify-between min-h-[40px]">
                    <h3 class="text-[15px] font-semibold text-dg-100" x-text="'Cartão ' + (index + 1)"></h3>
                    <button type="button" x-show="splitCards.length > 1" @click="removeSplitCard(card.id)"
                            :aria-label="'Remover cartão ' + (index + 1)"
                            class="min-h-[40px] px-2 bg-transparent border-none text-[13px] text-dg-300 hover:text-white cursor-pointer">Remover</button>
                </div>
                <div class="flex gap-2.5">
                    <div class="flex-[3_1_0%] min-w-0">
                        <label :for="'splitLimit' + card.id" class="block text-[13px] text-dg-300 mb-1.5">Limite disponível (R$)</label>
                        <input type="text" inputmode="decimal" :id="'splitLimit' + card.id" x-model="card.limitInput" placeholder="Sem limite"
                               class="w-full h-12 px-3 bg-surface border border-border-strong rounded-[10px] text-base font-semibold text-white text-right outline-none focus:border-dg-300 focus:ring-1 focus:ring-dg-300 transition-colors">
                    </div>
                    <div class="flex-[2_1_0%] min-w-0">
                        <label :for="'splitInstallments' + card.id" class="block text-[13px] text-dg-300 mb-1.5">Parcelas</label>
                        <select :id="'splitInstallments' + card.id" x-model.number="card.installments"
                                class="w-full h-12 px-3 bg-surface border border-border-strong rounded-[10px] text-base font-semibold text-white outline-none focus:border-dg-300 focus:ring-1 focus:ring-dg-300 transition-colors">
                            @for($i = 1; $i <= 21; $i++)
                                <option value="{{ $i }}">{{ $i }}x</option>
                            @endfor
                        </select>
                    </div>
                </div>
            </div>
            <div class="flex-[1_1_220px] min-w-0 flex items-end justify-between gap-2.5 transition-opacity" :class="currentSplit ? '' : 'opacity-50'">
                <div class="min-w-0">
                    <span class="block text-[13px] text-dg-300">Passar na maquininha</span>
                    <strong class="block text-[26px] leading-tight font-bold text-white whitespace-nowrap"
                            x-text="currentSplit ? 'R$ ' + fmt(currentSplit.cards[index].charge_amount) : '...'"></strong>
                    <span class="block text-sm text-dg-200" x-text="splitCardDetail(index)"></span>
                </div>
                <button type="button" @click="copySplitCharge(card.id, index)" :disabled="!currentSplit || currentSplit.cards[index].charge_amount <= 0"
                        :aria-label="'Copiar valor do cartão ' + (index + 1)"
                        class="shrink-0 min-h-[44px] px-3 rounded-[10px] bg-surface-elevated border border-border-strong text-[13px] font-semibold text-dg-100 hover:border-dg-400 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
                        x-text="copiedSplitCard === card.id ? 'Copiado' : 'Copiar'"></button>
            </div>
        </div>
    </template>

    <button type="button" x-show="splitCards.length < 6" @click="addSplitCard()"
            class="w-full min-h-[48px] rounded-xl border border-dashed border-dg-400 bg-transparent text-sm font-semibold text-dg-100 hover:bg-surface-overlay cursor-pointer transition-colors">
        Adicionar cartão
    </button>

    <p x-show="splitError" x-text="splitError" role="alert" class="text-sm text-red-400"></p>

    <div x-show="currentSplit && currentSplit.remaining > 0" role="status"
         class="rounded-xl border border-amber-400 bg-amber-500/10 p-3.5 flex flex-wrap items-center justify-between gap-3">
        <div class="flex-[1_1_220px] min-w-0">
            <strong class="block text-lg text-amber-400" x-text="'Falta cobrir R$ ' + fmt(currentSplit?.remaining)"></strong>
            <span class="text-sm text-dg-100">Os limites informados não fecham o saldo.</span>
        </div>
        <button type="button" @click="coverRemainingWithPix()"
                class="min-h-[44px] px-4 rounded-[10px] border-none bg-amber-400 hover:bg-amber-300 text-sm font-bold text-surface cursor-pointer transition-colors">
            Cobrir no Pix
        </button>
    </div>

    <div x-show="currentSplit" class="grid grid-cols-2 sm:grid-cols-3 gap-3 pt-3.5 border-t border-border-strong">
        <div>
            <span class="block text-[13px] text-dg-300">Total nos cartões</span>
            <strong class="text-xl font-bold text-white whitespace-nowrap" x-text="'R$ ' + fmt(currentSplit?.total_charged)"></strong>
        </div>
        <div>
            <span class="block text-[13px] text-dg-300">Juros</span>
            <strong class="text-xl font-semibold text-dg-100 whitespace-nowrap" x-text="'R$ ' + fmt(currentSplit?.total_fees)"></strong>
        </div>
        <div>
            <span class="block text-[13px] text-dg-300">Falta cobrir</span>
            <strong class="text-xl font-semibold whitespace-nowrap" :class="currentSplit?.remaining > 0 ? 'text-amber-400' : 'text-emerald-400'"
                    x-text="'R$ ' + fmt(currentSplit?.remaining)"></strong>
        </div>
    </div>
</div>
