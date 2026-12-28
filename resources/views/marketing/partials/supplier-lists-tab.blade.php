{{-- Aba "Lista Fornecedores" (admin_geral). Estado/métodos em supplier-lists-script. --}}
<style>
    .sl-card { background: #141414; border: 1px solid rgba(255,255,255,0.06); border-radius: 0.75rem; }
    .sl-input { padding: 0.5rem 0.75rem; background: #1a1a1a; color: #e3e3e3; border: 1px solid rgba(255,255,255,0.1); border-radius: 0.5rem; font-size: 0.875rem; outline: none; }
    .sl-input:focus { border-color: #666; }
    .sl-btn { padding: 0.5rem 1rem; border: 1px solid rgba(255,255,255,0.1); border-radius: 0.5rem; background: #222; color: #e3e3e3; font-size: 0.8rem; font-weight: 600; cursor: pointer; white-space: nowrap; }
    .sl-btn-primary { background: white; color: #0d0d0d; border-color: white; }
    .sl-btn:disabled { opacity: 0.5; cursor: default; }
    .sl-link { background: none; border: none; padding: 0; color: #a4a4a4; font-size: 0.75rem; text-decoration: underline; cursor: pointer; }
    .sl-row { display: flex; align-items: center; gap: 0.5rem 0.75rem; flex-wrap: wrap; padding: 0.5rem 0.875rem; border-top: 1px solid rgba(255,255,255,0.05); }
    .sl-badge { display: inline-block; min-width: 6.25rem; text-align: center; padding: 0.2rem 0.5rem; border-radius: 9999px; font-size: 0.7rem; font-weight: 700; }
    .sl-note { display: block; margin-top: 0.2rem; font-size: 0.7rem; color: #818181; }
    .sl-bar { display: flex; align-items: center; gap: 0.5rem 0.75rem; flex-wrap: wrap; }
    .sl-name { flex: 1 1 14rem; min-width: 0; font-size: 0.8125rem; color: #e3e3e3; }
</style>

<div x-show="tab === 'suppliers'" x-cloak x-data="supplierLists()"
     x-init="$watch('tab', v => v === 'suppliers' && loadSuppliers()); if (tab === 'suppliers') loadSuppliers()">

    {{-- Onde está mais barato --}}
    <div class="sl-card" style="padding: 0.875rem; margin-bottom: 1rem;">
        <label for="sl-price-search" style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem; font-weight: 700; color: #e3e3e3;">Onde está mais barato?</label>
        <div class="sl-bar">
            <input id="sl-price-search" type="text" class="sl-input" style="flex: 1; min-width: 0;" maxlength="150" autocomplete="off"
                   x-model="priceQuery" @input.debounce.350ms="searchPrices()" @keydown.enter.prevent="searchPrices()"
                   placeholder="Ex.: 18 pro max bordo 256gb">
            <button type="button" class="sl-btn" x-show="priceQuery" @click="priceQuery = ''; searchPrices()">Limpar</button>
        </div>
        <div aria-live="polite">
            <div x-show="priceError" class="sl-note" style="margin-top: 0.625rem; font-size: 0.8rem; color: #fca5a5;" x-text="priceError"></div>
            <div x-show="priceResults && !priceResults.length" style="margin-top: 0.75rem; font-size: 0.8125rem; color: #a4a4a4;">
                Nenhum fornecedor tem esse produto na lista atual. Tente com menos palavras, por exemplo sem a cor.
            </div>
            <div x-show="priceResults && priceResults.length" style="margin-top: 0.75rem;">
                <template x-for="(r, i) in (priceResults || [])" :key="r.id">
                    <div>
                        <div x-show="r.used && (i === 0 || !priceResults[i - 1].used)" style="padding: 0.75rem 0.25rem 0.375rem; font-size: 0.75rem; font-weight: 700; color: #a4a4a4;">Seminovos</div>
                        <div class="sl-row" style="flex-wrap: nowrap; padding-left: 0.25rem; padding-right: 0.25rem;">
                            <span class="sl-name" style="flex-basis: 0;">
                                <span style="font-weight: 700;" x-text="r.supplier"></span>
                                <span class="sl-note" style="color: #a4a4a4;" x-text="r.name + (r.quantity ? ' · ' + r.quantity + ' un' : '')"></span>
                                <span class="sl-note" :style="{ color: daysOld(r.seen_at) > 2 ? '#fbbf24' : '#818181' }" x-text="listAge(r.seen_at)"></span>
                                <span x-show="r.no_capacity" class="sl-note" style="color: #fbbf24;">A lista não informa a capacidade. Confirme antes de comprar.</span>
                            </span>
                            <span style="text-align: right; flex-shrink: 0;">
                                <span style="font-size: 0.9375rem; font-weight: 700;" :style="{ color: isCheapest(r) ? '#4ade80' : '#e3e3e3' }" x-text="money(r.price, 'BRL')"></span>
                                <span class="sl-note" :style="{ color: isCheapest(r) ? '#4ade80' : '#818181' }" x-text="priceGap(r)"></span>
                                <span x-show="r.price_usd" class="sl-note" x-text="r.price_usd ? money(r.price_usd, 'USD') + (r.freight_percent ? ' + ' + r.freight_percent + '% frete' : '') : ''"></span>
                            </span>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- Fornecedor --}}
    <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; margin-bottom: 1rem;">
        <select class="sl-input" style="flex: 1; min-width: 220px; max-width: 360px;" aria-label="Fornecedor"
                x-model="supplierId" @change="selectSupplier()" :disabled="busy">
            <option value="">Selecione o fornecedor...</option>
            <template x-for="s in suppliers" :key="s.id">
                <option :value="s.id" :selected="s.id === supplierId" x-text="supplierLabel(s)"></option>
            </template>
        </select>
        <button type="button" class="sl-btn" @click="newSupplier.open = !newSupplier.open" :disabled="busy">+ Novo</button>
    </div>

    <form x-show="newSupplier.open" @submit.prevent="createSupplier()" class="sl-card sl-bar"
          style="padding: 0.875rem; margin-bottom: 1rem;">
        <input type="text" class="sl-input" style="flex: 1; min-width: 200px;" x-model="newSupplier.name" placeholder="Nome do fornecedor" maxlength="255" required>
        <select class="sl-input" x-model="newSupplier.origin" aria-label="Origem">
            <option value="br">Brasil (R$)</option>
            <option value="py">Paraguai (US$)</option>
        </select>
        <button type="submit" class="sl-btn sl-btn-primary" :disabled="busy">Cadastrar</button>
    </form>

    <div x-show="error" x-text="error" role="alert"
         style="margin-bottom: 1rem; padding: 0.625rem 0.875rem; background: rgba(239,68,68,0.1); border: 1px solid rgba(239,68,68,0.35); border-radius: 0.5rem; color: #fca5a5; font-size: 0.8125rem;"></div>
    <div x-show="notice" x-text="notice" role="status"
         style="margin-bottom: 1rem; padding: 0.625rem 0.875rem; background: rgba(34,197,94,0.1); border: 1px solid rgba(34,197,94,0.3); border-radius: 0.5rem; color: #4ade80; font-size: 0.8125rem;"></div>

    {{-- Colar lista --}}
    <div x-show="supplierId && !review" class="sl-card" style="padding: 0.875rem; margin-bottom: 1rem;">
        <textarea class="sl-input" rows="6" style="width: 100%; resize: vertical;" x-model="rawText" :disabled="busy"
                  aria-label="Lista do fornecedor" placeholder="Cole aqui a lista que o fornecedor mandou..."></textarea>
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap; margin-top: 0.625rem;">
            <label style="display: inline-flex; align-items: center; gap: 0.5rem; font-size: 0.8rem; color: #a4a4a4; cursor: pointer;">
                <input type="checkbox" x-model="isPartial" :disabled="busy">
                Lista parcial (não marcar como esgotado o que não aparecer)
            </label>
            <button type="button" class="sl-btn sl-btn-primary" @click="interpret()" :disabled="busy || rawText.trim().length < 10"
                    x-text="interpreting ? 'Lendo a lista...' : 'Interpretar'"></button>
        </div>
    </div>

    {{-- Conferência --}}
    <div x-show="review" class="sl-card" style="padding: 0.875rem; margin-bottom: 1rem; border-color: rgba(245,158,11,0.35);">
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap;">
            <div>
                <div style="font-size: 0.9rem; font-weight: 700; color: #fbbf24;">Confira antes de salvar</div>
                <label style="display: inline-flex; align-items: center; gap: 0.5rem; margin-top: 0.375rem; font-size: 0.8rem; color: #a4a4a4; cursor: pointer;">
                    <input type="checkbox" x-model="isPartial" @change="recompare()" :disabled="busy"> Lista parcial
                </label>
            </div>
            <div style="display: flex; gap: 0.5rem;">
                <button type="button" class="sl-btn" @click="cancelReview()" :disabled="busy">Voltar</button>
                <button type="button" class="sl-btn sl-btn-primary" @click="save()" :disabled="busy" x-text="saving ? 'Salvando...' : 'Salvar lista'"></button>
            </div>
        </div>
        <div x-show="review && review.notice" style="margin-top: 0.625rem; font-size: 0.8rem; color: #fbbf24;" x-text="review ? review.notice : ''"></div>
        <div x-show="looksPartial()" style="margin-top: 0.625rem; font-size: 0.8rem; color: #fca5a5;">
            Mais da metade dos itens da última lista não apareceu nesta. Se o fornecedor mandou só uma parte, marque "Lista parcial".
        </div>
    </div>

    {{-- Itens: conferência, lista atual ou uma lista antiga --}}
    <div x-show="current()">
        <div x-show="!review && shown" class="sl-bar" style="margin-bottom: 0.625rem; font-size: 0.8rem; color: #a4a4a4;">
            <span x-text="shown ? (isLatestShown() ? 'Lista atual' : 'Lista antiga') + ' · ' + formatDate(shown.created_at) + (shown.is_partial ? ' · parcial' : '') : ''"></span>
            <button type="button" class="sl-link" x-show="!isLatestShown()" @click="shown = latest">Voltar para a atual</button>
            <button type="button" class="sl-link" @click="showRaw = !showRaw" x-text="showRaw ? 'Ocultar texto original' : 'Ver texto original'"></button>
        </div>
        <pre x-show="showRaw && !review && shown" class="sl-card" x-text="shown ? shown.raw_text : ''"
             style="padding: 0.875rem; margin-bottom: 0.75rem; max-height: 20rem; overflow: auto; white-space: pre-wrap; font-size: 0.75rem; color: #a4a4a4;"></pre>

        <div style="display: flex; gap: 0.375rem; flex-wrap: wrap; align-items: center; margin-bottom: 0.625rem;">
            <button type="button" class="sl-btn" style="padding: 0.3rem 0.7rem; font-size: 0.75rem;" @click="filter = 'all'"
                    :style="filter === 'all' ? { borderColor: '#e3e3e3' } : {}" x-text="'Todos ' + (current() ? current().rows.length : 0)"></button>
            <template x-for="st in visibleStatuses()" :key="st.v">
                <button type="button" class="sl-btn" style="padding: 0.3rem 0.7rem; font-size: 0.75rem;" @click="filter = filter === st.v ? 'all' : st.v"
                        :style="{ color: st.color, borderColor: filter === st.v ? st.color : 'rgba(255,255,255,0.1)' }"
                        x-text="st.icon + ' ' + st.label + ' ' + current().counts[st.v]"></button>
            </template>
            <input type="text" class="sl-input" style="flex: 1; min-width: 160px; max-width: 280px; padding: 0.35rem 0.625rem; font-size: 0.8rem;"
                   x-model="search" placeholder="Buscar produto..." aria-label="Buscar produto">
        </div>

        <div class="sl-card" style="overflow: hidden; margin-bottom: 1rem;">
            <template x-for="(row, i) in visibleRows()" :key="(row.id || row.match_key) + '_' + i">
                <div class="sl-row" :style="{ opacity: row.available ? 1 : 0.6 }">
                    <span class="sl-badge" :style="{ color: statusOf(row).color, background: statusOf(row).bg }"
                          x-text="statusOf(row).icon + ' ' + statusOf(row).label"></span>

                    {{-- Leitura --}}
                    <template x-if="!review || !row.in_text">
                        <div style="display: contents;">
                            <span class="sl-name">
                                <span x-text="row.name"></span>
                                <span x-show="priceChange(row)" class="sl-note" :style="{ color: statusOf(row).color }" x-text="priceChange(row)"></span>
                                <span x-show="review" class="sl-note" x-text="'Não apareceu nesta lista'"></span>
                                <span x-show="!review && !row.available && row.last_seen_at" class="sl-note"
                                      x-text="'Visto por último em ' + formatDate(row.last_seen_at)"></span>
                            </span>
                            <span x-show="row.quantity" style="font-size: 0.75rem; color: #818181;" x-text="row.quantity + ' un'"></span>
                            <span style="font-size: 0.875rem; font-weight: 700; color: #e3e3e3;" x-text="money(row.price, row.currency)"></span>
                        </div>
                    </template>

                    {{-- Edição na conferência --}}
                    <template x-if="review && row.in_text">
                        <div style="display: contents;">
                            <span class="sl-name">
                                <input type="text" class="sl-input" style="width: 100%; padding: 0.35rem 0.5rem; font-size: 0.8125rem;" aria-label="Nome do produto"
                                       maxlength="200" x-model="row.name" @change="recompare()" :disabled="busy">
                                <span x-show="priceChange(row)" class="sl-note" :style="{ color: statusOf(row).color }" x-text="priceChange(row)"></span>
                                <span x-show="row.read_as && row.read_as !== row.name" class="sl-note">
                                    Lido como: <span x-text="row.read_as"></span> ·
                                    <button type="button" class="sl-link" style="font-size: 0.7rem;" @click="separate(row)" :disabled="busy">é outro produto</button>
                                </span>
                                <span x-show="row.currency_changed" class="sl-note" style="color: #fbbf24;">A moeda mudou desde a última lista. Confira o preço.</span>
                                <span x-show="row.duplicated" class="sl-note" style="color: #fbbf24;">Apareceu mais de uma vez. Ficou o menor preço.</span>
                                <span x-show="row.available && !row.price" class="sl-note" style="color: #fbbf24;">Sem preço na lista. Não vai para Cotações.</span>
                            </span>
                            <label style="display: inline-flex; align-items: center; gap: 0.375rem; font-size: 0.75rem; color: #a4a4a4;">
                                <input type="checkbox" x-model="row.available" @change="recompare()" :disabled="busy"> Tem
                            </label>
                            <select class="sl-input" style="padding: 0.35rem 1.75rem 0.35rem 0.5rem; font-size: 0.8rem;" x-model="row.currency" @change="recompare()" :disabled="busy" aria-label="Moeda">
                                <option value="BRL">R$</option>
                                <option value="USD">US$</option>
                            </select>
                            <input type="number" step="0.01" min="0.01" class="sl-input" style="width: 6.5rem; padding: 0.35rem 0.5rem; text-align: right;" aria-label="Preço"
                                   x-model="row.price" @change="recompare()" :disabled="busy">
                            <button type="button" class="sl-link" @click="removeRow(row)" :disabled="busy">Remover</button>
                        </div>
                    </template>
                </div>
            </template>
            <div x-show="visibleRows().length === 0" style="padding: 1.5rem; text-align: center; font-size: 0.8125rem; color: #818181;">Nenhum item neste filtro.</div>
        </div>
    </div>

    <div x-show="supplierId && !busy && !current()" class="sl-card" style="padding: 2rem; text-align: center; font-size: 0.875rem; color: #818181;">
        Nenhuma lista deste fornecedor ainda. A primeira serve de base para as próximas comparações.
    </div>

    {{-- Histórico --}}
    <div x-show="!review && history.length > 0">
        <h3 style="font-size: 0.8rem; font-weight: 700; color: #a4a4a4; margin-bottom: 0.5rem;">Histórico</h3>
        <div class="sl-card" style="overflow: hidden;">
            <template x-for="(h, i) in history" :key="h.id">
                <div class="sl-row" style="font-size: 0.8rem; color: #a4a4a4;">
                    <button type="button" class="sl-link" style="font-size: 0.8rem; color: #e3e3e3;" @click="openList(h.id)" :disabled="busy" x-text="formatDate(h.created_at)"></button>
                    <span x-text="historySummary(h)" style="flex: 1; min-width: 12rem;"></span>
                    <button type="button" class="sl-link" style="color: #f87171;" x-show="i === 0" @click="undo(h)" :disabled="busy">Desfazer</button>
                </div>
            </template>
        </div>
    </div>
</div>
