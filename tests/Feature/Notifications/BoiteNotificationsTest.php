<?php

namespace Tests\Feature\Notifications;

use App\Livewire\Notifications\Cloche;
use App\Livewire\Notifications\NotificationsPanneau;
use App\Models\Compagnie\Compagnie;
use App\Models\User;
use App\Notifications\BordereauNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class BoiteNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agent = User::factory()->avecRole('guichetier')->create(['compagnie_id' => Compagnie::factory()->create()->id]);
        $this->agent->notify(new BordereauNotification('Bordereau à corriger', 'Il manque 500 F.', 'bordereaux-versement/7'));
        // Le même compte voyage aussi. L'ancien format enregistrait `{id: …}` à la place du numéro de ticket.
        $this->agent->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'x', 'data' => ['type' => 'PAYER', 'title' => 'Ticket payé', 'message' => 'Bon voyage.', 'ticket_id' => ['id' => 'abc']]]);
    }

    public function test_le_panneau_ne_montre_que_le_travail_et_n_en_sort_pas(): void
    {
        $this->actingAs($this->agent);
        $page = $this->get(route('panel.compagnie.notifications'))->assertOk()->assertSee('Bordereau à corriger')->assertDontSee('Ticket payé')->getContent();
        $this->assertStringNotContainsString(route('user.notifications'), $page);

        $travail = $this->agent->notifications()->get()->firstWhere('data.type', 'bordereau');
        Livewire::test(Cloche::class, ['espace' => 'compagnie'])->assertViewHas('nonLues', 1)->assertDontSee('Ticket payé')
            ->call('ouvrir', $travail->id)->assertRedirectContains('//compagnie.'.config('app.domain'));
        $this->assertNotNull($travail->fresh()->read_at);
    }

    public function test_tout_lire_dans_le_panneau_laisse_les_notifications_du_client(): void
    {
        $this->actingAs($this->agent);
        Livewire::test(Cloche::class, ['espace' => 'compagnie'])->call('toutLire')->assertViewHas('nonLues', 0);
        $this->assertSame(1, $this->agent->unreadNotifications()->count());

        $client = $this->agent->unreadNotifications()->sole();
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Livewire::test(Cloche::class, ['espace' => 'compagnie'])->call('ouvrir', $client->id);
    }

    public function test_l_espace_client_et_l_application_ignorent_le_travail(): void
    {
        $this->actingAs($this->agent)->get(route('user.notifications'))->assertOk()->assertSee('Ticket payé')->assertDontSee('Bordereau à corriger');

        Sanctum::actingAs($this->agent);
        $n = $this->getJson(route('api.v2.notifications.index'))->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('unread_count', 1)->assertJsonPath('data.0.title', 'Ticket payé')
            ->assertJsonPath('data.0.type', 'success')->assertJsonPath('data.0.ticket_id', 'abc')->json('data.0');
        $this->patchJson(route('api.v2.notifications.mark-as-read', $n['id']))->assertOk()->assertJsonPath('read', true);
        $this->deleteJson(route('api.v2.notifications.destroy-all'))->assertOk()->assertJsonPath('count', 1);
        $this->assertSame(1, $this->agent->notifications()->count());
    }

    public function test_la_page_admin_est_a_part(): void
    {
        $admin = User::factory()->avecRole('root')->create();
        $admin->notify(new BordereauNotification('Pas ici', 'x', 'colis'));
        $this->actingAs($admin);
        Livewire::test(NotificationsPanneau::class)->assertSet('espace', 'compagnie');
        $this->get(route('panel.admin.notifications'))->assertOk()->assertDontSee('Pas ici')->assertSee('Aucune notification');
    }
}
