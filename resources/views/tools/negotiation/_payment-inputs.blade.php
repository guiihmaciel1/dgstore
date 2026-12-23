<div>
    <div class="grid grid-cols-2 gap-3">
        <div>
            <label for="downPayment" class="block text-[13px] text-emerald-400 mb-1.5">Entrada no Pix (R$)</label>
            <input type="text" inputmode="decimal" id="downPayment" x-model="downPaymentInput" placeholder="0,00"
                   class="w-full h-12 px-3.5 bg-surface border rounded-[10px] text-right outline-none focus:border-dg-300 focus:ring-1 focus:ring-dg-300 transition-colors border-emerald-500/30 text-lg font-semibold text-emerald-400">
        </div>
        <div>
            <label for="tradeInValue" class="block text-[13px] text-amber-400 mb-1.5">Trade-in (R$)</label>
            <input type="text" inputmode="decimal" id="tradeInValue" x-model="tradeIn.offeredInput" placeholder="0,00"
                   class="w-full h-12 px-3.5 bg-surface border rounded-[10px] text-right outline-none focus:border-dg-300 focus:ring-1 focus:ring-dg-300 transition-colors border-amber-500/30 text-lg font-semibold text-amber-400">
        </div>
    </div>

    {{-- Valorizar trade-in (jogo de números) --}}
    <div x-show="tradeInValue > 0" x-cloak class="mt-3">
        <div class="flex items-center justify-between">
            <label class="flex items-center gap-2 cursor-pointer select-none">
                <input type="checkbox" x-model="numberGame.enabled"
                       class="w-4 h-4 accent-violet-600 cursor-pointer rounded">
                <span class="text-[13px] font-semibold text-dg-300">Valorizar trade-in</span>
            </label>
            <span x-show="numberGame.enabled && numberGame.boost > 0"
                  class="text-[11px] font-bold text-violet-300 bg-violet-500/10 px-2 py-0.5 rounded-full"
                  x-text="'+ R$ ' + fmt(numberGame.boost)"></span>
        </div>

        <div x-show="numberGame.enabled" x-collapse class="mt-2 p-3 bg-violet-500/10 border border-violet-500/30 rounded-lg space-y-2">
            <div class="flex items-center justify-between text-[12px] text-dg-500">
                <span>Valorização</span>
                <span class="font-bold text-violet-300" x-text="'R$ ' + fmt(numberGame.boost)"></span>
            </div>
            <input type="range" x-model.number="numberGame.boost"
                   min="0" :max="boostMax" step="50"
                   class="w-full h-1.5 bg-dg-700 rounded-full appearance-none cursor-pointer accent-violet-600">
            <div class="flex justify-between text-[11px] text-dg-500">
                <span>R$ 0</span>
                <span x-text="'R$ ' + fmt(boostMax)"></span>
            </div>
            <div x-show="numberGame.boost > 0" x-collapse class="mt-1 p-2 bg-surface-raised rounded-md border border-violet-500/30 text-[12px] space-y-1">
                <div class="flex justify-between text-dg-500">
                    <span>Trade-in real:</span>
                    <span class="font-semibold" x-text="'R$ ' + fmt(tradeInValue)"></span>
                </div>
                <div class="flex justify-between text-violet-300">
                    <span>Cliente vê:</span>
                    <span class="font-bold" x-text="'R$ ' + fmt(displayTradeInValue)"></span>
                </div>
            </div>
            <p class="text-[11px] text-dg-500 leading-snug">O cliente vê um trade-in maior. O valor final e as parcelas não mudam.</p>
        </div>
    </div>

    {{-- Avaliador DGiFipe --}}
    @include('tools.negotiation._evaluator')
</div>
