<button type="button" wire:click="ouvrir('{{ $n['id'] }}')" class="w-full flex gap-3 px-4 py-3 text-left hover:bg-gray-50 {{ $n['lue'] ? '' : 'bg-blue-50/50' }}">
    <span class="mt-1.5 w-2 h-2 shrink-0 rounded-full {{ $n['lue'] ? 'bg-transparent' : 'bg-blue-600' }}" aria-hidden="true"></span>
    <span class="min-w-0 flex-1">
        <span class="block text-sm {{ $n['lue'] ? 'text-gray-700' : 'font-semibold text-gray-900' }}">{{ $n['titre'] }}@unless($n['lue'])<span class="sr-only"> (non lue)</span>@endunless</span>
        <span class="block text-sm text-gray-600">{{ $n['message'] }}</span>
        <span class="block mt-0.5 text-xs text-gray-500">{{ $n['nature'] }}, {{ $n['date']->locale('fr')->diffForHumans() }}</span>
    </span>
</button>
