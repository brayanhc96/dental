<?php

use App\Enums\DisplayMediaKind;
use App\Models\DisplayMediaItem;
use App\Models\DisplayScreen;
use App\Models\Room;
use App\Models\User;
use Database\Seeders\ClinicScheduleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(ClinicScheduleSeeder::class);
});

test('admin can add youtube media to display screen configuration', function () {
    $admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $created = DisplayScreen::createWithToken([
        'clinic_id' => 1,
        'code' => 'media-screen',
        'name' => 'Sala principal',
    ]);
    $screen = $created['screen'];
    $screen->rooms()->sync(Room::query()->pluck('id'));

    $this->actingAs($admin);

    Volt::test('pages.settings.display-screens.form', ['displayScreen' => $screen])
        ->set('media_kind', 'youtube')
        ->set('media_youtube_url', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ')
        ->set('media_duration_seconds', 15)
        ->call('addMedia')
        ->assertHasNoErrors();

    $item = DisplayMediaItem::query()->where('display_screen_id', $screen->id)->first();

    expect($item)->not->toBeNull()
        ->and($item->kind)->toBe(DisplayMediaKind::Youtube)
        ->and($item->duration_seconds)->toBe(15)
        ->and($item->playbackUrl())->toContain('youtube-nocookie.com/embed/')
        ->and($item->carouselSeconds())->toBe(15);

    $this->assertDatabaseHas('display_media_items', [
        'display_screen_id' => $screen->id,
        'kind' => DisplayMediaKind::Youtube->value,
    ]);
});

test('admin can add embed url for live stream configuration', function () {
    $admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $created = DisplayScreen::createWithToken([
        'clinic_id' => 1,
        'code' => 'live-screen',
        'name' => 'Sala B',
    ]);
    $screen = $created['screen'];

    $this->actingAs($admin);

    Volt::test('pages.settings.display-screens.form', ['displayScreen' => $screen])
        ->set('media_kind', 'embed')
        ->set('media_embed_url', 'https://example.com/live/embed')
        ->set('media_duration_seconds', 20)
        ->call('addMedia')
        ->assertHasNoErrors();

    expect(DisplayMediaItem::query()->where('display_screen_id', $screen->id)->value('kind'))
        ->toBe(DisplayMediaKind::Embed);
});
