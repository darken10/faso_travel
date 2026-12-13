<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Espace Compagnie') — {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:300,400,500,600,700&display=swap" rel="stylesheet"/>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
    @stack('styles')
</head>
<body class="font-sans antialiased bg-gray-50 text-gray-800"
      x-data="{
          sidebarOpen: window.innerWidth >= 1024,
          mobileSidebarOpen: false,
          init() {
              this.$watch('mobileSidebarOpen', v => { document.body.style.overflow = v ? 'hidden' : '' });
          }
      }">

{{-- Mobile overlay --}}
<div x-show="mobileSidebarOpen"
     x-transition:enter="transition-opacity ease-linear duration-200"
     x-transition:enter-start="opacity-0"
     x-transition:enter-end="opacity-100"
     x-transition:leave="transition-opacity ease-linear duration-200"
     x-transition:leave-start="opacity-100"
     x-transition:leave-end="opacity-0"
     @click="mobileSidebarOpen = false"
     class="fixed inset-0 bg-black/60 z-30 lg:hidden"
     x-cloak></div>

<div class="flex h-screen overflow-hidden">

    {{-- ═══ Sidebar ═══ --}}
    <aside
        :class="[
            'fixed lg:relative inset-y-0 left-0 z-40 bg-gray-900 flex flex-col transition-all duration-300 ease-in-out',
            mobileSidebarOpen ? 'translate-x-0 w-64' : '-translate-x-full lg:translate-x-0',
            sidebarOpen ? 'lg:w-64' : 'lg:w-16'
        ]"
        class="fixed lg:relative inset-y-0 left-0 z-40 bg-gray-900 flex flex-col">

        {{-- Logo + toggle --}}
        <div class="h-16 flex items-center gap-3 px-3 border-b border-gray-800 flex-shrink-0">
            <button @click="sidebarOpen = !sidebarOpen"
                    class="w-10 h-10 rounded-lg bg-blue-600 hover:bg-blue-700 flex items-center justify-center flex-shrink-0 transition-colors lg:flex hidden">
                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/>
                </svg>
            </button>
            <div class="w-10 h-10 rounded-lg bg-blue-600 flex items-center justify-center flex-shrink-0 lg:hidden">
                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/>
                </svg>
            </div>
            <div x-show="sidebarOpen || mobileSidebarOpen" x-cloak class="overflow-hidden whitespace-nowrap min-w-0">
                <p class="text-white font-semibold text-sm leading-tight truncate">{{ auth()->user()->compagnie?->name ?? config('app.name') }}</p>
                <p class="text-blue-400 text-xs">Espace Compagnie</p>
            </div>
        </div>

        {{-- Navigation --}}
        <nav class="flex-1 overflow-y-auto py-4 space-y-0.5 px-2">

            @php
            // Compteur des conflits à traiter, affiché seulement à ceux qui peuvent les instruire.
            $conflitsOuverts = auth()->user()->peutOuObserve('embarquement.conflit.view')
                ? \App\Models\Ticket\TicketValidation::openConflicts()->ofAgentsOfCompagnie((int) auth()->user()->compagnie_id)->count()
                : 0;
            // Conversations de clients en attente de réponse (compteur du menu).
            $messagesNonLus = app(\App\Services\Messages\CompagnieMessagerieService::class)
                ->unreadCount((int) auth()->user()->compagnie_id);
            // Colis qui attendent un geste dans mes gares (compteurs du menu).
            $colisMenu = app(\App\Services\Colis\ColisMenuService::class)->compteurs(auth()->user());
            $u = auth()->user();
            $incidentsOuverts = $u->hasPermission('voyage.incident.view') ? \App\Models\Parc\IncidentVoyage::visiblesPar($u)->ouverts()->count() : 0;
            $estChauffeur = $u->hasPermission('voyage.affectation.view') && ! $u->isRoot();
            $compagnieNav = [
                ...($estChauffeur ? [['route' => 'panel.compagnie.mes-departs', 'can_rbac' => 'voyage.affectation.view', 'label' => 'Mes départs', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z']] : []),
                ['route' => 'panel.compagnie.dashboard', 'can_rbac' => 'compagnie.dashboard.view', 'label' => 'Tableau de bord', 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
                ['section' => 'Voyage'],
                ['route' => 'panel.compagnie.trajets', 'can_rbac' => 'voyage.trajet.view', 'label' => 'Trajets', 'icon' => 'M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7'],
                ['route' => 'panel.compagnie.voyages', 'can_rbac' => 'voyage.voyage.view', 'label' => 'Voyages', 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
                ['route' => 'panel.compagnie.classes', 'can_rbac' => 'voyage.classe.manage', 'label' => 'Classes', 'icon' => 'M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z'],
                ['route' => 'panel.compagnie.instances', 'can_rbac' => 'voyage.instance.view', 'label' => 'Instances', 'icon' => 'M4 6h16M4 10h16M4 14h16M4 18h16'],
                ['route' => 'panel.compagnie.previsions', 'can_rbac' => 'voyage.instance.view', 'label' => 'Prévisions', 'icon' => 'M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z'],
                ['route' => 'panel.compagnie.incidents', 'can_rbac' => 'voyage.incident.view', 'label' => 'Incidents en route', 'badge' => $incidentsOuverts, 'icon' => 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z'],
                ['section' => 'Guichet'],
                ['route' => 'panel.compagnie.messages', 'can_rbac' => 'crm.conversation.view', 'label' => 'Messages', 'badge' => $messagesNonLus, 'icon' => 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z'],
                ['route' => 'panel.compagnie.vente-ticket', 'can_rbac' => 'guichet.ticket.sell', 'label' => 'Vente de ticket', 'icon' => 'M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z'],
                ['route' => 'panel.compagnie.tickets', 'can_rbac' => 'guichet.ticket.view.gare', 'label' => 'Tickets', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2'],
                ['route' => 'panel.compagnie.conflits', 'can' => 'manage-boarding-conflicts', 'can_rbac' => 'embarquement.conflit.view', 'label' => 'Conflits', 'badge' => $conflitsOuverts, 'icon' => 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z'],
                ['section' => 'Colis et bagages'],
                ['route' => 'panel.compagnie.colis.enregistrer', 'can_rbac' => 'colis.envoi.register', 'label' => 'Enregistrer un colis', 'icon' => 'M12 4v16m8-8H4'],
                ['route' => 'panel.compagnie.colis', 'can_rbac' => 'colis.envoi.view', 'label' => 'Tous les colis', 'icon' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
                ['route' => 'panel.compagnie.colis.sorties', 'can_rbac' => 'colis.envoi.view', 'label' => 'Départs de colis', 'icon' => 'M17 8l4 4m0 0l-4 4m4-4H3'],
                ['route' => 'panel.compagnie.colis.arrivees', 'can_rbac' => 'colis.envoi.view', 'label' => 'Arrivées de colis', 'badge' => $colisMenu['attendus'], 'icon' => 'M19 14l-7 7m0 0l-7-7m7 7V3'],
                ['route' => 'panel.compagnie.colis.retraits', 'can_rbac' => 'colis.envoi.view', 'label' => 'Colis à retirer', 'badge' => $colisMenu['a_retirer'], 'icon' => 'M5 13l4 4L19 7'],
                ['route' => 'panel.compagnie.colis.manquants', 'can_rbac' => 'colis.envoi.view', 'label' => 'Colis manquants', 'badge' => $colisMenu['manquants'], 'icon' => 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z'],
                ['route' => 'panel.compagnie.colis.activite', 'can_rbac' => 'colis.statistique.view', 'label' => 'Activité des colis', 'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
                ['route' => 'panel.compagnie.colis.tarifs', 'can_rbac' => 'colis.tarif.manage', 'label' => 'Tarifs des colis', 'icon' => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z'],
                ['route' => 'panel.compagnie.bagages.enregistrer', 'can_rbac' => 'embarquement.bagage.register', 'label' => 'Enregistrer des bagages', 'icon' => 'M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3'],
                ['route' => 'panel.compagnie.bagages', 'can_rbac' => 'embarquement.bagage.view', 'label' => 'Bagages des passagers', 'icon' => 'M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
                ['section' => 'Caisse et versements'],
                ['route' => 'panel.compagnie.caisse', 'can_rbac' => 'caisse.session.view.own', 'label' => 'Ma caisse', 'icon' => 'M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z'],
                ['route' => 'panel.compagnie.caisses-historique', 'can_rbac' => 'caisse.historique.view', 'label' => 'Historique des caisses', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
                ['route' => 'panel.compagnie.bordereaux-versement', 'can_rbac' => 'caisse.bordereau.view', 'label' => 'Bordereaux de versement', 'icon' => 'M12 8c-1.657 0-3 1.343-3 3v1H7a2 2 0 00-2 2v3a2 2 0 002 2h2v1a3 3 0 006 0v-1h2a2 2 0 002-2v-3a2 2 0 00-2-2h-2v-1c0-1.657-1.343-3-3-3z'],
                ['route' => 'panel.compagnie.bordereaux-recap', 'can_rbac' => 'caisse.bordereau.view', 'label' => 'Récapitulatifs', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4'],
                ['section' => 'Ressources'],
                ['route' => 'panel.compagnie.gares', 'can_rbac' => 'reseau.gare.view', 'label' => 'Gares', 'icon' => 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0zM15 11a3 3 0 11-6 0 3 3 0 016 0z'],
                ['route' => 'panel.compagnie.cares', 'can_rbac' => 'reseau.vehicule.view', 'label' => 'Véhicules', 'icon' => 'M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4'],
                ['route' => 'panel.compagnie.entretien', 'can_rbac' => 'reseau.entretien.view', 'label' => 'Entretien des cars', 'icon' => 'M11 4a2 2 0 114 0v1a1 1 0 001 1h3a1 1 0 011 1v3a1 1 0 01-1 1h-1a2 2 0 100 4h1a1 1 0 011 1v3a1 1 0 01-1 1h-3a1 1 0 01-1-1v-1a2 2 0 10-4 0v1a1 1 0 01-1 1H7a1 1 0 01-1-1v-3a1 1 0 00-1-1H4a2 2 0 110-4h1a1 1 0 001-1V7a1 1 0 011-1h3a1 1 0 001-1V4z'],
                ['route' => 'panel.compagnie.chauffeurs', 'can_rbac' => 'reseau.chauffeur.view', 'label' => 'Chauffeurs', 'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
                ['route' => 'panel.compagnie.documents', 'can_rbac' => 'reseau.document.view', 'label' => 'Documents', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                ['route' => 'panel.compagnie.users', 'can_rbac' => 'compagnie.user.view', 'label' => 'Équipe', 'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z'],
                ['section' => 'Ressources humaines'],
                ['route' => 'panel.compagnie.bulletins-paie', 'can_rbac' => 'rh.payroll.view', 'label' => 'Bulletins de paie', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                ['route' => 'panel.compagnie.absences-conges', 'can_rbac' => 'rh.leave.view', 'label' => 'Absences et congés', 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
                ['section' => 'Contenu'],
                ['route' => 'panel.compagnie.posts', 'can_rbac' => 'contenu.article.view', 'label' => 'Articles', 'icon' => 'M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z'],
                ['section' => 'Comptabilité'],
                ['route' => 'panel.compagnie.rapports', 'can_rbac' => 'finance.rapport.view', 'label' => 'Rapports', 'icon' => 'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                ['route' => 'panel.compagnie.bilan', 'can_rbac' => 'finance.bilan.view', 'label' => 'Bilan financier', 'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
                ['route' => 'panel.compagnie.rentabilite', 'can_rbac' => 'finance.rentabilite.view', 'label' => 'Rentabilité', 'icon' => 'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6'],
                ['route' => 'panel.compagnie.depenses', 'can_rbac' => 'finance.depense.view', 'label' => 'Dépenses', 'icon' => 'M13 17h8m0 0V9m0 8l-8-8-4 4-6-6'],
                ['route' => 'panel.compagnie.recettes', 'can_rbac' => 'finance.recette.view', 'label' => 'Recettes', 'icon' => 'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6'],
                ['route' => 'panel.compagnie.categories', 'can_rbac' => 'finance.categorie.manage', 'label' => 'Catégories', 'icon' => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z'],
                ['route' => 'panel.compagnie.promos', 'can_rbac' => 'finance.promo.view', 'label' => 'Codes promo', 'icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
                ['section' => 'Configuration'],
                ['route' => 'panel.compagnie.habilitations', 'can_rbac' => 'compagnie.role.manage', 'label' => 'Rôles et habilitations', 'icon' => 'M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z'],
                ['route' => 'panel.compagnie.journal-audit', 'can_rbac' => 'compagnie.audit.view', 'label' => 'Journal d\'audit', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
                ['route' => 'panel.compagnie.parametres', 'can_rbac' => 'compagnie.parametres.view', 'label' => 'Paramètres', 'icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065zM15 12a3 3 0 11-6 0 3 3 0 016 0z'],
            ];

            // Filtrage du menu sur les permissions, avant l'affichage : une section dont
            // toutes les entrées sont masquées ne doit pas rester comme un titre orphelin.
            // Deux types de garde dans ce menu :
            //   'can'      — une ability déjà appliquée en dur par l'écran, donc à masquer
            //                sans condition : y renvoyer afficherait un lien vers un 403 ;
            //   'can_rbac' — une permission du catalogue, encore en observation. Tant que
            //                rbac.enforce est faux l'entrée reste visible, sinon la période
            //                d'observation ne mesurerait aucun usage.
            $entrees = collect($compagnieNav)
                ->reject(fn (array $item): bool => (isset($item['can']) && ! auth()->user()->can($item['can']))
                    || (isset($item['can_rbac']) && ! auth()->user()->peutOuObserve($item['can_rbac'])))
                ->values();

            // Regroupées par section, pour que chacune puisse se replier.
            $groupes = [];
            foreach ($entrees as $item) {
                isset($item['section']) ? $groupes[] = ['titre' => $item['section'], 'liens' => []]
                    : ($groupes === [] ? $groupes[] = ['titre' => null, 'liens' => [$item]] : $groupes[array_key_last($groupes)]['liens'][] = $item);
            }
            $groupes = array_filter($groupes, fn (array $g): bool => $g['liens'] !== []);
            @endphp

            @foreach($groupes as $groupe)
                @php $cle = 'menu-'.Str::slug($groupe['titre'] ?? 'accueil'); $actif = collect($groupe['liens'])->contains(fn ($l) => request()->routeIs($l['route'])); @endphp
                {{-- Ouvert par défaut : on ne replie que ce qu'on a choisi de replier, jamais la section en cours. --}}
                <div x-data="{ ouvert: @js($actif) || localStorage.getItem('{{ $cle }}') !== '0' }">
                    @if($groupe['titre'])
                        <button type="button" x-show="sidebarOpen || mobileSidebarOpen" x-cloak
                                @click="ouvert = !ouvert; localStorage.setItem('{{ $cle }}', ouvert ? '1' : '0')" :aria-expanded="ouvert"
                                class="w-full flex items-center justify-between mt-3 px-2 py-2 rounded-lg text-left text-[13px] font-semibold text-gray-300 hover:text-white">
                            {{ $groupe['titre'] }}
                            <svg class="w-4 h-4 text-gray-500 transition-transform" :class="ouvert || '-rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="!sidebarOpen && !mobileSidebarOpen" class="py-2"><div class="h-px bg-gray-800 mx-1"></div></div>
                    @endif
                    <div class="space-y-0.5" x-show="ouvert || (!sidebarOpen && !mobileSidebarOpen)">
                        @foreach($groupe['liens'] as $item)
                            <a href="{{ route($item['route']) }}"
                               title="{{ $item['label'] }}"
                               class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors group relative {{ request()->routeIs($item['route']) ? 'bg-blue-600 text-white' : 'text-gray-400 hover:bg-gray-800 hover:text-white' }}">
                                <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                <span x-show="sidebarOpen || mobileSidebarOpen" x-cloak class="whitespace-nowrap overflow-hidden">{{ $item['label'] }}</span>
                                @if(($item['badge'] ?? 0) > 0)
                                    <span class="ml-auto inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-amber-500 text-white text-xs font-bold">{{ $item['badge'] }}</span>
                                @endif
                                <span x-show="!sidebarOpen && !mobileSidebarOpen"
                                      class="absolute left-full ml-2 px-2 py-1 bg-gray-800 text-white text-xs rounded-md whitespace-nowrap opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-50 hidden lg:block">
                                    {{ $item['label'] }}
                                </span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach

        </nav>

        {{-- User Footer --}}
        <div class="border-t border-gray-800 p-3 flex-shrink-0">
            <div class="flex items-center gap-3 px-1 py-2 rounded-lg">
                <div class="w-8 h-8 rounded-full bg-blue-700 flex items-center justify-center text-sm font-semibold text-white flex-shrink-0">
                    {{ strtoupper(substr(auth()->user()->first_name ?? auth()->user()->name ?? 'U', 0, 1)) }}
                </div>
                <div x-show="sidebarOpen || mobileSidebarOpen" x-cloak class="flex-1 min-w-0 overflow-hidden">
                    <p class="text-sm font-medium text-white truncate">{{ auth()->user()->first_name ?? auth()->user()->name }}</p>
                    <p class="text-xs text-gray-400 truncate">{{ auth()->user()->email }}</p>
                </div>
                <form x-show="sidebarOpen || mobileSidebarOpen" x-cloak method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" title="Déconnexion" class="text-gray-500 hover:text-red-400 transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                        </svg>
                    </button>
                </form>
            </div>
        </div>

    </aside>

    {{-- ═══ Main Content ═══ --}}
    <div class="flex-1 flex flex-col overflow-hidden min-w-0">

        {{-- Top bar --}}
        <header class="h-16 bg-white border-b border-gray-100 flex items-center justify-between px-4 sm:px-6 flex-shrink-0 shadow-sm">
            <div class="flex items-center gap-3 min-w-0">
                {{-- Mobile burger --}}
                <button @click="mobileSidebarOpen = !mobileSidebarOpen"
                        class="lg:hidden p-2 rounded-lg text-gray-500 hover:bg-gray-100 transition-colors flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>
                {{-- Desktop sidebar toggle --}}
                <button @click="sidebarOpen = !sidebarOpen"
                        class="hidden lg:flex p-2 rounded-lg text-gray-500 hover:bg-gray-100 transition-colors flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>

                {{-- Divider --}}
                <div class="hidden sm:block w-px h-6 bg-gray-200 flex-shrink-0"></div>

                {{-- Page title --}}
                @if(isset($heading))
                    <div class="min-w-0">
                        <h1 class="text-sm sm:text-base font-semibold text-gray-800 truncate">{{ $heading }}</h1>
                        <p class="text-xs text-gray-400 hidden sm:block">Espace Compagnie · {{ auth()->user()->compagnie?->name }}</p>
                    </div>
                @endif
            </div>

            <div class="flex items-center gap-2 flex-shrink-0">
                {{-- Actions slot --}}
                @if(isset($actions))
                    <div class="flex items-center gap-2">{{ $actions }}</div>
                    <div class="w-px h-6 bg-gray-200"></div>
                @endif

                {{-- Notifications --}}
                <livewire:notifications.cloche espace="compagnie" />

                {{-- User card --}}
                <div class="flex items-center gap-2.5 pl-2 border-l border-gray-100">
                    <div class="w-8 h-8 rounded-full bg-gradient-to-br from-blue-500 to-blue-700 flex items-center justify-center text-white font-bold text-xs flex-shrink-0 shadow-sm">
                        {{ strtoupper(substr(auth()->user()->first_name ?? auth()->user()->name ?? 'U', 0, 1)) }}
                    </div>
                    <div class="hidden md:block">
                        <p class="text-xs font-semibold text-gray-800 leading-tight">{{ auth()->user()->first_name ?? auth()->user()->name }}</p>
                        <p class="text-[10px] text-blue-500 font-medium leading-tight">Compagnie</p>
                    </div>
                </div>
            </div>
        </header>

        {{-- Flash de session (ex. après une redirection) relayé en toast --}}
        @if(session('success') || session('error'))
            <div x-data x-init="$nextTick(() => window.dispatchEvent(new CustomEvent('toast', { detail: @js(['message' => session('success') ?: session('error'), 'type' => session('success') ? 'success' : 'error']) })))"></div>
        @endif

        {{-- Content --}}
        <main class="flex-1 overflow-y-auto p-4 sm:p-6">
            {{ $slot }}
        </main>

    </div>

</div>

<livewire:compagnie.document.document-slide-over />
<livewire:compagnie.edition.edition-actions />
@stack('modals')
<x-toast-stack />
@livewireScripts
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
@stack('scripts')
</body>
</html>
