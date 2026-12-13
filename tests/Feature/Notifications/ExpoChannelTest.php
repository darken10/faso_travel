<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\Channels\ExpoChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ExpoChannelTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_jeton_mort_est_supprime_et_un_refus_est_journalise(): void
    {
        $user = User::factory()->create();
        foreach (['a', 'b', 'c'] as $t) {
            $user->pushTokens()->create(['token' => "ExponentPushToken[$t]", 'platform' => 'android']);
        }
        Http::fake(['exp.host/*' => Http::response(['data' => [
            ['status' => 'ok', 'id' => '1'],
            ['status' => 'error', 'message' => 'x', 'details' => ['error' => 'DeviceNotRegistered']],
            ['status' => 'error', 'message' => 'FCM absent', 'details' => ['error' => 'InvalidCredentials']],
        ]])]);
        Log::shouldReceive('warning')->once()->withArgs(fn ($m) => str_contains($m, 'InvalidCredentials'));

        (new ExpoChannel)->send($user, new class extends Notification
        {
            public function toExpo(object $notifiable): array
            {
                return ['title' => 'Test', 'body' => 'Corps'];
            }
        });

        Http::assertSent(fn ($r) => $r[0]['channelId'] === 'default' && $r[0]['priority'] === 'high');
        $this->assertEqualsCanonicalizing(['ExponentPushToken[a]', 'ExponentPushToken[c]'], $user->pushTokens()->pluck('token')->all());
    }
}
