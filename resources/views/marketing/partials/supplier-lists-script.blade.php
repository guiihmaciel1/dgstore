<script>
function supplierLists() {
    const base = @json(url('/marketing/supplier-lists'));
    const STATUSES = [
        { v: 'new', icon: '🆕', label: 'Entrou', color: '#60a5fa', bg: 'rgba(96,165,250,0.12)' },
        { v: 'restocked', icon: '🔁', label: 'Voltou', color: '#a78bfa', bg: 'rgba(167,139,250,0.12)' },
        { v: 'down', icon: '⬇', label: 'Baixou', color: '#4ade80', bg: 'rgba(34,197,94,0.12)' },
        { v: 'up', icon: '⬆', label: 'Subiu', color: '#fbbf24', bg: 'rgba(245,158,11,0.12)' },
        { v: 'base', icon: '•', label: 'Disponível', color: '#a4a4a4', bg: 'rgba(255,255,255,0.05)' },
        { v: 'same', icon: '=', label: 'Sem mudança', color: '#a4a4a4', bg: 'rgba(255,255,255,0.05)' },
        { v: 'out', icon: '❌', label: 'Esgotou', color: '#f87171', bg: 'rgba(239,68,68,0.12)' },
        { v: 'still_out', icon: '–', label: 'Esgotado', color: '#818181', bg: 'rgba(255,255,255,0.04)' },
    ];
    const order = Object.fromEntries(STATUSES.map((s, i) => [s.v, i]));

    return {
        suppliers: [], supplierId: '', loaded: false,
        newSupplier: { open: false, name: '', origin: 'br' },
        rawText: '', isPartial: false,
        latest: null, shown: null, history: [], review: null,
        filter: 'all', search: '', showRaw: false,
        busy: false, interpreting: false, saving: false,
        error: '', notice: '',
        priceQuery: '', priceResults: null, priceError: '', priceSeq: 0,

        async request(url, method = 'GET', body = null) {
            let res;
            try {
                res = await fetch(url, {
                    method,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: body ? JSON.stringify(body) : null,
                });
            } catch (e) {
                throw new Error('Erro de conexão. Tente novamente.');
            }
            const data = await res.json().catch(() => null);
            if (!res.ok || data === null) {
                const first = data && data.errors ? Object.values(data.errors).flat()[0] : null;
                throw new Error(first || (data && res.status < 500 && data.message) || (res.status === 502 || res.status === 503 ? data?.message : null)
                    || 'O servidor não conseguiu concluir. Tente novamente.');
            }
            return data;
        },

        // Executa uma ação por vez e mostra o erro na tela
        async run(action) {
            if (this.busy) return;
            this.busy = true;
            this.error = '';
            this.notice = '';
            try {
                await action();
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        loadSuppliers() {
            if (this.loaded) return;
            return this.run(async () => {
                this.suppliers = await this.request(base + '/suppliers');
                this.loaded = true;
            });
        },

        // Independente do run(): dá para pesquisar no meio de uma conferência
        async searchPrices() {
            const seq = ++this.priceSeq;
            const q = this.priceQuery.trim();
            this.priceError = '';
            if (q.length < 2) { this.priceResults = null; return; }
            try {
                const results = await this.request(base + '/search?q=' + encodeURIComponent(q));
                if (seq === this.priceSeq) this.priceResults = results;
            } catch (e) {
                if (seq === this.priceSeq) { this.priceResults = null; this.priceError = e.message; }
            }
        },

        // Compara novo com novo e seminovo com seminovo; sem capacidade não vale como o mais barato
        cheapestOf(r) {
            const same = (this.priceResults || []).filter(x => x.used === r.used);
            const sure = same.filter(x => !x.no_capacity);
            return Math.min(...(sure.length ? sure : same).map(x => x.price));
        },
        isCheapest(r) { return !r.no_capacity && r.price === this.cheapestOf(r); },
        priceGap(r) {
            if (this.isCheapest(r)) return 'Mais barato';
            const diff = r.price - this.cheapestOf(r);
            return diff > 0 ? '+' + this.money(diff, 'BRL') : '';
        },

        daysOld(value) {
            const day = d => new Date(d.getFullYear(), d.getMonth(), d.getDate());
            return Math.round((day(new Date()) - day(new Date(value))) / 86400000);
        },
        listAge(value) {
            const days = this.daysOld(value);
            return 'Lista de ' + (days <= 0 ? 'hoje' : days === 1 ? 'ontem' : this.formatDate(value, true) + ' (há ' + days + ' dias)');
        },

        supplierLabel(s) {
            const origin = s.origin ? ' (' + s.origin.toUpperCase() + ')' : '';
            return s.name + origin + (s.last_list_at ? ' · última ' + this.formatDate(s.last_list_at, true) : '');
        },

        createSupplier() {
            return this.run(async () => {
                const s = await this.request(@json(route('suppliers.store')), 'POST', {
                    name: this.newSupplier.name.trim(), origin: this.newSupplier.origin, active: true,
                });
                this.suppliers = [...this.suppliers, { ...s, last_list_at: null }].sort((a, b) => a.name.localeCompare(b.name));
                this.newSupplier = { open: false, name: '', origin: 'br' };
                this.supplierId = s.id;
                this.resetSupplier();
            });
        },

        resetSupplier() {
            Object.assign(this, { rawText: '', isPartial: false, latest: null, shown: null, history: [], review: null, filter: 'all', search: '', showRaw: false });
        },

        selectSupplier() {
            this.resetSupplier();
            if (!this.supplierId) return;
            return this.run(async () => this.applyState(await this.request(base + '/suppliers/' + this.supplierId)));
        },

        applyState(data) {
            this.latest = data.latest;
            this.shown = data.latest;
            this.history = data.history;
            this.filter = 'all';
            const s = this.suppliers.find(s => s.id === this.supplierId);
            if (s) s.last_list_at = data.latest ? data.latest.created_at : null;
        },

        interpret() {
            return this.run(async () => {
                this.interpreting = true;
                try {
                    this.review = await this.request(base + '/suppliers/' + this.supplierId + '/preview', 'POST', { raw_text: this.rawText, is_partial: this.isPartial });
                    this.filter = 'all';
                    this.search = '';
                } finally {
                    this.interpreting = false;
                }
            });
        },

        payload(rows = null) {
            return {
                base_list_id: this.review.base_list_id,
                is_partial: this.isPartial,
                items: (rows || this.review.rows).filter(r => r.in_text).map(r => ({
                    previous_id: r.previous_id, read_as: r.read_as, category: r.category, name: r.name,
                    price: r.price === '' ? null : r.price, currency: r.currency, quantity: r.quantity, available: r.available,
                })),
            };
        },

        recompare(rows = null) {
            return this.run(async () => {
                const notice = this.review.notice;
                this.review = { ...await this.request(base + '/suppliers/' + this.supplierId + '/compare', 'POST', this.payload(rows)), notice };
            });
        },

        removeRow(row) {
            return this.recompare(this.review.rows.filter(r => r !== row));
        },

        // A IA ligou ao produto errado: volta ao nome lido e compara como item próprio
        separate(row) {
            row.previous_id = null;
            row.name = row.read_as;
            row.read_as = null;
            return this.recompare();
        },

        cancelReview() {
            this.review = null;
            this.filter = 'all';
        },

        save() {
            return this.run(async () => {
                this.saving = true;
                try {
                    const data = await this.request(base + '/suppliers/' + this.supplierId, 'POST', { ...this.payload(), raw_text: this.rawText });
                    this.review = null;
                    this.rawText = '';
                    this.isPartial = false;
                    this.applyState(data);
                    this.notice = 'Lista salva.';
                    this.searchPrices();
                } finally {
                    this.saving = false;
                }
            });
        },

        openList(id) {
            if (this.latest && this.latest.id === id) { this.shown = this.latest; return; }
            return this.run(async () => {
                this.shown = await this.request(base + '/' + id);
                this.filter = 'all';
            });
        },

        undo(h) {
            if (!confirm('Desfazer a lista de ' + this.formatDate(h.created_at) + '? Ela será apagada e a anterior volta a ser a atual.')) return;
            return this.run(async () => {
                this.applyState(await this.request(base + '/' + h.id, 'DELETE'));
                this.notice = 'Lista desfeita.';
                this.searchPrices();
            });
        },

        current() { return this.review || this.shown; },
        isLatestShown() { return !!this.shown && !!this.latest && this.shown.id === this.latest.id; },
        statusOf(row) { return STATUSES[order[row.status]]; },
        visibleStatuses() { return this.current() ? STATUSES.filter(s => this.current().counts[s.v] > 0) : []; },

        visibleRows() {
            if (!this.current()) return [];
            const terms = this.search.toLowerCase().split(/\s+/).filter(Boolean);
            return this.current().rows
                .filter(r => (this.filter === 'all' || r.status === this.filter) && terms.every(t => (r.name || '').toLowerCase().includes(t)))
                .sort((a, b) => order[a.status] - order[b.status]);
        },

        looksPartial() {
            if (!this.review || this.isPartial || !this.review.previous_available) return false;
            return this.review.rows.filter(r => !r.in_text && r.status === 'out').length > this.review.previous_available / 2;
        },

        historySummary(h) {
            const parts = STATUSES.filter(s => !['base', 'same', 'still_out'].includes(s.v) && h.counts[s.v] > 0)
                .map(s => s.icon + ' ' + h.counts[s.v] + ' ' + s.label.toLowerCase());
            return [h.counts.available + ' disponíveis', ...parts, h.is_partial ? 'parcial' : '', h.user || ''].filter(Boolean).join(' · ');
        },

        money(value, currency) {
            if (value === null || value === '') return 'Sem preço';
            return Number(value).toLocaleString('pt-BR', { style: 'currency', currency });
        },

        priceChange(row) {
            const prev = Number(row.previous_price), price = Number(row.price);
            if (!['up', 'down', 'restocked'].includes(row.status) || !prev || !price || prev === price) return '';
            const diff = price - prev, sign = diff > 0 ? '+' : '−';
            return 'era ' + this.money(prev, row.currency) + ' (' + sign + this.money(Math.abs(diff), row.currency) + ', '
                + sign + Math.abs(diff / prev * 100).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + '%)';
        },

        formatDate(value, short = false) {
            // Datas sem fuso (agregadas pelo banco) já estão no horário da loja
            const d = new Date(String(value).replace(' ', 'T'));
            return d.toLocaleString('pt-BR', short ? { day: '2-digit', month: '2-digit' } : { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
        },
    };
}
</script>
