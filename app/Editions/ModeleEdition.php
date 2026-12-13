<?php

namespace App\Editions;

use App\Enums\TypeEdition;
use App\Models\Compagnie\Compagnie;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Contenu d'un document : d'où viennent ses chiffres, qui peut le lire, à qui il s'envoie.
 *
 * La numérotation des exemplaires, le QR code et l'audit sont l'affaire d'EditionService.
 */
abstract class ModeleEdition
{
    /**
     * Retrouve le document dans la compagnie donnée, et seulement dans celle-là :
     * les paramètres viennent du navigateur.
     *
     * @param  array<string, mixed>  $parametres
     */
    abstract public static function depuis(array $parametres, Compagnie $compagnie): static;

    abstract public function type(): TypeEdition;

    abstract public function compagnie(): Compagnie;

    /** @return array<string, int|string> De quoi repasser par `depuis()`. */
    abstract public function parametres(): array;

    /** Ce qui, en changeant, fait un document différent et non un duplicata. */
    abstract protected function empreinte(): string;

    abstract public function titre(): string;

    /** @return array<string, string> Chiffres vérifiables en scannant le QR code. */
    abstract public function resume(): array;

    /** @return array<string, mixed> */
    abstract public function donnees(): array;

    abstract public function vue(): string;

    abstract public function permissionVoir(): string;

    public function permissionImprimer(): string
    {
        return $this->permissionVoir();
    }

    /** Enregistrement sur lequel porte la permission. */
    public function sujet(): ?Model
    {
        return null;
    }

    /** Numéro propre au document, s'il en a un. */
    public function reference(): ?string
    {
        return null;
    }

    public function prefixe(): string
    {
        return 'DOC';
    }

    public function orientation(): string
    {
        return 'portrait';
    }

    final public function cle(): string
    {
        return $this->type()->value.':'.$this->empreinte();
    }

    /** Empreinte des documents sans numéro : ils changent dès que leurs chiffres changent. */
    protected function empreinteDesChiffres(): string
    {
        return sha1(json_encode([$this->parametres(), $this->resume()], JSON_THROW_ON_ERROR));
    }

    /**
     * Permission qui désigne le destinataire naturel, celui à qui revient l'étape suivante.
     */
    public function permissionDestinataire(): ?string
    {
        return null;
    }

    /**
     * Comptes de la compagnie à qui le document peut être envoyé, le plus indiqué d'abord.
     * Personne d'autre : un document financier ne part pas vers une adresse saisie à la main.
     *
     * @return Collection<int, User>
     */
    public function destinataires(): Collection
    {
        $naturel = $this->permissionDestinataire();

        return User::where('compagnie_id', $this->compagnie()->id)->with('roles')->orderBy('name')->get()
            ->filter(fn (User $u): bool => ! $u->estSuspendu() && $u->hasPermission($this->permissionVoir(), $this->sujet()))
            ->sortByDesc(fn (User $u): int => match (true) {
                $naturel === null => 0,
                default => (int) ($u->hasPermission($naturel, $this->sujet()) && ! $u->isRoot()),
            })
            ->values();
    }
}
