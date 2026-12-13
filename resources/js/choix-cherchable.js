/**
 * Champ de choix avec recherche, posé par <x-form.choix-cherchable> autour d'un <select>.
 *
 * Le <select> reste dans la page, masqué : il garde les options, la valeur et le wire:model.
 * Ce composant ne fait que l'afficher autrement et lui renvoyer le choix.
 */
const LIMITE = 200;

/** « Dédougou » se trouve en tapant « dedougou ». */
const simplifier = (texte) => texte.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

document.addEventListener('livewire:init', () => {
    // Le serveur peut changer une valeur sans événement « change » (champ vidé, trajet qui fixe la gare).
    window.Livewire.hook('commit', ({ succeed }) => succeed(() => setTimeout(() => window.dispatchEvent(new Event('choix-a-relire')))));
});

document.addEventListener('alpine:init', () => {
    window.Alpine.data('choixCherchable', () => ({
        ouvert: false,
        recherche: '',
        libelle: '',
        valeur: '',
        nom: '',
        desactive: false,
        actif: 0,
        options: [],

        get champ() {
            return this.$root.querySelector('select');
        },

        get trouvees() {
            const mots = simplifier(this.recherche).split(/\s+/).filter(Boolean);

            return mots.length
                ? this.options.filter((o) => o.valeur !== '' && mots.every((mot) => o.cle.includes(mot)))
                : this.options;
        },

        get visibles() {
            return this.trouvees.slice(0, LIMITE);
        },

        init() {
            this.champ.tabIndex = -1;
            this.champ.setAttribute('aria-hidden', 'true');
            const etiquette = this.champ.labels?.[0] ?? this.$root.parentElement.querySelector('label');
            this.nom = this.champ.getAttribute('aria-label') ?? etiquette?.textContent.trim() ?? '';

            this.observateur = new MutationObserver(() => this.relire());
            this.observateur.observe(this.$root, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'value'] });
            // wire:model pose la valeur juste après : on lit ensuite.
            setTimeout(() => this.relire());
        },

        destroy() {
            this.observateur?.disconnect();
        },

        relire() {
            if (!this.champ) return;
            const option = this.champ.selectedOptions[0];
            this.libelle = option?.textContent.trim().replace(/\s+/g, ' ') ?? '';
            this.valeur = option?.value ?? '';
            this.desactive = this.champ.disabled;
        },

        ouvrir(debut = '') {
            if (this.ouvert || this.desactive) return;
            this.relire();
            this.options = [...this.champ.options].filter((o) => !o.disabled).map((o) => {
                const libelle = o.textContent.trim().replace(/\s+/g, ' ');

                return { valeur: o.value, libelle, cle: simplifier(libelle) };
            });
            this.recherche = debut;
            this.actif = debut ? 0 : Math.max(0, this.visibles.findIndex((o) => o.valeur === this.valeur));
            this.ouvert = true;
            this.$nextTick(() => {
                // Couche du dessus du navigateur : la liste n'est coupée par aucune fenêtre ni carte.
                this.$refs.panneau.showPopover?.();
                this.placer();
                this.$refs.saisie.focus();
                this.montrerActif();
            });
        },

        fermer(rendreFocus = true) {
            if (!this.ouvert) return;
            if (rendreFocus) this.$refs.bouton.focus();
            this.$refs.panneau.hidePopover?.();
            this.ouvert = false;
        },

        placer() {
            if (!this.ouvert) return;
            const panneau = this.$refs.panneau;
            const cadre = this.$refs.bouton.getBoundingClientRect();
            const largeur = Math.min(Math.max(cadre.width, 260), window.innerWidth - 16);
            const dessous = window.innerHeight - cadre.bottom - 12;
            const enHaut = dessous < 260 && cadre.top > dessous;
            this.$refs.liste.style.maxHeight = `${Math.min(280, (enHaut ? cadre.top - 12 : dessous) - 60)}px`;
            Object.assign(panneau.style, {
                width: `${largeur}px`,
                left: `${Math.max(8, Math.min(cadre.left, window.innerWidth - largeur - 8))}px`,
                top: enHaut ? 'auto' : `${cadre.bottom + 4}px`,
                bottom: enHaut ? `${window.innerHeight - cadre.top + 4}px` : 'auto',
                right: 'auto',
            });
        },

        deplacer(pas) {
            const total = this.visibles.length;
            if (!total) return;
            this.actif = (this.actif + pas + total) % total;
            this.$nextTick(() => this.montrerActif());
        },

        montrerActif() {
            this.$refs.liste.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' });
        },

        choisir(option) {
            if (!option) return;
            this.champ.value = option.valeur;
            this.champ.dispatchEvent(new Event('input', { bubbles: true }));
            this.champ.dispatchEvent(new Event('change', { bubbles: true }));
            this.relire();
            this.fermer();
        },

        /** Taper directement sur le champ fermé lance la recherche. */
        frappe(evenement) {
            if (evenement.key === 'ArrowDown' || evenement.key === 'ArrowUp') {
                evenement.preventDefault();
                this.ouvrir();
            } else if (evenement.key.length === 1 && evenement.key !== ' ' && !evenement.ctrlKey && !evenement.metaKey && !evenement.altKey) {
                evenement.preventDefault();
                this.ouvrir(evenement.key);
            }
        },
    }));
});
