<div class="max-w-3xl">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
            <h1 class="text-xl font-semibold text-gray-800">Notifications</h1>
            <p class="text-sm text-gray-500 mt-0.5">{{ $espace === 'admin' ? 'Les alertes de l\'administration de la plateforme.' : 'Colis, caisse, entretien et incidents de votre compagnie qui vous concernent.' }}</p>
        </div>
        @if($nonLues > 0)<button type="button" wire:click="toutLire" class="px-3 py-2 text-sm font-semibold text-gray-700 bg-white border border-gray-200 rounded-lg hover:bg-gray-50">Tout marquer comme lu</button>@endif
    </div>

    <div class="flex gap-2 mb-4">
        @foreach(['' => 'Toutes', 'non-lues' => 'Non lues ('.$nonLues.')'] as $valeur => $libelle)
            <button type="button" wire:click="filtrer('{{ $valeur }}')" aria-pressed="{{ $filtre === $valeur ? 'true' : 'false' }}" class="px-3 py-1.5 text-sm font-medium rounded-lg border {{ $filtre === $valeur ? 'bg-blue-600 border-blue-600 text-white' : 'bg-white border-gray-200 text-gray-700 hover:bg-gray-50' }}">{{ $libelle }}</button>
        @endforeach
    </div>

    @forelse($parJour as $jour => $notifications)
        <h2 class="text-sm font-semibold text-gray-700 mb-2">{{ $jour }}</h2>
        <ul class="mb-6 bg-white rounded-xl border border-gray-200 shadow-sm divide-y divide-gray-100 overflow-hidden">
            @foreach($notifications as $n)<li wire:key="n-{{ $n['id'] }}">@include('livewire.notifications.ligne')</li>@endforeach
        </ul>
    @empty
        <p class="bg-white rounded-xl border border-gray-200 shadow-sm px-4 py-10 text-center text-sm text-gray-500">{{ $filtre ? 'Vous avez tout lu.' : 'Aucune notification pour le moment.' }}</p>
    @endforelse
    {{ $page->links() }}
</div>
