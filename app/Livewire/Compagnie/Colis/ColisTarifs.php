<?php

namespace App\Livewire\Compagnie\Colis;

use App\Enums\CompagnieSettingKey;
use App\Models\Colis\ColisTarif;
use App\Services\Audit\AuditLogger;
use App\Services\Colis\ColisTarifService;
use App\Services\Compagnie\CompagnieSettingService;
use App\Traits\AutoriseLesActions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.compagnie-panel')]
class ColisTarifs extends Component
{
    use AutoriseLesActions;

    public ?int $edite = null;

    public string $nom = '';

    public string $prix = '';

    public bool $pourcentage_applicable = true;

    public string $seuil = '0';

    public string $pourcentage = '10';

    public bool $prixLibre = false;

    public function mount(ColisTarifService $tarifs): void
    {
        $compagnieId = (int) Auth::user()->compagnie_id;
        $regle = $tarifs->regle($compagnieId);
        $this->seuil = (string) $regle['seuil'];
        $this->pourcentage = (string) $regle['pourcentage'];
        $this->prixLibre = $tarifs->prixLibre($compagnieId);
    }

    public function enregistrer(AuditLogger $journal): void
    {
        $this->autoriser('colis.tarif.manage');
        $compagnieId = (int) Auth::user()->compagnie_id;
        $this->nom = trim($this->nom);
        $donnees = $this->validate([
            'nom' => ['required', 'string', 'max:80', Rule::unique('colis_tarifs', 'nom')->where('compagnie_id', $compagnieId)->ignore($this->edite)],
            'prix' => 'required|integer|min:1|max:10000000',
            'pourcentage_applicable' => 'boolean',
        ], ['required' => 'Ce champ est obligatoire.', 'unique' => 'Cette catégorie existe déjà.', 'integer' => 'Indiquez un montant entier.', 'min' => 'Indiquez un montant.']);

        $tarif = $this->edite ? $this->trouver($this->edite) : new ColisTarif(['compagnie_id' => $compagnieId]);
        $avant = $tarif->exists ? $tarif->only(array_keys($donnees)) : [];
        $tarif->fill($donnees)->save();
        $journal->log('colis.tarif.save', $tarif, $avant, $donnees);

        $this->annulerEdition();
        $this->dispatch('toast', type: 'success', message: 'Tarif enregistré.');
    }

    public function modifier(int $id): void
    {
        $tarif = $this->trouver($id);
        $this->resetValidation();
        $this->edite = $tarif->id;
        $this->nom = $tarif->nom;
        $this->prix = (string) $tarif->prix;
        $this->pourcentage_applicable = $tarif->pourcentage_applicable;
    }

    public function annulerEdition(): void
    {
        $this->reset(['edite', 'nom', 'prix', 'pourcentage_applicable']);
        $this->resetValidation();
    }

    public function basculer(AuditLogger $journal, int $id): void
    {
        $this->autoriser('colis.tarif.manage');
        $tarif = $this->trouver($id);
        $tarif->update(['actif' => ! $tarif->actif]);
        $journal->log('colis.tarif.save', $tarif, ['actif' => ! $tarif->actif], ['nom' => $tarif->nom, 'actif' => $tarif->actif]);
    }

    public function enregistrerRegle(CompagnieSettingService $reglages, AuditLogger $journal): void
    {
        $this->autoriser('colis.tarif.manage');
        $this->validate(['seuil' => 'required|integer|min:0|max:100000000', 'pourcentage' => 'required|numeric|min:0.1|max:100'],
            ['required' => 'Ce champ est obligatoire.', 'min' => 'Cette valeur est trop petite.', 'max' => 'Cette valeur est trop grande.']);

        $compagnieId = (int) Auth::user()->compagnie_id;
        $avant = app(ColisTarifService::class)->regle($compagnieId);
        $reglages->set($compagnieId, CompagnieSettingKey::COLIS_SEUIL_VALEUR, (int) $this->seuil);
        $reglages->set($compagnieId, CompagnieSettingKey::COLIS_POURCENTAGE_VALEUR, (float) $this->pourcentage);
        $reglages->set($compagnieId, CompagnieSettingKey::COLIS_PRIX_LIBRE, $this->prixLibre);
        $journal->log('colis.tarif.save', Auth::user()->compagnie, $avant, ['seuil' => (int) $this->seuil, 'pourcentage' => (float) $this->pourcentage, 'prix_libre' => $this->prixLibre]);
        $this->dispatch('toast', type: 'success', message: 'Règle enregistrée.');
    }

    private function trouver(int $id): ColisTarif
    {
        return ColisTarif::ofCompagnie((int) Auth::user()->compagnie_id)->findOrFail($id);
    }

    public function render()
    {
        return view('livewire.compagnie.colis.colis-tarifs', [
            'tarifs' => ColisTarif::ofCompagnie((int) Auth::user()->compagnie_id)->orderByDesc('actif')->orderBy('nom')->get(),
        ]);
    }
}
