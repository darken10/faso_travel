<div x-data
     x-on:edition-prete.window="
        const cadre = document.createElement('iframe');
        cadre.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0';
        cadre.onload = () => setTimeout(() => {
            try { cadre.contentWindow.focus(); cadre.contentWindow.print(); }
            catch (e) { window.open(cadre.src, '_blank'); }
        }, 300);
        cadre.src = $event.detail.url;
        document.body.appendChild(cadre);
     ">
    @if($fenetre !== '')
        <div class="fixed inset-0 z-50 flex items-start justify-center p-4 overflow-y-auto" x-on:keydown.escape.window="$wire.fermer()">
            <div class="absolute inset-0 bg-gray-900/60" wire:click="fermer"></div>
            <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg my-10" role="dialog" aria-modal="true" aria-labelledby="edition-fenetre-titre">
                <div class="px-6 py-4 border-b border-gray-100">
                    <h2 id="edition-fenetre-titre" class="text-base font-semibold text-gray-800">{{ $fenetre === 'motif' ? 'Imprimer le dernier duplicata' : 'Envoyer le document' }}</h2>
                    <p class="text-sm text-gray-500 mt-0.5">{{ $titre }}</p>
                </div>

                @if($fenetre === 'motif')
                    <form wire:submit="imprimer" class="px-6 py-5 space-y-4">
                        <div>
                            <label for="edition-motif" class="block text-sm font-medium text-gray-700 mb-1">Motif de la réimpression</label>
                            <textarea id="edition-motif" wire:model="motif" rows="3" maxlength="500" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400 resize-none" placeholder="Ex. les deux premiers duplicatas ont été égarés"></textarea>
                            <p class="text-xs text-gray-500 mt-1">C'est le troisième et dernier duplicata. Le motif est conservé dans le journal d'audit.</p>
                            @error('motif') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div class="flex gap-3">
                            <button type="button" wire:click="fermer" class="flex-1 px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg">Annuler</button>
                            <button type="submit" wire:loading.attr="disabled" class="flex-1 px-4 py-2 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg disabled:opacity-60">Imprimer</button>
                        </div>
                    </form>
                @else
                    <form wire:submit="envoyer" class="px-6 py-5 space-y-4">
                        <fieldset>
                            <legend class="block text-sm font-medium text-gray-700 mb-1">Envoyer par</legend>
                            <div class="grid grid-cols-2 gap-2">
                                @foreach(\App\Services\Edition\EditionService::CANAUX as $cle => $libelle)
                                    @php $inactif = $cle === 'whatsapp' && ! $whatsApp; @endphp
                                    <label class="flex items-center gap-2 px-3 py-2 border rounded-lg text-sm {{ $inactif ? 'border-gray-200 text-gray-400' : 'border-gray-300 cursor-pointer has-[:checked]:border-blue-600 has-[:checked]:bg-blue-50' }}">
                                        <input type="radio" wire:model="canal" value="{{ $cle }}" @disabled($inactif) class="text-blue-600"> {{ $libelle }}
                                    </label>
                                @endforeach
                            </div>
                            @unless($whatsApp)<p class="text-xs text-gray-500 mt-1">WhatsApp sera proposé quand la messagerie Nexora sera configurée.</p>@endunless
                        </fieldset>
                        <div>
                            <label for="edition-destinataire" class="block text-sm font-medium text-gray-700 mb-1">Destinataire</label>
                            <x-form.choix-cherchable>
                                <select id="edition-destinataire" wire:model="destinataireId" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                                    @forelse($destinataires as $d)
                                        <option value="{{ $d->id }}">{{ $d->name }}{{ $d->roles->isNotEmpty() ? ', '.($d->roles->first()->label ?? $d->roles->first()->name) : '' }}</option>
                                    @empty
                                        <option value="">Personne n'a accès à ce document</option>
                                    @endforelse
                                </select>
                            </x-form.choix-cherchable>
                            <p class="text-xs text-gray-500 mt-1">Seules les personnes autorisées à lire ce document sont proposées.</p>
                            @error('destinataireId') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
                            @error('envoi') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div class="flex gap-3">
                            <button type="button" wire:click="fermer" class="flex-1 px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg">Annuler</button>
                            <button type="submit" wire:loading.attr="disabled" wire:target="envoyer" class="flex-1 px-4 py-2 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg disabled:opacity-60">
                                <span wire:loading.remove wire:target="envoyer">Envoyer</span><span wire:loading wire:target="envoyer">Envoi…</span>
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    @endif
</div>
