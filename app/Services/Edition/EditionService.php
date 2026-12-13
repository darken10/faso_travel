<?php

namespace App\Services\Edition;

use App\Editions\ModeleEdition;
use App\Enums\CompagnieSettingKey;
use App\Enums\TypeEdition;
use App\Exceptions\EditionException;
use App\Helper\Telephone;
use App\Mail\EditionMail;
use App\Models\Compagnie\Compagnie;
use App\Models\Edition\Edition;
use App\Models\Edition\Exemplaire;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Compagnie\CompagnieSettingService;
use App\Services\Messagerie\NexoraClient;
use App\Services\Messagerie\NexoraException;
use App\Services\Report\ReportService;
use App\Services\Ticket\QrCodeService;
use App\Support\Espaces;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Canvas;
use Dompdf\FontMetrics;
use Dompdf\Frame;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Édite les documents : mise en page commune, original et duplicatas, QR code
 * d'authenticité, envoi, et trace de chaque geste dans la piste d'audit.
 */
class EditionService
{
    public const CANAUX = ['email' => 'Courriel', 'whatsapp' => 'WhatsApp'];

    public function __construct(
        private readonly AuditLogger $journal,
        private readonly QrCodeService $qr,
        private readonly ReportService $rapports,
        private readonly CompagnieSettingService $reglages,
        private readonly NexoraClient $nexora,
    ) {}

    /** @param array<string, mixed> $parametres */
    public function modele(TypeEdition $type, array $parametres, Compagnie $compagnie): ModeleEdition
    {
        return $type->modele()::depuis($parametres, $compagnie);
    }

    /** Retrouve le document de ce contenu, ou l'enregistre à sa première ouverture. */
    public function enregistrer(ModeleEdition $modele): Edition
    {
        $edition = Edition::firstOrCreate(
            ['compagnie_id' => $modele->compagnie()->id, 'cle' => $modele->cle()],
            [
                'type' => $modele->type(),
                'reference' => $modele->reference() ?? '',
                'titre' => $modele->titre(),
                'parametres' => $modele->parametres(),
                'jeton' => Str::random(24),
            ],
        );

        if ($edition->reference === '') {
            $edition->update(['reference' => sprintf('%s-%s-%05d', $modele->prefixe(), $edition->created_at->format('Ymd'), $edition->id)]);
        }

        return $edition;
    }

    /** Contenu actuel du document, ou null si ses chiffres ont changé depuis. */
    public function contenu(Edition $edition): ?ModeleEdition
    {
        $modele = $this->modele($edition->type, $edition->parametres, $edition->compagnie);

        return $modele->cle() === $edition->cle ? $modele : null;
    }

    /** PDF affiché dans l'application. Marqué comme tel : il ne remplace pas une impression. */
    public function consulter(Edition $edition, ModeleEdition $modele): string
    {
        $this->tracer('document.view', $edition);

        return $this->pdf($edition, $modele, 'Consultation', $edition->jeton);
    }

    /** Rang de la prochaine impression : 0 pour l'original, null s'il n'en reste plus. */
    public function prochainRang(Edition $edition): ?int
    {
        $dernier = $edition->impressions()->max('rang');
        $rang = $dernier === null ? 0 : $dernier + 1;

        return $rang > Exemplaire::DUPLICATAS_MAX ? null : $rang;
    }

    /** Enregistre une impression : original, puis trois duplicatas dont le dernier se justifie. */
    public function imprimer(Edition $edition, ModeleEdition $modele, User $auteur, ?string $motif = null): Exemplaire
    {
        $motif = trim((string) $motif);

        $exemplaire = DB::transaction(function () use ($edition, $modele, $auteur, $motif): Exemplaire {
            Edition::whereKey($edition->id)->lockForUpdate()->first();
            $rang = $this->prochainRang($edition);

            if ($rang === null) {
                throw new EditionException('L\'original et les '.Exemplaire::DUPLICATAS_MAX.' duplicatas de ce document sont déjà imprimés.');
            }

            if ($rang === Exemplaire::DUPLICATAS_MAX && mb_strlen($motif) < 5) {
                throw new EditionException('Le dernier duplicata exige un motif.');
            }

            return $edition->exemplaires()->create([
                'canal' => 'impression',
                'rang' => $rang,
                'jeton' => Str::random(24),
                'resume' => $modele->resume(),
                'motif' => $motif ?: null,
                'user_id' => $auteur->id,
            ]);
        });

        $this->tracer('document.print', $edition, ['exemplaire' => $exemplaire->mention()], $exemplaire->motif);

        return $exemplaire;
    }

    public function pdfExemplaire(Exemplaire $exemplaire, ModeleEdition $modele): string
    {
        return $this->pdf($exemplaire->edition, $modele, $exemplaire->mention(), $exemplaire->jeton, $exemplaire->user?->name);
    }

    /**
     * Transmet le document : en pièce jointe par courriel, par lien vers l'application sur
     * WhatsApp. Le lien demande la connexion : un message transféré n'ouvre rien à un tiers.
     */
    public function envoyer(Edition $edition, ModeleEdition $modele, User $destinataire, string $canal, ?User $auteur = null): Exemplaire
    {
        $adresse = $canal === 'whatsapp'
            ? Telephone::normaliser($destinataire->numero)
            : ($destinataire->email ?: null);

        if ($adresse === null) {
            throw new EditionException($destinataire->name.' n\'a pas '.($canal === 'whatsapp' ? 'de numéro de téléphone.' : 'd\'adresse de courriel.'));
        }

        $exemplaire = $edition->exemplaires()->create([
            'canal' => $canal,
            'jeton' => Str::random(24),
            'resume' => $modele->resume(),
            'destinataire' => $adresse,
            'destinataire_id' => $destinataire->id,
            'user_id' => $auteur?->id,
        ]);
        $lien = Espaces::url('compagnie', 'editions/'.$edition->id);

        try {
            if ($canal === 'whatsapp') {
                $this->envoyerWhatsApp($exemplaire, $modele, $destinataire, $lien, $auteur);
            } else {
                Mail::to($adresse)->send(new EditionMail(
                    $edition, $modele->compagnie(), $modele->resume(), $this->pdfExemplaire($exemplaire, $modele), $lien, $destinataire->name, $auteur?->name,
                ));
            }
        } catch (Throwable $e) {
            $exemplaire->delete();
            Log::warning("[document {$edition->reference}] envoi {$canal} : {$e->getMessage()}");

            throw new EditionException($e instanceof NexoraException ? $e->getMessage() : 'L\'envoi a échoué. Réessayez dans un instant.', previous: $e);
        }

        $this->tracer('document.send', $edition, ['canal' => self::CANAUX[$canal], 'destinataire' => $destinataire->name]);

        return $exemplaire;
    }

    /** Copie jointe aux rapports envoyés automatiquement, enregistrée comme les autres envois. */
    public function copieAutomatique(ModeleEdition $modele, string $destinataires): string
    {
        $edition = $this->enregistrer($modele);
        $exemplaire = $edition->exemplaires()->create([
            'canal' => 'email',
            'jeton' => Str::random(24),
            'resume' => $modele->resume(),
            'destinataire' => mb_substr($destinataires, 0, 190),
        ]);
        $this->tracer('document.send', $edition, ['canal' => self::CANAUX['email'], 'destinataire' => $destinataires]);

        return $this->pdfExemplaire($exemplaire, $modele);
    }

    public function whatsAppDisponible(): bool
    {
        return $this->nexora->configure();
    }

    /**
     * Ce que l'on peut affirmer d'un papier à partir de son QR code.
     *
     * @return array{edition: Edition, exemplaire: ?Exemplaire, resume: array<string, string>, remplace: bool}|null
     */
    public function verifier(string $jeton): ?array
    {
        $exemplaire = Exemplaire::with('edition.compagnie')->where('jeton', $jeton)->first();
        $edition = $exemplaire?->edition ?? Edition::with('compagnie')->where('jeton', $jeton)->first();

        if ($edition === null) {
            return null;
        }

        try {
            $actuel = $this->contenu($edition);
        } catch (Throwable) {
            $actuel = null; // L'enregistrement d'origine n'existe plus ; l'exemplaire, lui, a bien été édité.
        }

        $this->tracer('document.verify', $edition, $exemplaire ? ['exemplaire' => $exemplaire->mention()] : []);

        return [
            'edition' => $edition,
            'exemplaire' => $exemplaire,
            'resume' => $exemplaire?->resume ?? $actuel?->resume() ?? [],
            'remplace' => $actuel === null,
        ];
    }

    private function envoyerWhatsApp(Exemplaire $exemplaire, ModeleEdition $modele, User $destinataire, string $lien, ?User $auteur): void
    {
        $edition = $exemplaire->edition;
        $codeModele = config('services.nexora.modeles.document_transmis');

        $this->nexora->envoyer(
            'WHATSAPP',
            $exemplaire->destinataire,
            "{$modele->compagnie()->name} : {$edition->titre} {$edition->reference}"
                .($auteur ? ", envoyé par {$auteur->name}" : '').". Ouvrir le document : {$lien}",
            'edition-exemplaire-'.$exemplaire->id,
            $codeModele,
            $codeModele ? [
                'nom' => (string) $destinataire->name,
                'compagnie' => (string) $modele->compagnie()->name,
                'document' => $edition->titre,
                'reference' => $edition->reference,
                'lien' => $lien,
            ] : [],
        );
    }

    private function pdf(Edition $edition, ModeleEdition $modele, string $mention, string $jeton, ?string $auteur = null): string
    {
        $compagnie = $modele->compagnie();
        $couleur = (string) $this->reglages->get($compagnie->id, CompagnieSettingKey::COULEUR_PRIMAIRE);

        $pdf = Pdf::loadView($modele->vue(), $modele->donnees() + [
            'entete' => [
                'compagnie' => $compagnie,
                'logo' => $this->rapports->logoDataUri($compagnie),
                'adresse' => $this->reglages->get($compagnie->id, CompagnieSettingKey::ADRESSE_SIEGE),
                'telephone' => $this->reglages->get($compagnie->id, CompagnieSettingKey::CONTACT_TELEPHONE),
                'email' => $this->reglages->get($compagnie->id, CompagnieSettingKey::CONTACT_EMAIL),
                'couleur' => preg_match('/^#[0-9a-f]{6}$/i', $couleur) ? $couleur : '#1d4ed8',
                'titre' => $modele->titre(),
                'reference' => $edition->reference,
                'mention' => $mention,
                'auteur' => $auteur ?? auth()->user()?->name,
                'qr' => $this->qr->dataUri($this->adresseVerification($jeton)),
            ],
        ])->setPaper('a4', $modele->orientation());

        // Le titre d'une liste est répété en haut de chaque page : à partir de la deuxième, c'est une suite.
        $titresVus = [];
        $pdf->getDomPDF()->setCallbacks([['event' => 'end_frame', 'f' => function (Frame $cadre, Canvas $canevas, FontMetrics $polices) use (&$titresVus): void {
            $noeud = $cadre->get_node();
            if (! $noeud instanceof \DOMElement || $noeud->getAttribute('class') !== 'rappel') {
                return;
            }
            $titre = $noeud->textContent;
            if (isset($titresVus[$titre])) {
                $boite = $cadre->get_border_box();
                $canevas->text($boite['x'] + $boite['w'] - 24, $boite['y'], 'Suite', $polices->getFont('Helvetica'), 9, [0.39, 0.45, 0.55]);
            }
            $titresVus[$titre] = true;
        }]]);

        // Le nombre total de pages n'est connu qu'une fois le document composé.
        $pdf->render();
        $canevas = $pdf->getDomPDF()->getCanvas();
        $police = $pdf->getDomPDF()->getFontMetrics()->getFont('Helvetica');
        $canevas->page_text($canevas->get_width() - 92, $canevas->get_height() - 32, 'Page {PAGE_NUM} sur {PAGE_COUNT}', $police, 7.5, [0.35, 0.4, 0.47]);

        return $pdf->output();
    }

    public function adresseVerification(string $jeton): string
    {
        return Espaces::url('app', 'verifier/'.$jeton);
    }

    /** @param array<string, string> $details */
    private function tracer(string $action, Edition $edition, array $details = [], ?string $motif = null): void
    {
        $this->journal->log($action, $edition, [], ['document' => $edition->titre, 'reference' => $edition->reference] + $details, $motif);
    }
}
