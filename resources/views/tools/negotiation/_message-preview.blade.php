<section class="bg-surface-raised rounded-[14px] border border-border p-4 sm:p-5">
    <h2 class="text-base font-semibold text-dg-100 mb-3">Proposta para o cliente</h2>
    <div class="bg-surface border border-border rounded-[10px] p-3.5 text-sm leading-relaxed text-dg-200 whitespace-pre-wrap break-words min-h-[100px] max-h-[420px] overflow-y-auto"
         x-text="proposalBlocked ? proposalBlockedReason : buildMessage()"></div>
    <div class="flex flex-col gap-2.5 mt-3.5">
        <button type="button" @click="copyMessage()" :disabled="proposalBlocked"
                class="min-h-[48px] rounded-[10px] border-none text-[15px] font-bold cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
                :class="copied ? 'bg-emerald-600 text-white' : 'bg-dg-100 text-surface hover:bg-white'"
                x-text="copied ? 'Copiado!' : 'Copiar proposta'"></button>
        <button type="button" @click="openSaveModal()" :disabled="proposalBlocked" class="min-h-[44px] rounded-[10px] border border-border-strong bg-surface-overlay text-sm font-semibold text-dg-100 hover:border-dg-400 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed transition-colors">Salvar no lead</button>
    </div>
</section>

{{-- Warning removido: simulações agora são sempre vinculadas via CRM/deal --}}

{{-- Confirmação de vínculo --}}
<div x-show="productPrice > 0 && saveModal.selectedCustomer" x-cloak x-transition
     class="bg-emerald-500/10 border border-emerald-300 rounded-xl p-3 mt-3">
    <div class="flex items-center gap-2.5">
        <svg class="w-5 h-5 text-emerald-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
        <div class="flex-1 min-w-0">
            <p class="text-[0.8rem] font-bold text-emerald-300 leading-tight">
                Proposta vinculada a <span x-text="saveModal.selectedCustomer?.name"></span>
            </p>
        </div>
        <button @click="saveModal.selectedCustomer = null" type="button"
                class="text-[0.7rem] font-semibold text-emerald-600 hover:text-emerald-300 bg-transparent border-none cursor-pointer">
            Trocar
        </button>
    </div>
    <div class="mt-2 pt-2 border-t border-emerald-500/30 flex gap-2">
        {{-- Botão principal: Salvar Simulação --}}
        <button @click="openSaveModal()" type="button" :disabled="proposalBlocked"
                class="disabled:opacity-40 disabled:cursor-not-allowed flex-1 px-3 py-2 rounded-lg text-xs font-semibold cursor-pointer border-none flex items-center justify-center gap-1.5 transition-colors bg-indigo-600 text-white hover:bg-indigo-700">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"/>
            </svg>
            Salvar Simulação
        </button>
        {{-- Botão secundário: Resumo da Venda --}}
        <button @click="copySaleSummary()" type="button" :disabled="proposalBlocked"
                class="disabled:opacity-40 disabled:cursor-not-allowed px-3 py-2 rounded-lg text-xs font-semibold cursor-pointer border-none flex items-center justify-center gap-1.5 transition-colors"
                :class="copiedSummary ? 'bg-emerald-600 text-white' : 'bg-surface text-white hover:bg-surface-overlay'">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
            </svg>
            <span x-text="copiedSummary ? 'Copiado!' : 'Resumo'"></span>
        </button>
    </div>
</div>

{{-- Modal: Salvar Simulação p/ Cliente --}}
<div x-show="saveModal.open" x-cloak
     class="fixed inset-0 z-50 flex items-center justify-center p-4"
     @keydown.escape.window="saveModal.open = false">
    <div class="fixed inset-0 bg-black/50" @click="saveModal.open = false"></div>
    <div class="relative bg-surface-raised rounded-2xl shadow-2xl w-full max-w-md p-6 max-h-[90vh] overflow-y-auto" @click.stop>
        <button @click="saveModal.open = false" type="button"
                class="absolute top-4 right-4 text-dg-500 hover:text-dg-400 bg-transparent border-none cursor-pointer">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
        </button>

        <h3 class="text-lg font-bold text-dg-100 mb-1">Salvar Simulação</h3>
        <p class="text-sm text-dg-500 mb-4">Vincule esta proposta a um cliente existente ou cadastre um novo.</p>

        {{-- Tabs: Buscar / Cadastrar --}}
        <div x-show="!saveModal.selectedCustomer" class="mb-4">
            <div class="flex border-b border-border mb-4">
                <button type="button" @click="saveModal.tab = 'search'"
                        class="flex-1 pb-2 text-sm font-semibold border-b-2 transition-colors bg-transparent cursor-pointer"
                        :class="saveModal.tab === 'search' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-dg-500 hover:text-dg-400'">
                    Buscar existente
                </button>
                <button type="button" @click="saveModal.tab = 'create'"
                        class="flex-1 pb-2 text-sm font-semibold border-b-2 transition-colors bg-transparent cursor-pointer"
                        :class="saveModal.tab === 'create' ? 'border-emerald-600 text-emerald-600' : 'border-transparent text-dg-500 hover:text-dg-400'">
                    + Novo cliente
                </button>
            </div>

            {{-- Tab: Buscar --}}
            <div x-show="saveModal.tab === 'search'" class="relative">
                <label class="text-xs font-semibold text-dg-400 mb-1 block">Buscar cliente</label>
                <input type="text"
                       x-model="saveModal.search"
                       @input.debounce.300ms="searchSaveCustomers()"
                       placeholder="Nome ou telefone..."
                       class="w-full px-3 py-2.5 border-2 border-border rounded-lg text-sm focus:border-dg-400 focus:outline-none transition-colors">

                <div x-show="saveModal.results.length > 0" x-cloak
                     class="absolute z-50 mt-1 w-full bg-surface-raised shadow-xl rounded-lg border border-border max-h-48 overflow-y-auto">
                    <template x-for="c in saveModal.results" :key="c.id">
                        <button type="button" @click="selectSaveCustomer(c)"
                                class="w-full px-3 py-2.5 text-left border-b border-border cursor-pointer bg-surface-raised hover:bg-surface transition-colors">
                            <span class="font-medium text-dg-100 text-sm" x-text="c.name"></span>
                            <span class="text-xs text-dg-500 block" x-text="c.phone"></span>
                        </button>
                    </template>
                </div>

                <p x-show="saveModal.search.length >= 2 && saveModal.results.length === 0" class="text-xs text-dg-500 mt-2">
                    Nenhum cliente encontrado.
                    <button type="button" @click="saveModal.tab = 'create'" class="text-indigo-600 font-semibold bg-transparent border-none cursor-pointer underline">Cadastrar novo</button>
                </p>
            </div>

            {{-- Tab: Cadastrar novo --}}
            <div x-show="saveModal.tab === 'create'">
                <div class="space-y-3">
                    <div>
                        <label class="text-xs font-semibold text-dg-400 mb-1 block">Nome *</label>
                        <input type="text" x-model="saveModal.newCustomer.name" placeholder="Nome completo"
                               class="w-full px-3 py-2.5 border-2 border-border rounded-lg text-sm focus:border-emerald-500 focus:outline-none transition-colors">
                    </div>
                    <div>
                        <label class="text-xs font-semibold text-dg-400 mb-1 block">Telefone *</label>
                        <input type="text" x-model="saveModal.newCustomer.phone" placeholder="(00) 00000-0000"
                               maxlength="15"
                               @input="saveModal.newCustomer.phone = $el.value.replace(/\D/g,'').replace(/^(\d{2})(\d)/,'($1) $2').replace(/(\d{5})(\d)/,'$1-$2').substring(0,15)"
                               class="w-full px-3 py-2.5 border-2 border-border rounded-lg text-sm focus:border-emerald-500 focus:outline-none transition-colors">
                    </div>
                    <div>
                        <label class="text-xs font-semibold text-dg-400 mb-1 block">Instagram</label>
                        <input type="text" x-model="saveModal.newCustomer.instagram" placeholder="@usuario"
                               class="w-full px-3 py-2 border-2 border-border rounded-lg text-sm focus:border-emerald-500 focus:outline-none transition-colors">
                    </div>
                </div>

                <div x-show="saveModal.createError" x-cloak class="mt-3 p-2 bg-red-500/10 border border-red-500/30 rounded-lg text-xs text-red-300 font-medium" x-text="saveModal.createError"></div>

                <button @click="createAndSelectCustomer()" type="button"
                        :disabled="saveModal.creating || !saveModal.newCustomer.name || !saveModal.newCustomer.phone"
                        class="w-full mt-3 px-4 py-2.5 rounded-lg text-sm font-semibold text-white border-none cursor-pointer transition-colors"
                        :class="saveModal.newCustomer.name && saveModal.newCustomer.phone && !saveModal.creating ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-dg-700 cursor-not-allowed'">
                    <span x-show="!saveModal.creating">Cadastrar e selecionar</span>
                    <span x-show="saveModal.creating">Cadastrando...</span>
                </button>
            </div>
        </div>

        {{-- Cliente selecionado --}}
        <div x-show="saveModal.selectedCustomer" class="mb-4 p-3 bg-indigo-500/10 rounded-lg border border-indigo-500/30 flex items-center justify-between">
            <div>
                <span class="font-semibold text-dg-100 text-sm" x-text="saveModal.selectedCustomer?.name"></span>
                <span class="text-xs text-dg-400 block" x-text="saveModal.selectedCustomer?.phone"></span>
            </div>
            <button type="button" @click="saveModal.selectedCustomer = null; saveModal.search = ''; saveModal.tab = 'search'"
                    class="text-indigo-600 hover:text-indigo-300 bg-transparent border-none cursor-pointer text-xs font-semibold">
                Trocar
            </button>
        </div>

        {{-- Notas opcionais --}}
        <div class="mb-4">
            <label class="text-xs font-semibold text-dg-400 mb-1 block">Observação (opcional)</label>
            <input type="text" x-model="saveModal.notes" placeholder="Ex: Cliente quer receber segunda..."
                   class="w-full px-3 py-2 border-2 border-border rounded-lg text-sm focus:border-dg-400 focus:outline-none transition-colors"
                   maxlength="500">
        </div>

        {{-- Resumo --}}
        <div class="bg-surface rounded-lg p-3 mb-4 text-xs text-dg-400 space-y-1">
            <div class="flex justify-between"><span>Produto:</span><span class="font-medium text-dg-100" x-text="product.description || '-'"></span></div>
            <div class="flex justify-between"><span>Preço:</span><span class="font-medium text-dg-100" x-text="'R$ ' + fmt(productPrice)"></span></div>
            <div x-show="tradeInValue > 0" class="flex justify-between"><span>Seminovo:</span><span class="font-medium text-dg-100" x-text="'R$ ' + fmt(tradeInValue)"></span></div>
        </div>

        {{-- Botões --}}
        <div class="flex gap-3">
            <button @click="saveModal.open = false" type="button"
                    class="flex-1 px-4 py-2.5 rounded-lg text-sm font-semibold bg-surface-overlay text-dg-300 hover:bg-surface-elevated border-none cursor-pointer transition-colors">
                Cancelar
            </button>
            <button @click="saveSnapshot()" type="button"
                    :disabled="!saveModal.selectedCustomer || saveModal.saving"
                    class="flex-1 px-4 py-2.5 rounded-lg text-sm font-semibold text-white border-none cursor-pointer transition-colors"
                    :class="saveModal.selectedCustomer && !saveModal.saving ? 'bg-indigo-600 hover:bg-indigo-700' : 'bg-dg-700 cursor-not-allowed'">
                <span x-show="!saveModal.saving">Salvar</span>
                <span x-show="saveModal.saving">Salvando...</span>
            </button>
        </div>
    </div>
</div>
