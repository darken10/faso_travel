<?php

use App\Support\Espaces;
use App\Http\Controllers\Auth\AccountActivationController;
use App\Http\Controllers\Auth\PhonePasswordResetController;
use App\Http\Controllers\Compagnie\CompagnieController;
use App\Http\Controllers\Divers\ConditionConfidentialiteController;
use App\Http\Controllers\Divers\NotificationsController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\Ticket\Payement\OrangePayementController;
use App\Http\Controllers\Ticket\Payement\PaymentController2;
use App\Http\Controllers\Ticket\TicketController;
use App\Http\Controllers\Ticket\VoyageController;
use App\Http\Controllers\Voyages\VoyageInstanceController;
use Illuminate\Support\Facades\Route;

$domain = config('app.domain', 'liptra.net');

// ════════════════════════════════════════════════════════════════════════════
// Routes SANS contrainte de domaine
// (callbacks paiement, activation de compte, dashboard post-login)
// ════════════════════════════════════════════════════════════════════════════

// ─── Dashboard post-login : redirige selon le rôle ───────────────────────────
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', function () {
        $user = auth()->user();

        if ($user->isPlatformUser()) {
            return redirect(Espaces::url('admin'));
        }
        if ($user->compagnie_id) {
            return redirect(Espaces::url('compagnie'));
        }

        return redirect(Espaces::url('app'));
    })->name('dashboard');
});

// ─── Callbacks paiement (appelés par les prestataires, sans auth) ────────────
Route::prefix('/process-payment/{ticket}/{provider}')->name('controller-payment.')->group(function () {
    Route::get('/success', [PaymentController2::class, 'successFunction'])->name('success');
    Route::get('/cancel', [PaymentController2::class, 'cancelFunction'])->name('cancel');
    Route::post('/callback', [PaymentController2::class, 'callbackFunction'])->name('callback');
});

// ─── Activation de compte (lien email, accessible depuis n'importe quel domaine)
Route::get('/account/activate/{token}', [AccountActivationController::class, 'show'])->name('account.activate');
Route::post('/account/activate/{token}', [AccountActivationController::class, 'activate'])->name('account.activate.post');

// ─── Validation tickets par agents (QR code) ─────────────────────────────────
Route::prefix('/validation')->name('admin.validation.')->middleware('auth')
    ->controller(\App\Http\Controllers\Admin\Ticket\TicketController::class)->group(function () {
        Route::get('/verification/{ticket}', 'verification')->name('verification')->where(['ticket' => '[0-9]+']);
        Route::post('/validation/{ticket}', 'valider')->name('valider')->where(['ticket' => '[0-9]+']);
        Route::get('/verification-by-numero-code', 'searchByTelAndCodePage')->name('search-by-tel-and-code-page');
        Route::post('/verification-by-numero-code', 'searchByTelAndCode')->name('search-by-tel-and-code-page-post');
    });

// ════════════════════════════════════════════════════════════════════════════
// app.{domain} — Espace client
// ════════════════════════════════════════════════════════════════════════════
Route::domain('app.'.$domain)->group(function () {

    // ─── Authenticité d'un document (QR code), ouverte à tous ─────────────
    Route::get('/verifier/{jeton}', \App\Http\Controllers\Edition\VerificationController::class)
        ->where('jeton', '[A-Za-z0-9]{24}')->middleware('throttle:30,1')->name('edition.verifier');

    // ─── Feed / Social ────────────────────────────────────────────────────
    Route::prefix('/')->name('post.')->middleware(['auth', 'verified'])
        ->controller(PostController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{post}', 'show')->name('show')->where(['post' => '[0-9]+']);
            Route::get('/tag/{tag}', 'filterByTag')->name('filterByTag')->where(['tag' => '[0-9]+']);
            Route::get('/like/list/{post}', 'likeList')->name('likeList')->where(['post' => '[0-9]+']);
        });

    // ─── Voyages ──────────────────────────────────────────────────────────
    Route::prefix('/voyage')->name('voyage.')->middleware('auth')
        ->controller(VoyageController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{voyage}', 'show')->name('show')->where(['voyage' => '[0-9]+']);
            Route::get('/voyage-instance/{voyageInstance}', 'showVoyageInstance')->name('instance.show');
            Route::get('/is-my-ticket/{voyageInstance}', 'is_my_ticket')->name('is_my_ticket');
            Route::post('/is-my-ticket-achat/{voyageInstance}', 'is_my_ticket_traitement')->name('is_my_ticket_traitement');
            Route::get('/voyage-instance/acheter/{voyageInstance}', 'acheterVoyageInstance')->name('instance.acheter');
            Route::get('/achete/{voyage}', 'acheter')->name('acheter')->where(['voyage' => '[0-9]+']);
            Route::get('/my-ticket/achete/{ticket}', 'payerAutrePersonneTicket')->name('payerAutrePersonneTicket')->where(['ticket' => '[0-9]+']);
            Route::get('/is-my-ticket/autre-ticket-info/{voyage}', 'autre_ticket_info')->name('autre-ticket-info')->where(['voyage' => '[0-9]+']);
            Route::post('/is-my-ticket/autre-ticket-info/{voyage}', 'register_autre_personne')->name('register-autre-personne')->where(['voyage' => '[0-9]+']);
            Route::get('/is-my-ticket/autre-ticket-info/{voyage}/{autre_personne}', 'payer_ticket_autre_personne')->name('payer-ticket-autre-personne')->where(['voyage' => '[0-9]+']);
        });

    // ─── Tickets ──────────────────────────────────────────────────────────
    Route::prefix('/ticket')->name('ticket.')->middleware('auth')
        ->controller(TicketController::class)->group(function () {
            Route::post('/payer/{voyage}', 'createTicket')->name('payer')->where(['voyage' => '[0-9]+']);
            Route::post('/payer/voyage-instance/{voyage_instance}', 'createTicketWithVoyageInstance')->name('payer-with-voyage-instance');
            Route::get('/mes-tickets', 'myTickets')->name('myTickets');
            Route::get('/mes-tickets/{ticket}/edite', 'editTicket')->name('editTicket');
            Route::get('/mes-tickets/{ticket}', 'showMyTicket')->name('show-ticket')->where(['ticket' => '[0-9]+']);
            Route::get('/mes-tickets/{ticket}/pdf', 'downloadPdf')->name('download-pdf')->where(['ticket' => '[0-9]+']);
            Route::get('/mes-tickets/{ticket}/navigation', 'navigateToGare')->name('navigate-to-gare')->where(['ticket' => '[0-9]+']);
            Route::get('/re-envoyer/{ticket}', 'reenvoyer')->name('reenvoyer')->where(['ticket' => '[0-9]+']);
            Route::get('/regenerer/{ticket}', 'regenerer')->name('regenerer')->where(['ticket' => '[0-9]+']);
            Route::post('/mes-tickets/{ticket}/pause', 'mettreEnPause')->name('mettre-en-pause');
            Route::get('/mes-tickets/{ticket}/payement', 'gotoPayment')->name('goto-payment');
            Route::get('/transferer/{ticket}', 'tranfererTicketToOtherUser')->name('transferer-ticket-to-other-user')->where(['ticket' => '[0-9]+']);
            Route::post('/transferer/{ticket}', 'tranfererTicketToOtherUserTraitement')->name('transferer-ticket-to-other-user-traitement')->where(['ticket' => '[0-9]+']);
            Route::post('/transferer/{ticket}/traitement', 'tranfererTicketTraitement')->name('transferer-ticket-traitement')->where(['ticket' => '[0-9]+']);
        });

    // ─── Paiement Orange ──────────────────────────────────────────────────
    Route::prefix('/payement')->name('payement.')->middleware('auth')->group(function () {
        Route::prefix('/orange')->name('orange.')->controller(OrangePayementController::class)->group(function () {
            Route::get('/{ticket}', 'paymentPage')->name('paymentPage')->where(['ticket' => '[0-9]+']);
            Route::post('/{ticket}', 'payer')->name('payer')->where(['ticket' => '[0-9]+']);
        });
    });

    // ─── Paiement générique (protégé) ─────────────────────────────────────
    Route::middleware('auth')->post('/process-payment2/{ticket}/{provider}', [PaymentController2::class, 'processPayment'])
        ->name('controller2-payment.payment-process')
        ->where(['ticket' => '[0-9]+', 'provider' => '[a-zA-Z]+']);

    // ─── Notifications ────────────────────────────────────────────────────
    Route::middleware('auth')->group(function () {
        Route::get('/notifications', [NotificationsController::class, 'allNotifications'])->name('user.notifications');
        Route::post('/notifications/lire-tout', [NotificationsController::class, 'markAllAsRead'])->name('user.notifications.read-all');
        Route::get('/notifications/{notificationId}', [NotificationsController::class, 'showNotification'])->name('user.notifications.show');
    });

    // ─── Pages compagnies (publiques) ─────────────────────────────────────
    Route::get('/compagnies', [CompagnieController::class, 'index'])->name('client.compagnies.index');
    Route::get('/compagnies/{compagnie}', [CompagnieController::class, 'show'])->name('client.compagnie.show')->where(['compagnie' => '[0-9]+']);

    // ─── Pages statiques ──────────────────────────────────────────────────
    Route::get('/politique-de-confidentialite', [ConditionConfidentialiteController::class, 'confidentialite'])->name('divers.politique-confidentialite');
    Route::get('/termes-et-conditions', [ConditionConfidentialiteController::class, 'condition'])->name('divers.termes-et-conditions');
    Route::get('/about-us', [ConditionConfidentialiteController::class, 'about'])->name('divers.about-us');
    Route::get('/contact', [ConditionConfidentialiteController::class, 'contact'])->name('divers.contact');

    // Ancienne inscription en trois étapes : remplacée par le formulaire unique.
    Route::redirect('/auth/register/{etape?}', '/register');

    // ─── Reset mot de passe par téléphone (SMS / WhatsApp) ───────────────
    Route::prefix('/mot-de-passe-oublie/telephone')->name('password.phone.')->controller(PhonePasswordResetController::class)->group(function () {
        Route::get('/', 'showPhoneForm')->name('form');
        Route::post('/', 'sendOtp')->name('send');
        Route::get('/verifier', 'showResetForm')->name('verify-form');
        Route::post('/verifier', 'reset')->name('reset');
    });
});

// ════════════════════════════════════════════════════════════════════════════
// Route publique — QR code image (utilisée dans les emails, pas d'auth)
// Le code_qr est un jeton aléatoire 32 chars, c'est lui le secret.
// ════════════════════════════════════════════════════════════════════════════
Route::get('/qr/{code}', [\App\Http\Controllers\Ticket\QrCodeImageController::class, '__invoke'])
    ->middleware('throttle:60,1')
    ->name('ticket.qrcode.image')
    ->where('code', '[A-Za-z0-9_\-]{10,64}');

// ════════════════════════════════════════════════════════════════════════════
// admin.{domain} — Administration
// ════════════════════════════════════════════════════════════════════════════
Route::domain('admin.'.$domain)->name('panel.admin.')->middleware(['auth', 'verified', 'panel.admin'])->group(function () {
    Route::get('/', \App\Livewire\Admin\Dashboard::class)->name('dashboard')->middleware('can.rbac:platform.stats.view');
    // Chacun n'y voit que ses propres notifications : le panneau lui-même suffit comme droit.
    Route::get('/notifications', \App\Livewire\Notifications\NotificationsPanneau::class)->name('notifications');
    Route::get('/pays', \App\Livewire\Admin\PaysManager::class)->name('pays')->middleware('can.rbac:platform.pays.manage');
    Route::get('/regions', \App\Livewire\Admin\RegionManager::class)->name('regions')->middleware('can.rbac:platform.region.manage');
    Route::get('/villes', \App\Livewire\Admin\VilleManager::class)->name('villes')->middleware('can.rbac:platform.ville.manage');
    Route::get('/compagnies', \App\Livewire\Admin\CompagnieManager::class)->name('compagnies')->middleware('can.rbac:platform.compagnie.view');
    Route::get('/settings', \App\Livewire\Admin\SettingsManager::class)->name('settings')->middleware('can.rbac:platform.settings.manage');

    // Génération des instances voyages
    Route::get('/create-voyages-instances', [VoyageInstanceController::class, 'createAllInstance'])->name('create-all-voyages-instances')->middleware('can.rbac:voyage.instance.generate');
});

// ════════════════════════════════════════════════════════════════════════════
// compagnie.{domain} — Espace compagnie
// ════════════════════════════════════════════════════════════════════════════
Route::domain('compagnie.'.$domain)->name('panel.compagnie.')->middleware(['auth', 'verified', 'panel.compagnie'])->group(function () {
    Route::get('/', \App\Livewire\Compagnie\Dashboard::class)->name('dashboard')->middleware('can.rbac:compagnie.dashboard.view');
    // Chacun n'y voit que ses propres notifications : le panneau lui-même suffit comme droit.
    Route::get('/notifications', \App\Livewire\Notifications\NotificationsPanneau::class)->name('notifications');

    // ─── Voyage ───────────────────────────────────────────────────────────
    Route::get('/trajets', \App\Livewire\Compagnie\Voyage\TrajetManager::class)->name('trajets')->middleware('can.rbac:voyage.trajet.view');
    Route::get('/voyages', \App\Livewire\Compagnie\Voyage\VoyageManager::class)->name('voyages')->middleware('can.rbac:voyage.voyage.view');
    Route::get('/voyages/create', \App\Livewire\Compagnie\Voyage\VoyageForm::class)->name('voyages.create')->middleware('can.rbac:voyage.voyage.create');
    Route::get('/voyages/{voyageId}/edit', \App\Livewire\Compagnie\Voyage\VoyageForm::class)->name('voyages.edit')->middleware('can.rbac:voyage.voyage.update');
    Route::get('/voyages/{voyageId}', \App\Livewire\Compagnie\Voyage\VoyageShow::class)->name('voyages.show')->middleware('can.rbac:voyage.voyage.view');
    Route::get('/classes', \App\Livewire\Compagnie\Voyage\ClasseManager::class)->name('classes')->middleware('can.rbac:voyage.classe.manage');
    Route::get('/instances', \App\Livewire\Compagnie\Voyage\VoyageInstanceManager::class)->name('instances')->middleware('can.rbac:voyage.instance.view');
    Route::get('/previsions', \App\Livewire\Compagnie\Voyage\PrevisionRemplissage::class)->name('previsions')->middleware('can.rbac:voyage.instance.view');
    Route::get('/instances/{instanceId}', \App\Livewire\Compagnie\Voyage\VoyageInstanceShow::class)->name('instances.show')->middleware('can.rbac:voyage.instance.view');

    // ─── Espace chauffeur et incidents en route ───────────────────────────
    Route::get('/mes-departs', \App\Livewire\Compagnie\Chauffeur\MesDeparts::class)->name('mes-departs')->middleware('can.rbac:voyage.affectation.view');
    Route::get('/mes-departs/{depart}', \App\Livewire\Compagnie\Chauffeur\MonDepart::class)->whereUuid('depart')->name('mes-departs.show')->middleware('can.rbac:voyage.affectation.view');
    Route::get('/incidents', \App\Livewire\Compagnie\Parc\IncidentManager::class)->name('incidents')->middleware('can.rbac:voyage.incident.view');

    // ─── Guichet ──────────────────────────────────────────────────────────
    Route::get('/vente-ticket', \App\Livewire\Compagnie\Ticket\VenteTicket::class)->name('vente-ticket')->middleware('can.rbac:guichet.ticket.sell');
    Route::get('/tickets', \App\Livewire\Compagnie\Ticket\TicketManager::class)->name('tickets')->middleware('can.rbac:guichet.ticket.view.gare');
    Route::get('/conflits', \App\Livewire\Compagnie\Ticket\ConflitManager::class)->name('conflits')->middleware('can.rbac:embarquement.conflit.view');
    Route::get('/messages', \App\Livewire\Compagnie\Message\Messagerie::class)->name('messages')->middleware('can.rbac:crm.conversation.view');
    Route::get('/tickets/{ticketId}/print', function (int $ticketId) {
        $ticket = \App\Models\Ticket\Ticket::withoutGlobalScopes()
            ->whereHas('voyageInstance.voyage', fn ($q) => $q->where('compagnie_id', auth()->user()->compagnie_id))
            ->findOrFail($ticketId);

        return app(\App\Services\Ticket\PdfService::class)->stream($ticket, 'ticket-'.$ticket->numero_ticket.'.pdf');
    })->name('tickets.print')->middleware('can.rbac:guichet.ticket.print');
    Route::get('/tickets/{ticketId}', \App\Livewire\Compagnie\Ticket\TicketShow::class)->name('tickets.show')->middleware('can.rbac:guichet.ticket.view.gare');

    // ─── Colis et bagages ─────────────────────────────────────────────────
    Route::get('/colis', \App\Livewire\Compagnie\Colis\ColisManager::class)->name('colis')->middleware('can.rbac:colis.envoi.view');
    Route::get('/colis/enregistrer', \App\Livewire\Compagnie\Colis\ColisEnregistrement::class)->name('colis.enregistrer')->middleware('can.rbac:colis.envoi.register');
    Route::get('/colis/sorties', \App\Livewire\Compagnie\Colis\EnvoisManager::class)->name('colis.sorties')->middleware('can.rbac:colis.envoi.view');
    Route::get('/colis/arrivees', \App\Livewire\Compagnie\Colis\EnvoisManager::class)->name('colis.arrivees')->middleware('can.rbac:colis.envoi.view');
    Route::get('/colis/envois/{envoi}', \App\Livewire\Compagnie\Colis\EnvoiShow::class)->whereNumber('envoi')->name('colis.envoi')->middleware('can.rbac:colis.envoi.view');
    Route::get('/colis/retraits', \App\Livewire\Compagnie\Colis\ColisRetraits::class)->name('colis.retraits')->middleware('can.rbac:colis.envoi.view');
    Route::get('/colis/manquants', \App\Livewire\Compagnie\Colis\ColisManager::class)->name('colis.manquants')->middleware('can.rbac:colis.envoi.view');
    Route::get('/colis/activite', \App\Livewire\Compagnie\Colis\ColisActivite::class)->name('colis.activite')->middleware('can.rbac:colis.statistique.view');
    Route::get('/colis/tarifs', \App\Livewire\Compagnie\Colis\ColisTarifs::class)->name('colis.tarifs')->middleware('can.rbac:colis.tarif.manage');
    Route::get('/colis/{colis}', \App\Livewire\Compagnie\Colis\ColisShow::class)->whereNumber('colis')->name('colis.show')->middleware('can.rbac:colis.envoi.view');
    // Le ticket porte le code de retrait : seul qui peut enregistrer un colis l'imprime.
    Route::get('/colis/{colis}/print', \App\Http\Controllers\Compagnie\TicketColisController::class)
        ->whereNumber('colis')->name('colis.print')->middleware('can.rbac:colis.envoi.register');
    Route::get('/bagages', \App\Livewire\Compagnie\Bagage\BagagesManager::class)->name('bagages')->middleware('can.rbac:embarquement.bagage.view');
    Route::get('/bagages/enregistrer', \App\Livewire\Compagnie\Bagage\BagageEnregistrement::class)->name('bagages.enregistrer')->middleware('can.rbac:embarquement.bagage.register');
    Route::get('/bagages/{bagage}/print', \App\Http\Controllers\Compagnie\EtiquetteBagageController::class)
        ->whereNumber('bagage')->name('bagages.print')->middleware('can.rbac:embarquement.bagage.register');
    Route::get('/colis/{colis}/piece/{face}', \App\Http\Controllers\Compagnie\PhotoPieceController::class)
        ->whereNumber('colis')->whereIn('face', \App\Services\Colis\ColisPieceService::FACES)
        ->name('colis.piece')->middleware('can.rbac:colis.envoi.deliver');

    // ─── Caisse et versements ─────────────────────────────────────────────
    Route::get('/caisse', \App\Livewire\Compagnie\Caisse\GestionCaisse::class)->name('caisse')->middleware('can.rbac:caisse.session.view.own');
    Route::get('/caisse/{caisse}', \App\Livewire\Compagnie\Caisse\DetailCaisse::class)->name('caisse.detail')->middleware('can.rbac:caisse.session.view.own');
    Route::get('/caisses-historique', \App\Livewire\Compagnie\Caisse\HistoriqueCaisses::class)->name('caisses-historique')->middleware('can.rbac:caisse.historique.view');
    Route::get('/bordereaux-versement', \App\Livewire\Compagnie\Caisse\BordereauxVersement::class)->name('bordereaux-versement')->middleware('can.rbac:caisse.bordereau.view');
    Route::get('/bordereaux-versement/{bordereau}', \App\Livewire\Compagnie\Caisse\BordereauShow::class)->whereNumber('bordereau')->name('bordereaux-versement.show')->middleware('can.rbac:caisse.bordereau.view');
    Route::get('/bordereaux-recap', \App\Livewire\Compagnie\Caisse\BordereauxRecap::class)->name('bordereaux-recap')->middleware('can.rbac:caisse.bordereau.view');
    Route::get('/bordereaux-recap/{recap}', \App\Livewire\Compagnie\Caisse\RecapShow::class)->whereNumber('recap')->name('bordereaux-recap.show')->middleware('can.rbac:caisse.bordereau.view');

    // ─── Documents imprimables ────────────────────────────────────────────
    // La permission dépend du document : elle est vérifiée dans le contrôleur.
    Route::controller(\App\Http\Controllers\Edition\EditionController::class)->prefix('editions')->name('editions.')->group(function () {
        Route::get('/ouvrir/{type}', 'ouvrir')->name('ouvrir');
        Route::get('/{edition}/apercu', 'apercu')->whereNumber('edition')->name('apercu');
        Route::get('/exemplaires/{exemplaire}', 'exemplaire')->whereNumber('exemplaire')->middleware('signed:relative')->name('exemplaire');
    });
    Route::get('/editions/{edition}', \App\Livewire\Compagnie\Edition\EditionShow::class)->whereNumber('edition')->name('editions.show');
    Route::get('/journal-audit', \App\Livewire\Compagnie\Edition\JournalAudit::class)->name('journal-audit')->middleware('can.rbac:compagnie.audit.view');

    // ─── Ressources ───────────────────────────────────────────────────────
    Route::get('/gares', \App\Livewire\Compagnie\Compagnie\GareManager::class)->name('gares')->middleware('can.rbac:reseau.gare.view');
    Route::get('/cares', \App\Livewire\Compagnie\Compagnie\CareManager::class)->name('cares')->middleware('can.rbac:reseau.vehicule.view');
    Route::get('/cares/{careId}', \App\Livewire\Compagnie\Compagnie\CareShow::class)->name('cares.show')->middleware('can.rbac:reseau.vehicule.view');
    Route::get('/entretien', \App\Livewire\Compagnie\Parc\EntretienManager::class)->name('entretien')->middleware('can.rbac:reseau.entretien.view');
    Route::get('/chauffeurs', \App\Livewire\Compagnie\Compagnie\ChauffeurManager::class)->name('chauffeurs')->middleware('can.rbac:reseau.chauffeur.view');
    Route::get('/chauffeurs/{chauffeurId}', \App\Livewire\Compagnie\Compagnie\ChauffeurShow::class)->name('chauffeurs.show')->middleware('can.rbac:reseau.chauffeur.view');
    Route::get('/users', \App\Livewire\Compagnie\Compagnie\UserManager::class)->name('users')->middleware('can.rbac:compagnie.user.view');

    // ─── Ressources humaines ──────────────────────────────────────────────
    Route::get('/bulletins-paie', \App\Livewire\Compagnie\RessourcesHumaines\BulletinPaieManager::class)->name('bulletins-paie')->middleware('can.rbac:rh.payroll.view');
    Route::get('/absences-conges', \App\Livewire\Compagnie\RessourcesHumaines\AbsenceCongeManager::class)->name('absences-conges')->middleware('can.rbac:rh.leave.view');

    // ─── Contenu ──────────────────────────────────────────────────────────
    Route::get('/posts', \App\Livewire\Compagnie\Post\PostManager::class)->name('posts')->middleware('can.rbac:contenu.article.view');
    Route::get('/posts/create', \App\Livewire\Compagnie\Post\PostForm::class)->name('posts.create')->middleware('can.rbac:contenu.article.create');
    Route::get('/posts/{postId}/edit', \App\Livewire\Compagnie\Post\PostForm::class)->name('posts.edit')->middleware('can.rbac:contenu.article.update');
    Route::get('/documents', \App\Livewire\Compagnie\Document\DocumentManager::class)->name('documents')->middleware('can.rbac:reseau.document.view');

    // ─── Comptabilité ─────────────────────────────────────────────────────
    Route::get('/rapports', \App\Livewire\Compagnie\Rapport\RapportManager::class)->name('rapports')->middleware('can.rbac:finance.rapport.view');
    Route::get('/bilan', \App\Livewire\Compagnie\Finance\BilanFinancier::class)->name('bilan')->middleware('can.rbac:finance.bilan.view');
    Route::get('/rentabilite', \App\Livewire\Compagnie\Finance\Rentabilite::class)->name('rentabilite')->middleware('can.rbac:finance.rentabilite.view');
    Route::get('/depenses', \App\Livewire\Compagnie\Finance\DepenseManager::class)->name('depenses')->middleware('can.rbac:finance.depense.view');
    Route::get('/recettes', \App\Livewire\Compagnie\Finance\RecetteManager::class)->name('recettes')->middleware('can.rbac:finance.recette.view');
    Route::get('/categories', \App\Livewire\Compagnie\Finance\CategorieManager::class)->name('categories')->middleware('can.rbac:finance.categorie.manage');
    Route::get('/promos', \App\Livewire\Compagnie\Finance\PromoManager::class)->name('promos')->middleware('can.rbac:finance.promo.view');
    Route::get('/promos/{promoId}', \App\Livewire\Compagnie\Finance\PromoShow::class)->name('promos.show')->middleware('can.rbac:finance.promo.view');

    // ─── Configuration ────────────────────────────────────────────────────
    Route::get('/habilitations', \App\Livewire\Compagnie\Habilitation\RoleManager::class)->name('habilitations')->middleware('can.rbac:compagnie.role.manage');
    Route::get('/parametres', \App\Livewire\Compagnie\Parametre\ParametreManager::class)->name('parametres')->middleware('can.rbac:compagnie.parametres.view');
});
