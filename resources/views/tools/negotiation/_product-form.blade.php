<div class="flex flex-wrap gap-3">
    <div class="flex-[3_1_240px] min-w-0">
        <label for="productDescription" class="block text-[13px] text-dg-300 mb-1.5">Descrição</label>
        <input type="text" id="productDescription" x-model="product.description"
               placeholder="Ex: iPhone 16 Pro Max 256GB"
               class="w-full h-12 px-3.5 bg-surface border border-border-strong rounded-[10px] text-base text-dg-100 outline-none focus:border-dg-300 focus:ring-1 focus:ring-dg-300 transition-colors">
    </div>
    @if(auth()->user()->canViewFinancials())
    <div class="flex-[1_1_130px] min-w-0">
        <label for="productCost" class="block text-[13px] text-dg-300 mb-1.5">Custo (R$)</label>
        <input type="text" inputmode="decimal" id="productCost"
               :value="productCost > 0 ? fmt(productCost) : ''"
               @change="productCost = parseNum($event.target.value)"
               placeholder="Automático"
               class="w-full h-12 px-3.5 bg-surface border rounded-[10px] text-right outline-none focus:border-dg-300 focus:ring-1 focus:ring-dg-300 transition-colors border-border-strong text-base font-semibold text-dg-100">
    </div>
    @endif
    <div class="flex-[1_1_130px] min-w-0">
        <label for="productPrice" class="block text-[13px] text-dg-300 mb-1.5">Preço de venda (R$)</label>
        <input type="text" inputmode="decimal" id="productPrice" x-model="product.priceInput"
               placeholder="0,00"
               class="w-full h-12 px-3.5 bg-surface border rounded-[10px] text-right outline-none focus:border-dg-300 focus:ring-1 focus:ring-dg-300 transition-colors border-border-strong text-lg font-bold text-white">
    </div>
</div>
