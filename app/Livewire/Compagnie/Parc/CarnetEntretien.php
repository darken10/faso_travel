<?php

namespace App\Livewire\Compagnie\Parc;

use App\Enums\NatureDepense;
use App\Enums\StatutCare;
use App\Enums\TypeEntretien;
use App\Exceptions\ParcException;
use App\Models\Compagnie\Care;
use App\Models\Finance\Depense;
use App\Models\Parc\EntretienIntervention;
use App\Models\Parc\EntretienPlan;
use App\Services\Parc\EntretienService;
use App\Traits\AutoriseLesActions;
use App\Traits\ScopedToCompagnie;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/** Carnet d'un car, dans sa fiche : compteur, échéances, passages au garage et frais. */
class CarnetEntretien extends Component
{
    use AutoriseLesActions;
    use ScopedToCompagnie;
    use WithPagination;

    private const VIDE = [
        'type' => 'vidange', 'libelle' => '', 'tous_les_km' => '', 'tous_les_mois' => '', 'dernier_km' => '', 'dernier_at' => '',
        'alerte_km' => '1000', 'alerte_jours' => '15', 'date' => '', 'km' => '', 'montant' => '', 'garage' => '', 'pieces' => '',
        'nature' => 'carburant', 'litres' => '', 'en_service' => true,
    ];

    private const MESSAGES = [
        'required' => 'Ce champ est obligatoire.', 'integer' => 'Indiquez un nombre entier.', 'numeric' => 'Indiquez un nombre.',
        'min' => 'Cette valeur est trop petite.', 'max' => 'Cette valeur est trop grande.', 'before_or_equal' => 'Cette date est dans le futur.', 'date' => 'Cette date n\'est pas valable.',
    ];

    #[Locked]
    public int $careId;

    /** plan, passage, frais ou compteur */
    public string $formulaire = '';

    #[Locked]
    public ?int $planId = null;

    /** @var array<string, mixed> */
    public array $f = self::VIDE;

    public function mount(int $careId): void
    {
        $this->careId = $careId;
    }

    public function ouvrir(string $formulaire, ?int $planId = null): void
    {
        $this->resetErrorBag();
        $care = $this->care();
        $this->f = ['date' => today()->toDateString(), 'dernier_at' => today()->toDateString(), 'km' => (string) $care->km_actuel, 'dernier_km' => (string) $care->km_actuel] + self::VIDE;
        $this->planId = null;

        if ($planId && $plan = $this->plan($planId)) {
            $this->planId = $plan->id;
            $this->f = array_merge($this->f, $formulaire === 'plan' ? [
                'type' => $plan->type->value, 'libelle' => (string) $plan->libelle, 'tous_les_km' => (string) $plan->tous_les_km, 'tous_les_mois' => (string) $plan->tous_les_mois,
                'dernier_km' => (string) $plan->dernier_km, 'dernier_at' => $plan->dernier_at->toDateString(), 'alerte_km' => (string) $plan->alerte_km, 'alerte_jours' => (string) $plan->alerte_jours,
            ] : ['type' => $plan->type->value, 'libelle' => $plan->nom()]);
        } elseif ($formulaire === 'passage') {
            $this->f['type'] = TypeEntretien::Reparation->value;
        }
        $this->formulaire = $formulaire;
    }

    public function fermer(): void
    {
        $this->formulaire = '';
    }

    public function enregistrerPlan(EntretienService $service): void
    {
        $this->autoriser('reseau.entretien.manage');
        $v = $this->valider([
            'type' => ['required', Rule::in(array_column(TypeEntretien::planifiables(), 'value'))], 'libelle' => 'nullable|string|max:120',
            'tous_les_km' => 'nullable|integer|min:100|max:1000000', 'tous_les_mois' => 'nullable|integer|min:1|max:120',
            'dernier_km' => 'nullable|integer|min:0|max:5000000', 'dernier_at' => 'required|date|before_or_equal:today',
            'alerte_km' => 'required|integer|min:0|max:100000', 'alerte_jours' => 'required|integer|min:0|max:365',
        ]);
        $this->agir(fn () => $service->planifier($this->care(), Auth::user(), $v, $this->planId ? $this->plan($this->planId) : null), 'Échéance enregistrée.');
    }

    public function supprimerPlan(int $planId): void
    {
        $this->autoriser('reseau.entretien.manage');
        $this->plan($planId)?->delete();
        $this->dispatch('toast', type: 'success', message: 'Échéance retirée. Les passages au garage restent dans le carnet.');
    }

    public function enregistrerPassage(EntretienService $service): void
    {
        $this->autoriser('reseau.entretien.manage');
        $v = $this->valider([
            'type' => ['required', Rule::enum(TypeEntretien::class)], 'libelle' => 'required|string|max:160', 'date' => 'required|date|before_or_equal:today',
            'km' => 'nullable|integer|min:0|max:5000000', 'montant' => 'nullable|integer|min:0|max:1000000000',
            'garage' => 'nullable|string|max:120', 'pieces' => 'nullable|string|max:500',
        ]);
        $this->agir(fn () => $service->enregistrer($this->care(), Auth::user(), $v, $this->planId ? $this->plan($this->planId) : null, (bool) $this->f['en_service']),
            'Passage au garage enregistré.');
    }

    public function annulerPassage(int $id, EntretienService $service): void
    {
        $this->autoriser('reseau.entretien.manage');
        $passage = EntretienIntervention::ofCompagnie($this->compagnieId())->where('care_id', $this->careId)->findOrFail($id);
        try {
            $service->annuler($passage, Auth::user());
            $this->dispatch('toast', type: 'success', message: 'Passage annulé, avec sa dépense.');
        } catch (ParcException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function enregistrerFrais(EntretienService $service): void
    {
        $this->autoriser('finance.depense.create');
        $v = $this->valider([
            'nature' => ['required', Rule::in(['carburant', 'peage', 'autre'])], 'libelle' => 'nullable|string|max:160', 'montant' => 'required|integer|min:1|max:1000000000',
            'date' => 'required|date|before_or_equal:today', 'km' => 'nullable|integer|min:0|max:5000000', 'litres' => 'nullable|numeric|min:0.1|max:5000',
        ]);
        $nature = NatureDepense::from($v['nature']);
        if ($nature !== NatureDepense::Carburant) {
            $v['litres'] = $v['km'] = null;
        }
        $this->agir(fn () => $service->frais($this->care(), Auth::user(), $nature, $v), 'Dépense enregistrée.');
    }

    public function enregistrerCompteur(EntretienService $service): void
    {
        $this->autoriser('reseau.entretien.manage');
        $v = $this->valider(['km' => 'required|integer|min:0|max:5000000']);
        $this->agir(fn () => $service->releverCompteur($this->care(), $v['km'], corriger: true), 'Compteur mis à jour.');
    }

    public function remettreEnService(EntretienService $service): void
    {
        $this->autoriser('reseau.entretien.manage');
        $service->remettreEnService($this->care());
        $this->dispatch('toast', type: 'success', message: 'Le car peut de nouveau être affecté.');
    }

    public function render(EntretienService $service)
    {
        $user = Auth::user();
        $care = $this->care();

        return view('livewire.compagnie.parc.carnet-entretien', [
            'care' => $care,
            'enPanne' => $care->statut === StatutCare::EnPanne,
            'plans' => $service->echeances($this->compagnieId(), $care->id),
            'passages' => EntretienIntervention::where('care_id', $care->id)->with('user')->orderByDesc('date')->orderByDesc('id')->paginate(10),
            'frais' => Depense::where('care_id', $care->id)->where('date_depense', '>=', today()->startOfYear())
                ->selectRaw('nature, sum(montant) as total')->groupBy('nature')->toBase()->pluck('total', 'nature'),
            'consommation' => $service->consommation($care),
            'peutGerer' => $user->peutOuObserve('reseau.entretien.manage'),
            'peutDepenser' => $user->peutOuObserve('finance.depense.create'),
        ]);
    }

    /** @return array<string, mixed> valeurs saisies, champs vides à null et nombres en nombres */
    private function valider(array $regles): array
    {
        $this->f = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $this->f);
        $cles = array_map(fn (string $c): string => 'f.'.$c, array_keys($regles));
        $valide = $this->validate(array_combine($cles, array_values($regles)), self::MESSAGES)['f'];

        return array_map(fn ($v) => $v === '' ? null : (is_string($v) && ctype_digit($v) ? (int) $v : $v), $valide);
    }

    private function agir(Closure $geste, string $succes): void
    {
        try {
            $geste();
            $this->fermer();
            $this->dispatch('toast', type: 'success', message: $succes);
        } catch (ParcException $e) {
            $this->addError('geste', $e->getMessage());
        }
    }

    private function care(): Care
    {
        return Care::where('compagnie_id', $this->compagnieId())->findOrFail($this->careId);
    }

    private function plan(int $id): ?EntretienPlan
    {
        return EntretienPlan::ofCompagnie($this->compagnieId())->where('care_id', $this->careId)->find($id);
    }
}
