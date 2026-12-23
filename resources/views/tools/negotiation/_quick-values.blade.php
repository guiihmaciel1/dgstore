<div>
    <div class="flex items-center justify-between gap-3 mb-3 flex-wrap">
        <div class="flex items-baseline gap-3">
            <h2 class="text-base font-semibold text-dg-100">Produto</h2>
            <a href="{{ route('marketing.index', ['tab' => 'prices']) }}"
               class="text-xs text-dg-300 no-underline hover:text-white transition-colors">Editar valores</a>
        </div>
        <div class="inline-flex gap-1 p-1 rounded-xl bg-surface border border-border-strong">
            <button type="button" @click="setSaleMode('pronta')" :aria-pressed="saleMode === 'pronta'"
                    class="min-h-[40px] px-3 whitespace-nowrap rounded-lg text-sm font-semibold border-none cursor-pointer transition-colors" :class="saleMode === 'pronta' ? 'bg-dg-100 text-surface' : 'bg-transparent text-dg-300 hover:text-white'">Pronta entrega</button>
            <button type="button" @click="setSaleMode('encomenda')" :aria-pressed="saleMode === 'encomenda'"
                    class="min-h-[40px] px-3 whitespace-nowrap rounded-lg text-sm font-semibold border-none cursor-pointer transition-colors" :class="saleMode === 'encomenda' ? 'bg-dg-100 text-surface' : 'bg-transparent text-dg-300 hover:text-white'">Encomenda</button>
        </div>
    </div>

    {{-- Encomenda: previsão de entrega --}}
    <template x-if="saleMode === 'encomenda'">
        <div class="mb-3 flex items-center gap-2 flex-wrap">
            <label for="deliveryDate" class="text-[13px] text-dg-300">Previsão de entrega</label>
            <input type="date" id="deliveryDate" x-model="deliveryDate" :min="todayIso()" style="color-scheme: dark;"
                   class="h-10 px-3 rounded-[10px] text-sm bg-surface border border-border-strong text-dg-100 outline-none focus:border-dg-300 focus:ring-1 focus:ring-dg-300 transition-colors">
            <span x-show="!deliveryDate" class="text-[13px] text-amber-400">Selecione a data para aparecer na proposta</span>
        </div>
    </template>

    <template x-if="quickValueOptions.length === 0">
        <p class="text-[13px] text-dg-300"
           x-text="saleMode === 'encomenda' ? 'Nenhum valor de encomenda cadastrado no Marketing.' : 'Nenhum valor cadastrado no Marketing.'"></p>
    </template>

    {{-- Novos --}}
    <div class="flex flex-wrap gap-2">
        <template x-for="(option, idx) in quickValueOptions" :key="saleMode + idx">
            <button type="button" @click="selectQuickValue(option.name, option.value, option.cost)"
                    :title="option.name" :aria-pressed="isQuickValueActive(option.name, option.value)"
                    class="min-h-[40px] px-3 py-1.5 rounded-[10px] text-[13px] font-semibold border transition-colors inline-flex flex-wrap items-center content-center gap-x-2 text-left flex-[1_1_140px] sm:flex-none cursor-pointer"
                    :class="isQuickValueActive(option.name, option.value)
                        ? 'bg-dg-100 text-surface border-dg-100'
                        : 'bg-surface-overlay text-dg-100 border-border-strong hover:border-dg-400'">
                <span x-text="chipLabel(option.base)"></span>
                <span x-show="option.dots.length > 0" class="inline-flex gap-1">
                    <template x-for="(hex, di) in option.dots" :key="di">
                        <span class="w-3 h-3 rounded-full border border-dg-400" :style="'background:' + hex"></span>
                    </template>
                </span>
                <span class="font-medium" x-text="fmt(option.value)"></span>
            </button>
        </template>
    </div>

    {{-- Seminovos em estoque --}}
    <template x-if="quickValuesUsed.length > 0">
        <div class="mt-4">
            <h3 class="text-[13px] font-semibold text-amber-400 mb-2">Seminovos em estoque</h3>
            <div class="flex flex-wrap gap-2">
                <template x-for="(uv, uidx) in quickValuesUsed" :key="'used-' + uidx">
                    <button type="button"
                            @click="selectQuickValue(uv.name, uv.value, uv.cost_price || 0, { battery: uv.battery_health, hasBox: uv.has_box, hasCable: uv.has_cable, notes: uv.notes, isUsed: true })"
                            :disabled="uv.in_repair" :aria-pressed="isQuickValueActive(uv.name, uv.value)"
                            :title="uv.in_repair ? 'Na assistência — indisponível para simulação' : uv.name"
                            class="min-h-[40px] px-3 py-1.5 rounded-[10px] text-[13px] font-semibold border transition-colors inline-flex flex-wrap items-center content-center gap-x-2 text-left flex-[1_1_140px] sm:flex-none cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                            :class="isQuickValueActive(uv.name, uv.value)
                                ? 'bg-dg-100 text-surface border-dg-100'
                                : 'bg-surface-overlay text-dg-100 border-amber-500/30 hover:border-amber-300'">
                        <span x-text="chipLabel(uv.name)"></span>
                        <span class="font-medium" x-text="uv.in_repair ? 'Na assistência' : fmt(uv.value)"></span>
                    </button>
                </template>
            </div>
        </div>
    </template>
</div>
