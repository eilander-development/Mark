<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\ProgramSlot;
use App\Services\Catalog;
use App\Services\CycleFactory;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([ValidateCsrfToken::class]);
    }

    public function test_admin_dashboard_and_rules_explain_the_training_model(): void
    {
        $dashboard = $this->get('/beheer');
        $dashboard
            ->assertOk()
            ->assertSee('IRONFORGE BEHEER')
            ->assertSee('admin-shell')
            ->assertSee('max-width: 80vw')
            ->assertSee('Wanneer gebruik je welke pagina?')
            ->assertDontSee('Elke oefening heeft een Athlean-video')
            ->assertDontSee('muscleAnatomySvg', false)
            ->assertDontSee('Start Training', false);
        $this->assertStringContainsString('no-store', (string) $dashboard->headers->get('Cache-Control'));

        $this->get('/beheer/regels')
            ->assertOk()
            ->assertSee('Push/Pull: zes trainingsweken, daarna kiezen')
            ->assertSee('progressive overload')
            ->assertSee('Vlot (easy)')
            ->assertSee('deload');
    }

    public function test_catalog_labels_athlean_only_for_verified_jeff_videos(): void
    {
        $catalog = app(Catalog::class);
        $catalog->sync();

        $this->assertSame('BqYsKRzc0wM', Exercise::query()->where('name', 'Barbell Bench Press')->value('youtube_id'));
        $this->assertSame('Colossus Fitness', Exercise::query()->where('name', 'Barbell Bench Press')->value('channel'));
        $this->assertFalse($catalog->isVerifiedAthlean('BqYsKRzc0wM'));
        $this->assertTrue($catalog->isVerifiedAthlean('vthMCtgVtFw'));

        $floor = Exercise::query()->where('name', 'Dumbbell Floor Press')->firstOrFail();
        $this->assertSame('Bx4QPVH-J1g', $floor->youtube_id);
        $this->assertSame('Colossus Fitness', $floor->channel);
        $this->assertFalse($floor->toVideoArray()['isAthlean']);

        $this->assertSame('Q8l6ykgnmPM', Exercise::query()->where('name', 'Dumbbell Pullover')->value('youtube_id'));
        $this->assertSame('awEEyL5zGvU', Exercise::query()->where('name', 'Incline Dumbbell Press')->value('youtube_id'));
        $this->assertSame('TT0ZIuESaL0', Exercise::query()->where('name', 'Incline Barbell Press')->value('youtube_id'));
        $this->assertSame('tH1C1J-0n3w', Exercise::query()->where('name', 'Opdrukken (Klassieke Push-ups)')->value('youtube_id'));
        $this->assertSame('vi1-BOcj3cQ', Exercise::query()->where('name', 'Dips')->value('youtube_id'));
        $this->assertSame('jdFzYGmvDyg', Exercise::query()->where('name', 'Bench Dips')->value('youtube_id'));
        $arnold = Exercise::query()->where('name', 'Arnold Press')->firstOrFail();
        $this->assertSame('I7LEwtBfQpc', $arnold->youtube_id);
        $this->assertSame('Colossus Fitness', $arnold->channel);
        $this->assertFalse($arnold->toVideoArray()['isAthlean']);
        $this->assertSame('U5uW6jaOiLg', Exercise::query()->where('name', 'Dumbbell Chest Flyes')->value('youtube_id'));
        $this->assertSame('6rr5p1jCZC4', Exercise::query()->where('name', 'Incline Dumbbell Flyes')->value('youtube_id'));

        $retired = require database_path('data/retired-video-ids.php');
        $assigned = Exercise::query()->pluck('youtube_id');
        foreach ($retired as $videoId) {
            $this->assertFalse($assigned->contains($videoId));
        }

        $falseAthlean = Exercise::query()->where('channel', 'like', '%ATHLEAN%')
            ->get()
            ->filter(fn (Exercise $exercise) => ! $catalog->isVerifiedAthlean((string) $exercise->youtube_id));
        $this->assertSame(0, $falseAthlean->count());

        $this->assertSame(0, $catalog->missingVideoCount());
        $this->assertGreaterThan(40, Exercise::query()->count());

        $payload = $this->getJson('/api/marker-state')->assertOk()->json('appState.exerciseVideos');
        $this->assertFalse($payload['Barbell Bench Press']['isAthlean']);
        $this->assertSame('Colossus Fitness', $payload['Barbell Bench Press']['channel']);
        $this->assertSame('U5uW6jaOiLg', $payload['Dumbbell Chest Flyes']['videoId']);
        $this->assertFalse($payload['Dumbbell Floor Press']['isAthlean']);
        $this->assertFalse($payload['Dumbbell Pullover']['isAthlean']);
        $this->assertFalse($payload['Arnold Press']['isAthlean']);

        $this->get('/beheer/oefeningen')
            ->assertOk()
            ->assertSee('ATHLEAN-X™ alleen als het kanaal klopt')
            ->assertSee('Are You Doing Dips Properly')
            ->assertDontSee('Elke rij heeft een Jeff Cavaliere / ATHLEAN-X™ form video');
    }

    public function test_program_slot_can_be_updated_from_admin(): void
    {
        app(Catalog::class)->sync();
        $slot = ProgramSlot::query()->where('slot_key', 'slot_a1')->firstOrFail();

        $this->patch('/beheer/programma/'.$slot->id, [
            'default_name' => 'Dumbbell Bench Press',
            'target_reps' => 10,
            'rest_time' => 120,
            'rest_type' => 'Compound Borst',
            'alternatives' => "Dumbbell Bench Press\nBarbell Bench Press",
        ])->assertRedirect();

        $slot->refresh();
        $this->assertSame('Dumbbell Bench Press', $slot->default_name);
        $this->assertSame(10, $slot->target_reps);
        $this->assertSame(120, $slot->rest_time);
    }

    public function test_exercise_video_can_be_updated(): void
    {
        app(Catalog::class)->sync();
        $exercise = Exercise::query()->where('name', 'Barbell Row')->firstOrFail();

        $this->patch('/beheer/oefeningen/'.$exercise->id, [
            'youtube_url' => 'https://www.youtube.com/watch?v=G8l_8chR5BE',
            'title' => 'Row form',
        ])->assertRedirect();

        $fresh = $exercise->fresh();
        $this->assertSame('G8l_8chR5BE', $fresh->youtube_id);
        $this->assertSame('Row form', $fresh->title);
        $this->assertSame('', $fresh->channel);
        $this->assertFalse($fresh->toVideoArray()['isAthlean']);

        $this->patch('/beheer/oefeningen/'.$exercise->id, [
            'youtube_url' => 'https://www.youtube.com/watch?v=vthMCtgVtFw',
            'title' => 'Official bench checklist',
        ])->assertRedirect();

        $this->assertSame('ATHLEAN-X™', $exercise->fresh()->channel);
        $this->assertTrue($exercise->fresh()->toVideoArray()['isAthlean']);
    }

    public function test_catalog_replaces_retired_compilation_videos_on_later_sync(): void
    {
        app(Catalog::class)->sync();

        $floor = Exercise::query()->where('name', 'Dumbbell Floor Press')->firstOrFail();
        $floor->update([
            'youtube_id' => 'PcThnQTTDAo',
            'title' => 'How to Increase Your Bench Press (FASTEST WAY!)',
            'channel' => 'ATHLEAN-X™',
        ]);

        (new Catalog)->sync();

        $floor->refresh();
        $this->assertSame('Bx4QPVH-J1g', $floor->youtube_id);
        $this->assertSame('Colossus Fitness', $floor->channel);
        $this->assertFalse($floor->toVideoArray()['isAthlean']);
        $this->assertNotEmpty($floor->cues);

        $bench = Exercise::query()->where('name', 'Barbell Bench Press')->firstOrFail();
        $bench->update([
            'youtube_id' => 'vthMCtgVtFw',
            'title' => 'The Official Bench Press Check List (AVOID MISTAKES!)',
            'channel' => 'ATHLEAN-X™',
        ]);

        (new Catalog)->sync();

        $bench->refresh();
        $this->assertSame('BqYsKRzc0wM', $bench->youtube_id);
        $this->assertSame('Colossus Fitness', $bench->channel);

        $bench->update(['cues' => ['Oude cue']]);

        (new Catalog)->sync();

        $bench->refresh();
        $this->assertSame('1. Zet je grip. Vuisten recht boven je ellebogen.', $bench->cues[0]);
        $this->assertStringStartsWith('Fout:', $bench->cues[3]);
    }

    public function test_preferences_can_be_updated(): void
    {
        $this->patch('/beheer/voorkeuren', [
            'overload_increment' => 2.5,
            'overload_frequency' => 'biweekly',
            'current_week' => 3,
        ])->assertRedirect();

        $this->get('/beheer/voorkeuren')
            ->assertOk()
            ->assertSee('2.5')
            ->assertSee('biweekly');
    }

    public function test_all_admin_edit_pages_render_with_current_recovery_rules(): void
    {
        $this->get('/beheer/programma')->assertOk()->assertSee('Push/Pull-programma');
        $this->get('/beheer/oefeningen')->assertOk()->assertSee('Video wijzigen');
        $this->get('/beheer/voorkeuren')->assertOk()->assertSee('max="7"', false)->assertSee('Herstel & deload', false)->assertDontSee('elke overload-week +kg');
        $this->get('/beheer/regels')->assertOk()->assertSee('60%')->assertSee('80%')->assertSee('geen dubbele gewichtsstap');
    }

    public function test_admin_cannot_select_a_week_outside_the_current_period(): void
    {
        $this->patch('/beheer/voorkeuren', ['overload_increment' => 2, 'overload_frequency' => 'weekly', 'current_week' => 8])
            ->assertSessionHasErrors('current_week');
    }

    public function test_applying_program_preserves_logged_sessions_and_manual_input(): void
    {
        $cycle = app(CycleFactory::class)->ensureCurrent();
        $program = ProgramSlot::query()->where('slot_key', 'slot_a1')->firstOrFail();
        $program->update(['default_name' => 'Dumbbell Bench Press', 'target_reps' => 10]);
        $sessions = $cycle->sessions()->where('week', 1)->with('slots.sets')->get()->keyBy('day');
        $logged = $sessions['mon']->slots->firstWhere('slot_key', 'slot_a1');
        $manual = $sessions['thu']->slots->firstWhere('slot_key', 'slot_a1');
        $originalName = $logged->selected_name;
        $logged->sets[0]->update(['weight' => '20', 'reps' => '8', 'completed' => true]);
        $manual->sets[0]->update(['weight' => '17', 'input_fields' => ['weight' => true]]);
        $untouched = $cycle->sessions()->where('week', 2)->where('day', 'mon')->firstOrFail()->slots()->where('slot_key', 'slot_a1')->with('sets')->firstOrFail();
        $untouched->update(['progression_plan' => ['weight' => 25, 'reps' => 8]]);
        $untouched->sets[0]->update(['weight' => '25']);

        $this->post('/beheer/programma/'.$program->id.'/toepassen')->assertRedirect();

        $this->assertSame($originalName, $logged->fresh()->selected_name);
        $this->assertSame('20', $logged->sets[0]->fresh()->weight);
        $this->assertSame('17', $manual->sets[0]->fresh()->weight);
        $this->assertSame($originalName, $manual->fresh()->selected_name);
        $this->assertSame('Dumbbell Bench Press', $untouched->fresh()->selected_name);
        $this->assertNull($untouched->fresh()->progression_plan);
        $this->assertSame('', $untouched->sets[0]->fresh()->weight);
    }
}
