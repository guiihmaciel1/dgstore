<x-app-layout>
    <x-slot name="title">Simulador de Negociação</x-slot>
    <div class="pt-4 pb-28 sm:pt-6 lg:pb-6" x-data="negotiationSimulator()" x-init="init()">
        <div class="px-4 sm:px-6 lg:px-8">

            {{-- Header --}}
            <div class="flex items-center justify-between mb-4 sm:mb-6 flex-wrap gap-3">
                <div>
                    @php $dealIdParam = request()->get('deal_id'); @endphp
                    @if($dealIdParam)
                        <a href="{{ route('crm.show', $dealIdParam) }}" style="font-size: 0.75rem; color: #3b82f6; text-decoration: none; display: inline-flex; align-items: center; gap: 0.25rem; margin-bottom: 0.25rem;">
                            <svg style="width: 12px; height: 12px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                            Voltar ao negócio
                        </a>
                    @endif
                    <h1 class="text-lg sm:text-2xl font-bold text-dg-100">Simulador de Negociação</h1>
                    <p class="text-sm text-dg-300">Monte propostas completas com trade-in e parcelamento</p>
                </div>
                <button @click="clearAll()" type="button"
                        class="min-h-[44px] px-4 rounded-[10px] border border-border-strong bg-surface-overlay text-sm font-semibold text-dg-100 hover:border-dg-400 cursor-pointer transition-colors">
                    Nova simulação
                </button>
            </div>

            {{-- Layout: mobile = coluna única / desktop = 2 colunas --}}
            <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_minmax(340px,420px)] gap-4 sm:gap-5 items-start">

                {{-- Inputs + Results --}}
                <div class="min-w-0 space-y-4">
                    <section class="bg-surface-raised rounded-[14px] border border-border p-4 sm:p-5 space-y-4">
                        @include('tools.negotiation._quick-values')
                        @include('tools.negotiation._product-form')
                        @include('tools.negotiation._payment-inputs')
                    </section>
                    @include('tools.negotiation._results')
                </div>

                {{-- Preview da mensagem (direita no desktop, sticky) --}}
                <div class="min-w-0 space-y-4">
                    @include('tools.negotiation._message-preview')
                    @if(auth()->user()->canViewOwnCommissions())
                        @include('tools.negotiation._commission-preview')
                    @endif
                </div>

            </div>
        </div>

        {{-- Barra fixa no celular --}}
        <div x-show="productPrice > 0" x-cloak
             class="lg:hidden fixed inset-x-0 bottom-0 z-40 bg-surface-overlay border-t border-border-strong px-4 pt-2.5 flex items-center justify-between gap-3"
             style="padding-bottom: calc(0.625rem + env(safe-area-inset-bottom));">
            <div class="min-w-0">
                <span class="block text-[13px] text-dg-300" x-text="mobileSummary.label"></span>
                <strong class="block text-lg leading-tight whitespace-nowrap" :class="mobileSummary.warning ? 'text-amber-400' : 'text-white'" x-text="mobileSummary.value"></strong>
            </div>
            <button type="button" @click="copyMessage()" :disabled="proposalBlocked"
                    class="shrink-0 min-h-[48px] px-5 rounded-[10px] border-none text-[15px] font-bold cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
                    :class="copied ? 'bg-emerald-600 text-white' : 'bg-dg-100 text-surface'"
                    x-text="copied ? 'Copiado!' : 'Copiar proposta'"></button>
        </div>

        {{-- Toast --}}
        <div x-show="toast"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0 translate-y-2"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             x-cloak
             class="fixed bottom-24 lg:bottom-6 left-1/2 -translate-x-1/2 bg-surface text-white px-6 py-3 rounded-xl text-sm font-semibold shadow-[0_8px_24px_rgba(0,0,0,0.3)] z-50 flex items-center gap-2">
            <svg class="w-[18px] h-[18px] text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
            </svg>
            <span x-text="toast"></span>
        </div>
    </div>

    @push('scripts')
    <script>
    function negotiationSimulator() {
        return {
            quickValues: @json($quickValuesFromMarketing ?? []),
            quickValuesEncomenda: @json($quickValuesEncomenda ?? []),
            quickValuesUsed: @json($quickValuesUsed ?? []),
            tradeInModels: @json($tradeInModels ?? []),
            saleMode: 'pronta',
            deliveryDate: '',

            get activeQuickValues() {
                return this.saleMode === 'encomenda' ? this.quickValuesEncomenda : this.quickValues;
            },

            get quickValueOptions() {
                return this.flatQuickValues(this.activeQuickValues);
            },
            canViewFinancials: {{ auth()->user()->canViewFinancials() ? 'true' : 'false' }},
            canViewCommissions: {{ auth()->user()->canViewOwnCommissions() ? 'true' : 'false' }},
            toast: '',
            copied: false,
            cardLoading: false,
            activePreset: 'even',
            evalSearch: '',
            evalDropdownOpen: false,
            evalCopied: false,
            evalSent: false,

            productCost: 0,
            usedMeta: { battery: null, hasBox: false, hasCable: false, notes: '', isUsed: false },
            caseEnabled: false,
            caseQty: 0,
            caseUnitPrice: 30,
            caseTotalOverride: null,
            accessoryCasePrice: 0,
            chargerEnabled: false,
            accessoryChargerPrice: 0,
            product: { description: '', priceInput: '' },
            tradeIn: {
                showEval: false, model: '', storage: '', battery: 100,
                deviceState: 'original', noBox: false, noCable: false,
                result: null, error: null, loading: false, offeredInput: '',
            },
            downPaymentInput: '',
            numberGame: { enabled: false, boost: 0 },
            cardResults: [],
            paymentMode: 'single',
            splitCards: [
                { id: 1, limitInput: '', installments: 12 },
                { id: 2, limitInput: '', installments: 12 },
            ],
            splitResult: null,
            splitError: '',
            copiedSplitCard: null,

            saveModal: {
                open: false,
                tab: 'search',
                search: '',
                results: [],
                selectedCustomer: null,
                notes: '',
                saving: false,
                newCustomer: { name: '', phone: '', instagram: '' },
                creating: false,
                createError: '',
            },

            presets: [
                { key: 'all', label: 'Todas' },
                { key: 'even', label: 'Pares' },
                { key: 'up_to_12', label: 'Até 12x' },
                { key: 'above_6', label: '6x+' },
                { key: 'above_10', label: '10x+' },
            ],

            _evalTimer: null,
            _recalcTimer: null,
            _recalcSeq: 0,
            _splitTimer: null,
            _nextSplitCardId: 3,

            init() {
                const debouncedRecalc = () => {
                    clearTimeout(this._recalcTimer);
                    this._recalcTimer = setTimeout(() => this.recalculate(), 300);
                };
                this.$watch('product.priceInput', debouncedRecalc);
                this.$watch('downPaymentInput', debouncedRecalc);
                this.$watch('tradeIn.offeredInput', debouncedRecalc);
                this.$watch('splitKey', () => {
                    clearTimeout(this._splitTimer);
                    this.splitError = '';
                    this._splitTimer = setTimeout(() => this.recalculateSplit(), 300);
                });

                const params = new URLSearchParams(window.location.search);

                if (params.get('deal_id') && params.get('customer_id')) {
                    this.loadCustomerForDeal(params.get('customer_id'));
                }
                if (params.get('product') && !params.get('snap_product')) {
                    this.product.description = params.get('product');
                }

                if (params.get('snap_product')) {
                    this.product.description = params.get('snap_product');
                    this.product.priceInput = this.fmt(parseFloat(params.get('snap_price')) || 0);
                    this.productCost = parseFloat(params.get('snap_cost')) || 0;
                    if (params.get('snap_tradein_model')) {
                        this.tradeIn.model = params.get('snap_tradein_model');
                        this.tradeIn.storage = params.get('snap_tradein_storage') || '';
                        this.tradeIn.battery = parseInt(params.get('snap_tradein_battery')) || 100;
                        this.tradeIn.offeredInput = this.fmt(parseFloat(params.get('snap_tradein_value')) || 0);
                        this.tradeIn.showEval = true;
                        const sysValue = parseFloat(params.get('snap_tradein_system_value')) || 0;
                        if (sysValue > 0) {
                            this.tradeIn.result = { resale_price: sysValue };
                        }
                    }
                    this.$nextTick(() => this.recalculate());
                }
            },

            get productPrice() { return this.parseNum(this.product.priceInput); },
            get tradeInValue() { return this.parseNum(this.tradeIn.offeredInput); },
            get downPayment() { return this.parseNum(this.downPaymentInput); },
            get cardBalance() {
                return Math.max(0, this.productPrice - this.tradeInValue - this.downPayment);
            },
            get activeBoost() {
                return this.numberGame.enabled ? this.numberGame.boost : 0;
            },
            get displayTradeInValue() {
                return this.tradeInValue + this.activeBoost;
            },
            get displayBalance() {
                return Math.max(0, (this.productPrice + this.activeBoost) - this.displayTradeInValue - this.downPayment);
            },
            get boostMax() {
                return Math.max(0, Math.floor(this.tradeInValue / 50) * 50) || 500;
            },
            get tradeInStorages() {
                return this.tradeInModels[this.tradeIn.model] || [];
            },
            get needsManagerApproval() {
                const m = this.tradeIn.model;
                const s = this.tradeIn.storage;
                if (!m) return false;
                if (this.tradeIn.result?.confidence === 'low') return true;
                if (/\d+e$/i.test(m)) return true;
                if (/plus$/i.test(m)) return true;
                const baseMatch = m.match(/iPhone (\d+)$/);
                if (baseMatch) {
                    const gen = parseInt(baseMatch[1]);
                    if (gen >= 11 && gen <= 16 && ['256GB', '512GB', '1TB'].includes(s)) return true;
                }
                return false;
            },
            get evalWhatsappText() {
                if (!this.tradeIn.result) return '';
                return `Pessoal, ${this.tradeIn.model}, saúde bateria ${this.tradeIn.battery}%, ${this.tradeIn.storage} avaliado em R$ ${this.fmt(this.tradeIn.result.suggested_price)}, posso prosseguir?`;
            },

            // Identifica o cálculo pedido; um resultado com outra chave está desatualizado e não é exibido.
            get splitKey() {
                if (this.paymentMode !== 'split' || this.cardBalance <= 0) return '';
                return JSON.stringify({
                    net_amount: Math.round(this.cardBalance * 100) / 100,
                    cards: this.splitCards.map(c => ({
                        limit: this.parseNum(c.limitInput) > 0 ? this.parseNum(c.limitInput) : null,
                        installments: c.installments,
                    })),
                });
            },
            get currentSplit() {
                return this.splitKey && this.splitResult?.key === this.splitKey ? this.splitResult : null;
            },
            get proposalBlocked() {
                if (this.productPrice <= 0) return true;
                return this.splitKey !== '' && (!this.currentSplit || this.currentSplit.remaining > 0);
            },
            get proposalBlockedReason() {
                if (this.productPrice <= 0) return 'Escolha um produto ou digite o preço para montar a proposta.';
                if (this.splitError) return this.splitError;
                return this.currentSplit ? 'A proposta aparece quando os cartões fecharem o saldo.' : 'Calculando...';
            },
            get mobileSummary() {
                if (!this.splitKey) return { label: 'Saldo à vista', value: 'R$ ' + this.fmt(this.cardBalance), warning: false };
                if (!this.currentSplit) return { label: 'Total nos cartões', value: '...', warning: false };
                const missing = this.currentSplit.remaining > 0;
                return {
                    label: missing ? 'Falta cobrir' : 'Total nos cartões',
                    value: 'R$ ' + this.fmt(missing ? this.currentSplit.remaining : this.currentSplit.total_charged),
                    warning: missing,
                };
            },
            get revenueTotal() {
                let rev = this.productPrice;
                if (this.tradeIn.result) {
                    rev += (this.tradeIn.result.resale_price || 0) - this.tradeInValue;
                }
                return rev;
            },

            get caseCombos() {
                const unit = this.caseUnitPrice;
                const roundTo5 = v => Math.round(v / 5) * 5;
                return [
                    { qty: 1, total: unit },
                    { qty: 2, total: roundTo5(unit * 2 * 0.85) },
                    { qty: 3, total: roundTo5(unit * 3 * 0.75) },
                ].map(c => ({ ...c, commission: Math.max(0, c.total - 10 * c.qty) * 0.5 }));
            },
            toggleCaseCombo(combo) {
                const selected = this.caseQty !== combo.qty;
                this.caseEnabled = selected;
                this.caseQty = selected ? combo.qty : 0;
                this.caseTotalOverride = selected ? combo.total : null;
            },

            get commissionEstimate() {
                const RATE = 0.10;
                const CASE_BASE = 10;
                const CHARGER_BASE = 80;
                const ACC_RATE = 0.50;
                let profit = 0;
                let caseComm = 0;
                let chargerComm = 0;

                if (this.productCost > 0 && this.productPrice > 0) {
                    const lucro = this.productPrice - this.productCost;
                    if (lucro > 0) {
                        profit = lucro * RATE;
                    }
                }

                if (this.caseEnabled) {
                    const qty = parseInt(this.caseQty) || 0;
                    const unitP = parseFloat(this.caseUnitPrice) || 0;
                    const caseTotal = this.caseTotalOverride !== null ? this.caseTotalOverride : unitP * qty;
                    this.accessoryCasePrice = caseTotal;
                    if (qty > 0 && caseTotal > CASE_BASE * qty) {
                        caseComm = (caseTotal - CASE_BASE * qty) * ACC_RATE;
                    }
                } else {
                    this.accessoryCasePrice = 0;
                }
                if (this.chargerEnabled && this.accessoryChargerPrice > CHARGER_BASE) {
                    chargerComm = (this.accessoryChargerPrice - CHARGER_BASE) * ACC_RATE;
                }

                const total = profit + caseComm + chargerComm;
                return {
                    profit: Math.round(profit * 100) / 100,
                    caseComm: Math.round(caseComm * 100) / 100,
                    chargerComm: Math.round(chargerComm * 100) / 100,
                    accessoryTotal: Math.round((caseComm + chargerComm) * 100) / 100,
                    total: Math.round(total * 100) / 100,
                };
            },

            selectQuickValue(name, value, costPrice, meta) {
                if (meta?.isUsed) this.saleMode = 'pronta';
                this.product.description = name;
                this.product.priceInput = this.fmt(value);
                this.productCost = costPrice || 0;
                this.usedMeta = meta || { battery: null, hasBox: false, hasCable: false, notes: '', isUsed: false };
                this.recalculate();
            },
            isQuickValueActive(name, value) {
                return this.product.description === name && this.product.priceInput === this.fmt(value);
            },

            // Cada opção clicável; "colors" permite achar a mesma cor quando o agrupamento por preço muda entre os modos.
            flatQuickValues(list) {
                return list.flatMap(qv => {
                    const base = qv.model_base || qv.name;
                    if (!qv.variants || qv.variants.length === 0) {
                        return [{ name: qv.name, base: qv.name, value: qv.value, cost: qv.cost_price || 0, colors: [base], dots: [] }];
                    }
                    return qv.variants.map(v => ({
                        name: qv.name + ' ' + v.label,
                        base: qv.name,
                        value: v.value,
                        cost: v.cost_price || 0,
                        colors: (v.colors && v.colors.length ? v.colors : [{ label: v.label }]).map(c => base + ' ' + c.label),
                        dots: v.colors && v.colors.length ? v.colors.map(c => c.hex) : [v.color],
                    }));
                });
            },

            setSaleMode(mode) {
                if (this.saleMode === mode) return;

                const current = this.flatQuickValues(this.activeQuickValues)
                    .find(o => this.isQuickValueActive(o.name, o.value));
                this.saleMode = mode;
                if (!current) return;

                const matches = this.flatQuickValues(this.activeQuickValues)
                    .filter(o => o.colors.some(c => current.colors.includes(c)));
                if (matches.length === 1) {
                    this.selectQuickValue(matches[0].name, matches[0].value, matches[0].cost);
                } else {
                    this.product = { description: '', priceInput: '' };
                    this.productCost = 0;
                    this.recalculate();
                }
            },

            todayIso() {
                const d = new Date();
                const pad = n => String(n).padStart(2, '0');
                return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
            },

            deliveryLine(format) {
                if (this.saleMode !== 'encomenda' || this.usedMeta?.isUsed) return '';
                const date = this.deliveryDate ? this.deliveryDate.split('-').reverse().join('/') : '';
                if (format === 'summary') {
                    return date ? `Entrega: Sob encomenda — previsão ${date}` : 'Entrega: Sob encomenda';
                }
                return date ? `📦 *Sob encomenda* — Previsão de entrega: *${date}*` : '📦 *Sob encomenda*';
            },
            chipLabel(name) {
                return name
                    .replace(/iPhone\s+(\d+)\s+Pro\s+Max/i, '$1PM')
                    .replace(/iPhone\s+(\d+)\s+Pro/i, '$1P')
                    .replace(/iPhone\s+(\d+)/i, '$1');
            },

            filteredTradeInModels(search) {
                if (!search) return this.tradeInModels;
                const s = search.toLowerCase();
                return Object.fromEntries(
                    Object.entries(this.tradeInModels).filter(([k]) => k.toLowerCase().includes(s))
                );
            },
            groupedTradeInModels(search) {
                const filtered = this.filteredTradeInModels(search);
                const groups = {};
                for (const name of Object.keys(filtered)) {
                    const match = name.match(/iPhone (\d+)/);
                    const gen = match ? `iPhone ${match[1]}` : 'Outros';
                    if (!groups[gen]) groups[gen] = [];
                    groups[gen].push(name);
                }
                return Object.entries(groups).map(([generation, models]) => ({ generation, models }));
            },
            selectTradeInModel(name) {
                this.tradeIn.model = name;
                this.evalSent = false;
                const storages = this.tradeInModels[name] || [];
                if (!storages.includes(this.tradeIn.storage)) {
                    this.tradeIn.storage = storages[0] || '';
                }
                this.debouncedEvaluate();
            },
            clearTradeIn() {
                this.numberGame = { enabled: false, boost: 0 };
                this.tradeIn.model = '';
                this.tradeIn.storage = '';
                this.tradeIn.battery = 100;
                this.tradeIn.deviceState = 'original';
                this.tradeIn.noBox = false;
                this.tradeIn.noCable = false;
                this.tradeIn.result = null;
                this.tradeIn.error = null;
                this.evalSearch = '';
                this.evalDropdownOpen = false;
                this.tradeIn.offeredInput = '';
                this.recalculate();
            },

            debouncedEvaluate() {
                clearTimeout(this._evalTimer);
                this._evalTimer = setTimeout(() => this.evaluateTradeIn(), 600);
            },

            async evaluateTradeIn() {
                if (!this.tradeIn.model || !this.tradeIn.storage) return;

                this.tradeIn.loading = true;
                this.tradeIn.error = null;

                try {
                    const res = await fetch('{{ route("negotiation.evaluate") }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({
                            model: this.tradeIn.model,
                            storage: this.tradeIn.storage,
                            battery_health: this.tradeIn.battery,
                            device_state: this.tradeIn.deviceState,
                            no_box: this.tradeIn.noBox,
                            no_cable: this.tradeIn.noCable,
                        }),
                    });

                    const json = await res.json();

                    if (!res.ok || !json.success) {
                        this.tradeIn.error = json.message || 'Erro ao avaliar.';
                        this.tradeIn.result = null;
                        return;
                    }

                    const data = json.data;
                    if (data.listings_count === 0) {
                        this.tradeIn.error = 'Nenhum anúncio encontrado para este modelo.';
                        this.tradeIn.result = null;
                        return;
                    }

                    this.tradeIn.result = data;
                } catch (e) {
                    this.tradeIn.error = 'Erro de conexão com o avaliador.';
                    this.tradeIn.result = null;
                } finally {
                    this.tradeIn.loading = false;
                }
            },

            async recalculate() {
                const seq = ++this._recalcSeq;
                const balance = this.cardBalance;
                if (balance <= 0) {
                    this.cardResults = [];
                    this.cardLoading = false;
                    return;
                }

                this.cardLoading = true;
                try {
                    const res = await fetch('/api/card-fees/calculate-all', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        },
                        body: JSON.stringify({ net_amount: balance }),
                    });
                    const json = await res.json();
                    if (seq !== this._recalcSeq) return;

                    if (json.success) {
                        const prev = this.activePreset || 'even';
                        this.cardResults = json.data.map(r => ({
                            ...r,
                            label: r.installments === 1 ? 'Crédito 1x' : `Crédito ${r.installments}x`,
                            selected: true,
                        }));
                        this.setSelection(prev);
                    } else {
                        this.cardResults = [];
                    }
                } catch (e) {
                    if (seq === this._recalcSeq) this.cardResults = [];
                } finally {
                    if (seq === this._recalcSeq) this.cardLoading = false;
                }
            },

            async recalculateSplit() {
                const key = this.splitKey;
                if (!key || this.currentSplit) return;

                try {
                    const res = await fetch('{{ route("card-fees.calculate-split") }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                        },
                        body: key,
                    });
                    const json = await res.json();
                    if (key !== this.splitKey) return;
                    if (!json.success) throw new Error();
                    this.splitResult = { ...json.data, key };
                } catch (e) {
                    if (key === this.splitKey) this.splitError = 'Não foi possível calcular a divisão. Altere um valor para tentar de novo.';
                }
            },
            addSplitCard() {
                if (this.splitCards.length >= 6) return;
                this.splitCards.push({ id: this._nextSplitCardId++, limitInput: '', installments: 12 });
            },
            removeSplitCard(id) {
                this.splitCards = this.splitCards.filter(c => c.id !== id);
            },
            coverRemainingWithPix() {
                if (!this.currentSplit) return;
                this.downPaymentInput = this.fmt(this.downPayment + this.currentSplit.remaining);
            },
            splitCardDetail(index) {
                const card = this.currentSplit?.cards[index];
                if (!card) return 'Calculando...';
                if (card.charge_amount <= 0) return 'Não precisa usar este cartão';
                return `${card.installments}x de R$ ${this.fmt(card.installment_value)}`;
            },
            splitLines() {
                const lines = [];
                this.currentSplit?.cards.forEach((c, i) => {
                    if (c.charge_amount > 0) lines.push(`  Cartão ${i + 1} › ${c.installments}x de R$ ${this.fmt(c.installment_value)}`);
                });
                return lines;
            },
            async copySplitCharge(id, index) {
                if (!this.currentSplit) return;
                try {
                    await navigator.clipboard.writeText(this.fmt(this.currentSplit.cards[index].charge_amount));
                    this.copiedSplitCard = id;
                    this.showToast('Valor copiado!');
                    setTimeout(() => { this.copiedSplitCard = null; }, 2000);
                } catch (e) {}
            },

            setSelection(preset) {
                this.activePreset = preset;
                const maxInst = Math.max(...this.cardResults.map(r => r.installments));
                this.cardResults.forEach(r => {
                    const isLast = r.installments === maxInst;
                    if (preset === 'all') r.selected = true;
                    else if (preset === 'even') r.selected = r.installments % 2 === 0 || isLast;
                    else if (preset === 'up_to_12') r.selected = (r.installments >= 2 && r.installments <= 12 && r.installments % 2 === 0) || isLast;
                    else if (preset === 'above_6') r.selected = (r.installments >= 6 && r.installments % 2 === 0) || isLast;
                    else if (preset === 'above_10') r.selected = (r.installments >= 10 && r.installments % 2 === 0) || isLast;
                });
            },

            buildMessage() {
                const lines = [];
                const balance = this.cardBalance;

                const desc = this.product.description || 'Produto';
                lines.push(`📱 *${desc}*`);
                if (this.deliveryLine()) lines.push(this.deliveryLine());

                if (this.usedMeta?.isUsed) {
                    const details = [];
                    if (this.usedMeta.battery) details.push(`🔋 Bateria: *${this.usedMeta.battery}%*`);
                    if (this.usedMeta.hasBox) details.push('📦 Com caixa');
                    if (this.usedMeta.hasCable) details.push('🔌 Com cabo');
                    if (details.length > 0) lines.push(details.join(' | '));
                    if (this.usedMeta.notes && !this.usedMeta.notes.startsWith('Origem:')) {
                        lines.push(`📝 _${this.usedMeta.notes}_`);
                    }
                }

                if (this.tradeInValue > 0) {
                    const tiDesc = this.tradeIn.model
                        ? this.tradeIn.model + (this.tradeIn.storage ? ' ' + this.tradeIn.storage : '')
                        : 'Seu aparelho';
                    const tiDisplay = this.activeBoost > 0
                        ? `${tiDesc} *(R$ ${this.fmt(this.displayTradeInValue)})*`
                        : tiDesc;
                    lines.push(`🔄 *Seu seminovo:* ${tiDisplay}`);
                }

                if (this.downPayment > 0) {
                    lines.push(`💵 Entrada: *R$ ${this.fmt(this.downPayment)}*`);
                }

                if (balance > 0) {
                    if (this.tradeInValue > 0 || this.downPayment > 0) lines.push('');
                    lines.push(`━━━━━━━━━━━━━━━`);
                    const hasTradeInOrDown = this.tradeInValue > 0 || this.downPayment > 0;
                    const label = hasTradeInOrDown
                        ? `Diferença com desconto à vista: R$ ${this.fmt(balance)}`
                        : `Valor com desconto à vista: R$ ${this.fmt(balance)}`;
                    lines.push(`✅ *${label}*`);

                    const selected = this.paymentMode === 'split' ? [] : this.cardResults.filter(r => r.selected);
                    if (this.currentSplit) {
                        lines.push('');
                        lines.push('💳 *No cartão:*');
                        lines.push(...this.splitLines());
                        lines.push(`  Total: R$ ${this.fmt(this.currentSplit.total_charged)}`);
                    }
                    if (selected.length > 0) {
                        lines.push('');
                        lines.push(`💳 *Parcele em até ${selected[selected.length - 1].installments}x:*`);
                        selected.forEach(r => {
                            lines.push(`  ${r.installments}x › R$ ${this.fmt(r.installment_value)}`);
                        });
                    }
                }

                lines.push('');
                const expiry = this.getExpiryDate();
                lines.push(`⏳ _Simulação válida somente hoje (${expiry})_`);

                return lines.join('\n');
            },

            getExpiryDate() {
                return new Date().toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric' });
            },

            buildSaleSummary() {
                const lines = [];
                lines.push('RESUMO DA VENDA');
                lines.push('━━━━━━━━━━━━━━━');
                lines.push('');

                const clientName = this.saveModal.selectedCustomer?.name || '—';
                lines.push(`Cliente: ${clientName}`);
                lines.push(`Produto: ${this.product.description || '—'}`);
                if (this.deliveryLine('summary')) lines.push(this.deliveryLine('summary'));
                lines.push(`Preço de venda: R$ ${this.fmt(this.productPrice)}`);

                if (this.tradeInValue > 0) {
                    const tiModel = this.tradeIn.model
                        ? this.tradeIn.model + (this.tradeIn.storage ? ' ' + this.tradeIn.storage : '')
                        : 'Seminovo do cliente';
                    lines.push('');
                    lines.push(`Seminovo (trade-in): ${tiModel}`);
                    if (this.tradeIn.battery && this.tradeIn.battery < 100) {
                        lines.push(`Saúde da bateria: ${this.tradeIn.battery}%`);
                    }
                    lines.push(`Valor do seminovo: R$ ${this.fmt(this.tradeInValue)}`);
                }

                if (this.downPayment > 0) {
                    lines.push('');
                    lines.push(`Entrada (Pix): R$ ${this.fmt(this.downPayment)}`);
                }

                if (this.cardBalance > 0) {
                    lines.push('');
                    lines.push(`Saldo no cartão: R$ ${this.fmt(this.cardBalance)}`);

                    const selected = this.paymentMode === 'split' ? [] : this.cardResults.filter(r => r.selected);
                    if (this.currentSplit) {
                        lines.push('');
                        lines.push('Divisão nos cartões:');
                        this.currentSplit.cards.forEach((c, i) => {
                            if (c.charge_amount <= 0) return;
                            lines.push(`  Cartão ${i + 1}: passar R$ ${this.fmt(c.charge_amount)} em ${c.installments}x de R$ ${this.fmt(c.installment_value)}`);
                        });
                        lines.push(`  Total nos cartões: R$ ${this.fmt(this.currentSplit.total_charged)}`);
                    }
                    if (selected.length > 0) {
                        lines.push('');
                        lines.push('Parcelamento:');
                        selected.forEach(r => {
                            lines.push(`  ${r.installments}x › R$ ${this.fmt(r.installment_value)}`);
                        });
                    }
                }

                const qty = parseInt(this.caseQty) || 0;
                const caseTotal = this.caseTotalOverride !== null ? this.caseTotalOverride : (this.caseUnitPrice * qty);
                const hasCase = qty > 0 && caseTotal > 0;
                const hasCharger = this.accessoryChargerPrice > 0;

                if (hasCase || hasCharger) {
                    lines.push('');
                    lines.push('Acessórios:');
                    if (hasCase) {
                        lines.push(`  Capinha: ${qty}x — R$ ${this.fmt(caseTotal)}`);
                    }
                    if (hasCharger) {
                        lines.push(`  Carregador: R$ ${this.fmt(this.accessoryChargerPrice)}`);
                    }
                }

                if (this.canViewCommissions) {
                    const ce = this.commissionEstimate;
                    if (ce.total > 0) {
                        lines.push('');
                        lines.push(`COMISSÃO APROXIMADA: R$ ${this.fmt(ce.total)}`);
                        if (ce.profit > 0) {
                            lines.push(`  • Aparelho: R$ ${this.fmt(ce.profit)}`);
                        }
                        if (ce.accessoryTotal > 0) {
                            lines.push(`  • Acessórios: R$ ${this.fmt(ce.accessoryTotal)}`);
                        }
                        lines.push('');
                        lines.push('* A comissão pode variar caso o preço de custo altere até a efetivação da compra.');
                    }
                }

                return lines.join('\n');
            },

            copiedSummary: false,

            async copySaleSummary() {
                try {
                    await navigator.clipboard.writeText(this.buildSaleSummary());
                    this.copiedSummary = true;
                    this.showToast('Resumo da venda copiado!');
                    setTimeout(() => { this.copiedSummary = false; }, 2000);
                } catch (e) {}
            },

            async copyMessage() {
                try {
                    await navigator.clipboard.writeText(this.buildMessage());
                    this.copied = true;
                    this.showToast('Proposta copiada!');
                    setTimeout(() => { this.copied = false; }, 2000);
                } catch (e) {}
            },

            openSaveModal() {
                this.saveModal.open = true;
                this.saveModal.tab = 'search';
                this.saveModal.search = '';
                this.saveModal.results = [];
                this.saveModal.notes = '';
                this.saveModal.saving = false;
                this.saveModal.newCustomer = { name: '', phone: '', instagram: '' };
                this.saveModal.creating = false;
                this.saveModal.createError = '';
                if (this.saveModal.selectedCustomer) {
                    this.saveModal.tab = 'search';
                }
            },

            async searchSaveCustomers() {
                if (this.saveModal.search.length < 2) {
                    this.saveModal.results = [];
                    return;
                }
                const res = await fetch(`{{ route('customers.search') }}?q=${encodeURIComponent(this.saveModal.search)}`);
                this.saveModal.results = await res.json();
            },

            selectSaveCustomer(customer) {
                this.saveModal.selectedCustomer = customer;
                this.saveModal.results = [];
                this.saveModal.search = '';
            },

            async createAndSelectCustomer() {
                if (this.saveModal.creating) return;
                this.saveModal.creating = true;
                this.saveModal.createError = '';

                try {
                    const res = await fetch('{{ route("customers.store-quick") }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({
                            name: this.saveModal.newCustomer.name,
                            phone: this.saveModal.newCustomer.phone.replace(/\D/g, ''),
                            instagram: this.saveModal.newCustomer.instagram || null,
                        }),
                    });

                    const data = await res.json();

                    if (!res.ok) {
                        const errors = data.errors ? Object.values(data.errors).flat().join('. ') : (data.message || 'Erro ao cadastrar.');
                        this.saveModal.createError = errors;
                        return;
                    }

                    this.saveModal.selectedCustomer = data;
                    this.saveModal.newCustomer = { name: '', phone: '', instagram: '' };
                    this.showToast('Cliente ' + data.name + ' cadastrado!');
                } catch (e) {
                    this.saveModal.createError = 'Erro de conexão. Tente novamente.';
                } finally {
                    this.saveModal.creating = false;
                }
            },

            async saveSnapshot() {
                if (!this.saveModal.selectedCustomer || this.saveModal.saving || this.proposalBlocked) return;
                this.saveModal.saving = true;

                const urlParams = new URLSearchParams(window.location.search);
                const payload = {
                    customer_id: this.saveModal.selectedCustomer.id,
                    deal_id: urlParams.get('deal_id') || null,
                    product_description: this.product.description,
                    product_price: this.productPrice,
                    product_cost: this.productCost || null,
                    trade_in_model: this.tradeIn.model || null,
                    trade_in_storage: this.tradeIn.storage || null,
                    trade_in_battery: this.tradeIn.battery || null,
                    trade_in_value: this.tradeInValue || null,
                    trade_in_system_value: this.tradeIn.result?.resale_price || null,
                    down_payment: this.downPayment || 0,
                    card_balance: this.cardBalance || 0,
                    commission_estimate: this.commissionEstimate.total || 0,
                    message_text: this.buildMessage(),
                    notes: this.saveModal.notes || null,
                };

                try {
                    const res = await fetch('{{ route("negotiation.save-snapshot") }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        },
                        body: JSON.stringify(payload),
                    });
                    const data = await res.json();
                    if (data.success) {
                        this.saveModal.open = false;
                        this.showToast('Simulação salva para ' + this.saveModal.selectedCustomer.name);
                        const dealId = urlParams.get('deal_id');
                        if (dealId) {
                            setTimeout(() => window.location.href = `/crm/deals/${dealId}`, 1200);
                        }
                    } else {
                        this.showToast('Erro ao salvar simulação');
                    }
                } catch (e) {
                    this.showToast('Erro ao salvar simulação');
                } finally {
                    this.saveModal.saving = false;
                }
            },

            async loadCustomerForDeal(customerId) {
                try {
                    const res = await fetch(`/api/customers/search?q=id:${customerId}`);
                    const customers = await res.json();
                    if (customers.length > 0) {
                        this.saveModal.selectedCustomer = customers[0];
                    }
                } catch(e) {}
            },

            clearAll() {
                this.product = { description: '', priceInput: '' };
                this.productCost = 0;
                this.saleMode = 'pronta';
                this.deliveryDate = '';
                this.usedMeta = { battery: null, hasBox: false, hasCable: false, notes: '', isUsed: false };
                this.tradeIn = {
                    showEval: false, model: '', storage: '', battery: 100,
                    deviceState: 'original', noBox: false, noCable: false,
                    result: null, error: null, loading: false, offeredInput: '',
                };
                this.downPaymentInput = '';
                this.numberGame = { enabled: false, boost: 0 };
                this.recalculate();
                this.activePreset = 'even';
                this.paymentMode = 'single';
                this.splitCards = [1, 2].map(() => ({ id: this._nextSplitCardId++, limitInput: '', installments: 12 }));
                this.splitResult = null;
                this.caseEnabled = false;
                this.caseQty = 0;
                this.caseTotalOverride = null;
                this.chargerEnabled = false;
                this.accessoryChargerPrice = 0;
                if (!new URLSearchParams(window.location.search).get('deal_id')) {
                    this.saveModal.selectedCustomer = null;
                }
                this.evalSearch = '';
                this.evalDropdownOpen = false;
            },

            parseNum(value) {
                if (!value) return 0;
                let str = String(value).trim().replace(/\s/g, '');
                str = str.replace(/\./g, '').replace(',', '.');
                const n = parseFloat(str);
                return isNaN(n) ? 0 : n;
            },

            fmt(value) {
                if (value === null || value === undefined || isNaN(value)) return '0,00';
                return Number(value).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            },

            showToast(msg) {
                this.toast = msg;
                setTimeout(() => { this.toast = ''; }, 2000);
            },
        };
    }
    </script>
    @endpush
</x-app-layout>
