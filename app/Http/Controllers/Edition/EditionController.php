<?php

namespace App\Http\Controllers\Edition;

use App\Editions\ModeleEdition;
use App\Enums\TypeEdition;
use App\Http\Controllers\Controller;
use App\Models\Edition\Edition;
use App\Models\Edition\Exemplaire;
use App\Rbac\ControleAcces;
use App\Services\Edition\EditionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class EditionController extends Controller
{
    public function __construct(private readonly EditionService $editions, private readonly ControleAcces $acces) {}

    /** Point d'entrée des boutons « Voir » : mène à la page du document, créé s'il le faut. */
    public function ouvrir(Request $request, TypeEdition $type): RedirectResponse
    {
        $modele = $this->editions->modele($type, $request->query(), $request->user()->compagnie);
        $this->autoriser($request, $modele, $modele->permissionVoir());

        return match ($type) {
            TypeEdition::Bordereau => to_route('panel.compagnie.bordereaux-versement.show', $modele->sujet()),
            TypeEdition::Recapitulatif => to_route('panel.compagnie.bordereaux-recap.show', $modele->sujet()),
            default => to_route('panel.compagnie.editions.show', $this->editions->enregistrer($modele)),
        };
    }

    public function apercu(Request $request, Edition $edition): Response
    {
        $modele = $this->contenu($request, $edition);
        $this->autoriser($request, $modele, $modele->permissionVoir());

        return $this->pdf($this->editions->consulter($edition, $modele), $edition);
    }

    /** Exemplaire à imprimer : lien signé de courte durée, pour celui qui a demandé l'impression. */
    public function exemplaire(Request $request, Exemplaire $exemplaire): Response
    {
        abort_unless($exemplaire->rang !== null && (int) $exemplaire->user_id === (int) $request->user()->id, 403);
        $modele = $this->contenu($request, $exemplaire->edition);
        $this->autoriser($request, $modele, $modele->permissionImprimer());

        return $this->pdf($this->editions->pdfExemplaire($exemplaire, $modele), $exemplaire->edition);
    }

    private function contenu(Request $request, Edition $edition): ModeleEdition
    {
        abort_unless((int) $edition->compagnie_id === (int) $request->user()->compagnie_id, 404);

        return $this->editions->contenu($edition) ?? abort(410, 'Les chiffres de ce document ont changé. Ouvrez sa version actuelle.');
    }

    private function autoriser(Request $request, ModeleEdition $modele, string $permission): void
    {
        abort_unless($this->acces->autorise($request->user(), $permission, $modele->sujet(), ['origine' => self::class]), 403);
    }

    private function pdf(string $contenu, Edition $edition): Response
    {
        return response($contenu, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$edition->reference.'.pdf"',
            // Sans mise en cache : chaque ouverture doit passer par ici pour être tracée.
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
