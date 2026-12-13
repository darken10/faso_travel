<div>
    <div class="flex flex-wrap items-center gap-3 mb-5">
        <button type="button" x-data x-on:click="history.length > 1 ? history.back() : window.location.assign(@js(route('panel.compagnie.dashboard')))" aria-label="Retour" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-gray-200 bg-white text-gray-600 hover:bg-gray-50">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        </button>
        <div>
            <h1 class="text-xl font-semibold text-gray-800">{{ $edition->titre }}</h1>
            <p class="text-sm text-gray-500">N° {{ $edition->reference }}</p>
        </div>
        <x-edition.actions class="ml-auto" :type="$edition->type->value" :parametres="$edition->parametres" :voir="false" />
    </div>

    <div class="grid lg:grid-cols-[minmax(0,1fr)_340px] gap-5 items-start">
        <x-edition.lecteur :edition="$edition" />
        <div class="space-y-5">
            <section class="bg-white rounded-xl border border-gray-200 shadow-sm">
                <h2 class="px-4 py-3 text-sm font-semibold text-gray-800 border-b border-gray-100">En bref</h2>
                <dl class="px-4 py-2 text-sm divide-y divide-gray-100">
                    @foreach($resume as $libelle => $valeur)
                        <div class="flex justify-between gap-3 py-2"><dt class="text-gray-500">{{ $libelle }}</dt><dd class="font-medium text-gray-800 text-right">{{ $valeur }}</dd></div>
                    @endforeach
                </dl>
            </section>
            <x-edition.exemplaires :edition="$edition" />
            <x-edition.historique :traces="$traces" />
        </div>
    </div>
</div>
