<?php

namespace Tests\Feature;

use App\Models\AcademyActivity;
use App\Models\AcademyDocumentChecklist;
use App\Models\AcademyLibraryItem;
use App\Models\AcademyLearnerFlag;
use App\Models\AcademyTwg;
use App\Models\AppSetting;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\FinalResult;
use App\Models\Judge;
use App\Models\LearnerContestant;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AcademyTest extends TestCase
{
    use RefreshDatabase;

    public function test_judge_accounts_automatically_appear_as_external_speakers(): void
    {
        foreach (['super_admin', 'judge'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $existing = User::factory()->create(['name' => 'Existing Judge']);
        $existing->assignRole('judge');
        Judge::create(['user_id' => $existing->id, 'name' => $existing->name]);
        $this->actingAs($admin)->post(route('admin.settings.users.store'), [
            'name' => 'New Judge', 'email' => 'new-judge@example.test',
            'password' => 'password123', 'password_confirmation' => 'password123', 'roles' => ['judge'],
        ])->assertSessionHasNoErrors();
        $new = User::where('email', 'new-judge@example.test')->firstOrFail();
        $activity = AcademyActivity::create(['name' => 'Academy Workshop', 'venue' => 'Hall', 'start_date' => '2026-12-19', 'end_date' => '2026-12-19']);
        $page = $this->get(route('academy.activities.show', $activity))->assertOk()
            ->assertSee('JUDGE, EXISTING')->assertSee('JUDGE, NEW')->assertSee('Resource Speaker (External)');
        $rows = $page->viewData('rows');
        $this->assertSame(2, $rows->where('participant_type', 'speaker_external')->count());
        $this->get(route('academy.registrar.index', ['filters' => ['participant_type' => 'speaker_external']]))
            ->assertSee('JUDGE, NEW')->assertSee('JUDGE, EXISTING');
        $this->get(route('academy.registrar.id-cards'))->assertSee('JUDGE, NEW')->assertSee('Resource Speaker (External)');
        $this->post(route('academy.activities.attendance', $activity), [
            'date' => '2026-12-19', 'fingerprint' => $page->viewData('fingerprint'), 'enhanced' => 1,
            'present' => json_encode($rows->pluck('participant_key')->all()),
        ])->assertSessionHasNoErrors();
        $this->post(route('academy.certificates.activity.print', $activity), [
            'wording' => 'Participation in', 'signatory_name' => 'Director', 'signatory_title' => 'Director',
        ])->assertOk()->assertSee('JUDGE, NEW')->assertSee('as Resource Speaker (External)');
        $new->removeRole('judge');
        $this->get(route('academy.activities.show', $activity))->assertDontSee('JUDGE, NEW')->assertSee('JUDGE, EXISTING');
    }

    public function test_academy_library_authorizes_uploads_and_restricts_outputs_to_first_place(): void
    {
        Storage::fake('local');
        foreach (['registrar', 'judge'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'individual']), 'category')->create();
        $division = Division::factory()->create();
        $winner = Contestant::factory()->for($contest)->for($division)->create(['full_name' => 'First Winner']);
        $second = Contestant::factory()->for($contest)->for($division)->create(['full_name' => 'Second Winner']);
        foreach ([[$winner, 1], [$second, 2]] as [$entry, $rank]) {
            FinalResult::create(['contest_id' => $contest->id, 'contestant_id' => $entry->id, 'final_rank' => $rank, 'is_disqualified' => false]);
        }
        $this->get(route('academy.library.index'))->assertRedirect(route('login'));
        $this->actingAs($judge)->get(route('academy.library.index'))->assertForbidden();
        $this->actingAs($registrar)->get(route('academy.library.index'))->assertOk()
            ->assertSee('First Winner')->assertDontSee('Second Winner')->assertSee('not operational or verified');
        $this->post(route('academy.library.store'), [
            'kind' => 'winner', 'title' => 'Invalid', 'contestant_id' => $second->id, 'file' => UploadedFile::fake()->create('output.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('contestant_id');
        $this->post(route('academy.library.store'), [
            'kind' => 'resource', 'title' => 'Writing guide', 'file' => UploadedFile::fake()->create('guide.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->post(route('academy.library.store'), [
            'kind' => 'winner', 'title' => 'Winning story', 'contestant_id' => $winner->id, 'file' => UploadedFile::fake()->image('winner.png'),
        ])->assertSessionHasNoErrors();
        $item = AcademyLibraryItem::where('title', 'Winning story')->firstOrFail();
        Storage::disk('local')->assertExists($item->path);
        $this->get(route('academy.library.index'))->assertSee('Writing guide')->assertSee('Winning story');
        $this->get(route('academy.library.download', $item))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($judge)->get(route('academy.library.download', $item))->assertForbidden();
    }

    public function test_local_ai_analysis_requires_human_review_and_preserves_old_results_on_failure(): void
    {
        Storage::fake('local');
        Role::findOrCreate('registrar', 'web');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $this->actingAs($registrar)->post(route('academy.library.store'), [
            'kind' => 'score_sheet', 'title' => 'Judge sheet', 'file' => UploadedFile::fake()->image('sheet.png'),
        ])->assertSessionHasNoErrors();
        $item = AcademyLibraryItem::where('title', 'Judge sheet')->firstOrFail();
        $transactionLevel = DB::transactionLevel();
        Http::preventStrayRequests();
        Http::fake([
            '127.0.0.1:11434/api/tags' => Http::sequence()
                ->push(['models' => [['name' => 'glm-ocr:latest'], ['name' => 'qwen2.5vl:7b']]])
                ->push(['models' => []]),
            '127.0.0.1:11434/api/generate' => function () use ($transactionLevel) {
                $this->assertSame($transactionLevel, DB::transactionLevel());

                return Http::response(['response' => 'Code 17, score unclear']);
            },
            '127.0.0.1:11434/api/chat' => Http::response(['message' => ['content' => json_encode([
                'fields' => [['label' => 'Score', 'value' => 'unclear', 'uncertain' => true]],
                'assessment' => 'Review the handwritten value.',
            ])]]),
        ]);
        $this->post(route('academy.library.inspect', $item))->assertSessionHasNoErrors();
        $analysis = $item->fresh()->analysis;
        $this->assertTrue($analysis['review_required']);
        $this->assertTrue($analysis['pages'][0]['fields'][0]['uncertain']);
        $this->get(route('academy.library.index'))->assertSee('human review required')->assertSee('(uncertain)')->assertSee('Code 17');
        $this->get(route('academy.library.page', [$item, 1]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('academy.library.page', [$item, 2]))->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'analyzed_academy_library_item', 'model_id' => (string) $item->id]);
        $this->post(route('academy.library.inspect', $item))->assertSessionHasErrors('analysis');
        $this->assertSame($analysis, $item->fresh()->analysis);
        Storage::disk('local')->assertExists($analysis['pages'][0]['path']);
    }

    public function test_learning_resources_support_document_uploads_and_optional_image_analysis(): void
    {
        Storage::fake('local');
        Role::findOrCreate('registrar', 'web');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $this->actingAs($registrar);

        foreach ([
            ['notes.txt', 'text/plain'],
            ['guide.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        ] as [$name, $mime]) {
            $this->post(route('academy.library.store'), [
                'kind' => 'resource', 'title' => $name, 'file' => UploadedFile::fake()->create($name, 1, $mime),
            ])->assertSessionHasNoErrors();
        }
        $text = AcademyLibraryItem::where('title', 'notes.txt')->firstOrFail();
        $this->post(route('academy.library.inspect', $text))
            ->assertSessionHasErrors(['analysis' => 'Local processing failed. Local AI analysis currently supports PDF, PNG and JPEG files only. No official scores were changed.']);
        $this->assertNull($text->fresh()->analysis);

        $this->post(route('academy.library.store'), [
            'kind' => 'resource', 'title' => 'Image guide', 'file' => UploadedFile::fake()->image('guide.png'),
        ])->assertSessionHasNoErrors();
        $image = AcademyLibraryItem::where('title', 'Image guide')->firstOrFail();
        Http::preventStrayRequests();
        Http::fake([
            '127.0.0.1:11434/api/tags' => Http::response(['models' => [['name' => 'glm-ocr:latest'], ['name' => 'qwen2.5vl:7b']]]),
            '127.0.0.1:11434/api/generate' => Http::response(['response' => 'Writing guide']),
            '127.0.0.1:11434/api/chat' => Http::response(['message' => ['content' => '{"fields":[],"assessment":"Review this guide."}']]),
        ]);
        $this->post(route('academy.library.inspect', $image))->assertSessionHasNoErrors();
        $this->assertTrue($image->fresh()->analysis['review_required']);
        $this->get(route('academy.library.index'))->assertSee('Local AI analysis for DOCX and TXT is not available.')
            ->assertSee('Review this guide.');
    }

    public function test_pdf_conversion_processes_every_page_with_page_references(): void
    {
        $finder = new \Symfony\Component\Process\ExecutableFinder;
        if (! $finder->find('pdfinfo') || ! $finder->find('pdftoppm')) {
            $this->markTestSkipped('Poppler is not installed on PATH.');
        }
        Storage::fake('local');
        Role::findOrCreate('registrar', 'web');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>Judge One Score 9</p><div style="page-break-before: always">Judge Two Score 8</div>')->output();
        Storage::disk('local')->put('academy-library/sample.pdf', $pdf);
        $item = AcademyLibraryItem::create(['kind' => 'score_sheet', 'title' => 'Synthetic score sheet', 'path' => 'academy-library/sample.pdf', 'uploaded_by' => $registrar->id]);
        Http::preventStrayRequests();
        Http::fake([
            '127.0.0.1:11434/api/tags' => Http::response(['models' => [['name' => 'glm-ocr:latest'], ['name' => 'qwen2.5vl:7b']]]),
            '127.0.0.1:11434/api/generate' => Http::sequence()->push(['response' => 'Page one'])->push(['response' => 'Page two']),
            '127.0.0.1:11434/api/chat' => Http::sequence()
                ->push(['message' => ['content' => '{"fields":[],"assessment":"Review page one"}']])
                ->push(['message' => ['content' => '{"fields":[],"assessment":"Review page two"}']]),
        ]);
        $this->actingAs($registrar)->post(route('academy.library.inspect', $item))->assertSessionHasNoErrors();
        $pages = $item->fresh()->analysis['pages'];
        $this->assertSame([1, 2], array_column($pages, 'page'));
        $this->assertSame(['Page one', 'Page two'], array_column($pages, 'transcription'));
        Storage::disk('local')->assertExists($pages[0]['path']);
        Storage::disk('local')->assertExists($pages[1]['path']);
    }

    public function test_activity_attendance_sheet_uses_that_activitys_current_roster(): void
    {
        foreach (['registrar', 'judge'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        $first = AcademyActivity::create(['name' => 'Cliniquing', 'venue' => 'Butuan', 'start_date' => '2026-12-19', 'end_date' => '2026-12-20']);
        $other = AcademyActivity::create(['name' => 'Seminar', 'venue' => 'Hall', 'start_date' => '2026-12-19', 'end_date' => '2026-12-20']);
        $twg = AcademyTwg::create(['name' => 'First Attendee']);
        $second = AcademyTwg::create(['name' => 'Second Attendee']);
        $sheet = route('academy.activities.attendance-sheet', ['activity' => $first, 'date' => '2026-12-20']);

        $this->get($sheet)->assertRedirect(route('login'));
        $this->actingAs($judge)->get($sheet)->assertForbidden();
        $this->actingAs($registrar)->get(route('academy.registrar.index'))->assertDontSee('Preview attendance sheet');
        $this->get(route('academy.activities.show', ['activity' => $first, 'date' => '2026-12-20']))
            ->assertSee('Preview attendance sheet')->assertSee(route('academy.activities.attendance-sheet', $first));
        $response = $this->get($sheet)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Cliniquing')->assertSee('Butuan')->assertSee('December 20, 2026')
            ->assertSee('ATTENDEE, FIRST')->assertSee('ATTENDEE, SECOND')->assertSee('Time In')->assertSee('Time Out');
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(10, $xpath->query('//table/thead/tr/th')->length);
        $this->assertSame(10, $xpath->query('//table/tbody/tr[1]/td')->length);
        $this->get(route('academy.activities.attendance-sheet', ['activity' => $first, 'date' => '2026-12-21']))->assertSessionHasErrors('date');

        $this->post(route('academy.activities.exclude', $first), ['participant_key' => 'twg:'.$twg->id])->assertSessionHasNoErrors();
        $this->get($sheet)->assertDontSee('ATTENDEE, FIRST')->assertSee('ATTENDEE, SECOND');
        $this->get(route('academy.activities.attendance-sheet', ['activity' => $other, 'date' => '2026-12-20']))->assertSee('ATTENDEE, FIRST');
        $this->post(route('academy.activities.exclude', $first), ['participant_key' => 'twg:'.$second->id])->assertSessionHasNoErrors();
        $this->get($sheet)->assertSee('No attendees in this activity.')->assertSee('colspan="10"', false);
        $this->post(route('academy.activities.restore', $first), ['participant_key' => 'twg:'.$twg->id])->assertSessionHasNoErrors();
        $this->get($sheet)->assertSee('ATTENDEE, FIRST')->assertDontSee('ATTENDEE, SECOND');
    }

    public function test_meal_attendance_sheet_has_one_signature_per_attendee_each_activity_day(): void
    {
        foreach (['registrar', 'RTWG_admin'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $otherUser = User::factory()->create();
        $otherUser->assignRole('RTWG_admin');
        $activity = AcademyActivity::create(['name' => 'Workshop', 'venue' => 'Hall', 'start_date' => '2026-12-19', 'end_date' => '2026-12-21']);
        $singleDay = AcademyActivity::create(['name' => 'Seminar', 'venue' => 'Hall', 'start_date' => '2026-12-19', 'end_date' => '2026-12-19']);
        $included = AcademyTwg::create(['name' => 'First Attendee']);
        $excluded = AcademyTwg::create(['name' => 'Second Attendee']);
        $sheet = route('academy.activities.meal-attendance-sheet', $activity);

        $this->get($sheet)->assertRedirect(route('login'));
        $this->actingAs($otherUser)->get($sheet)->assertForbidden();
        $this->actingAs($registrar)->get(route('academy.activities.show', $activity))
            ->assertSee('Preview meal attendance sheet')->assertSee($sheet)
            ->assertSee('value="day_1"', false)->assertSee('value="day_2"', false)->assertSee('value="day_3"', false)
            ->assertDontSee('value="day_4"', false);
        $this->post(route('academy.activities.exclude', $activity), ['participant_key' => 'twg:'.$excluded->id])->assertSessionHasNoErrors();
        $response = $this->get($sheet)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Workshop')->assertSee('Hall')->assertSee('Day 1')->assertSee('Day 2')->assertSee('Day 3')
            ->assertSee('December 19, 2026')->assertSee('December 20, 2026')->assertSee('December 21, 2026')
            ->assertSee('ATTENDEE, FIRST')->assertDontSee('ATTENDEE, SECOND')->assertDontSee('Time In');
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//table')->length);
        $this->assertSame(3, $xpath->query('//table/thead/tr/th[contains(@class, "signature")]')->length);
        $this->assertSame(1, $xpath->query('//table/tbody/tr')->length);
        $this->assertSame(10, $xpath->query('//table/tbody/tr/td')->length);
        $this->assertSame(3, $xpath->query('//table/tbody/tr/td[position() >= 8 and not(normalize-space())]')->length);
        $this->assertDatabaseCount('academy_activity_attendances', 0);

        $this->get(route('academy.activities.meal-attendance-sheet', $singleDay))
            ->assertSee('Day 1')->assertDontSee('Day 2')->assertSee('ATTENDEE, SECOND');
        $longActivity = AcademyActivity::create(['name' => 'Long activity', 'venue' => 'Hall', 'start_date' => '2026-12-30', 'end_date' => '2027-01-03']);
        $longResponse = $this->get(route('academy.activities.meal-attendance-sheet', $longActivity))
            ->assertSee('Day 5 (January 3, 2027)')->assertDontSee('Day 6');
        @$document->loadHTML($longResponse->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(5, $xpath->query('//table/thead/tr/th[contains(@class, "signature")]')->length);
        $this->assertSame(2, $xpath->query('//table/tbody/tr')->length);
        $this->assertSame(10, $xpath->query('//table/tbody/tr/td[position() >= 8 and not(normalize-space())]')->length);
        $this->post(route('academy.activities.exclude', $activity), ['participant_key' => 'twg:'.$included->id])->assertSessionHasNoErrors();
        $this->get($sheet)->assertSee('No attendees in this activity.');
    }

    public function test_activity_attendance_sheets_print_only_selected_columns(): void
    {
        $registrar = User::factory()->create();
        $registrar->assignRole(Role::findOrCreate('registrar', 'web'));
        $activity = AcademyActivity::create(['name' => 'Workshop', 'venue' => 'Hall', 'start_date' => '2026-12-19', 'end_date' => '2026-12-21']);
        $twg = AcademyTwg::create(['name' => 'First Attendee', 'school_office' => 'School A']);
        $this->actingAs($registrar)->get(route('academy.activities.show', $activity))
            ->assertSee('Choose daily attendance columns')->assertSee('Choose meal attendance columns')
            ->assertSee('name="columns[]"', false);
        $daily = route('academy.activities.attendance-sheet', $activity);
        $meal = route('academy.activities.meal-attendance-sheet', $activity);
        $selection = ['select_columns' => 1, 'columns' => ['signature', 'name']];
        $response = $this->get($daily.'?'.http_build_query($selection + ['date' => '2026-12-19']))
            ->assertOk()->assertSee('ATTENDEE, FIRST')->assertDontSee('School A');
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(2, $xpath->query('//table/thead/tr/th')->length);
        $this->assertSame('Complete Name (Last Name, First Name)', trim($xpath->query('//table/thead/tr/th')->item(0)->textContent));
        $this->assertSame('Signature', trim($xpath->query('//table/thead/tr/th')->item(1)->textContent));
        $this->assertSame(2, $xpath->query('//table/tbody/tr/td')->length);

        $mealSelection = ['select_columns' => 1, 'columns' => ['day_2', 'name']];
        $response = $this->get($meal.'?'.http_build_query($mealSelection))->assertOk()->assertDontSee('School A')
            ->assertSee('Day 2 (December 20, 2026)')->assertDontSee('Day 1 (December 19, 2026)')->assertDontSee('Day 3 (December 21, 2026)');
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(2, $xpath->query('//table/thead/tr/th')->length);
        $this->assertSame(2, $xpath->query('//table/tbody/tr/td')->length);
        $this->assertSame(1, $xpath->query('//table/tbody/tr/td[1][contains(., "ATTENDEE, FIRST")]')->length);
        $this->get($meal.'?'.http_build_query($selection))->assertOk()
            ->assertSee('Day 1 (December 19, 2026)')->assertSee('Day 2 (December 20, 2026)')->assertSee('Day 3 (December 21, 2026)');

        $this->from(route('academy.activities.show', $activity))
            ->get($daily.'?date=2026-12-19&select_columns=1')->assertSessionHasErrors('columns');
        $this->get($meal.'?select_columns=1')->assertSessionHasErrors('columns');
        $this->get($meal.'?'.http_build_query(['columns' => ['time_in']]))->assertSessionHasErrors('columns.0');
        $this->get($meal.'?'.http_build_query(['columns' => ['day_4']]))->assertSessionHasErrors('columns.0');
        $this->post(route('academy.activities.exclude', $activity), ['participant_key' => 'twg:'.$twg->id])->assertSessionHasNoErrors();
        $this->get($meal.'?'.http_build_query($mealSelection))->assertSee('colspan="2"', false);
    }

    public function test_meal_sheet_includes_only_the_chosen_number_of_current_participants(): void
    {
        foreach (['registrar', 'RTWG_admin'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $otherUser = User::factory()->create();
        $otherUser->assignRole('RTWG_admin');
        $activity = AcademyActivity::create(['name' => 'Workshop', 'venue' => 'Hall', 'start_date' => '2026-12-19', 'end_date' => '2026-12-21']);
        $first = AcademyTwg::create(['name' => 'First Attendee']);
        $second = AcademyTwg::create(['name' => 'Second Attendee']);
        $third = AcademyTwg::create(['name' => 'Third Attendee']);
        $url = route('academy.activities.meal-attendance-sheet', $activity);
        $payload = [
            'participant_count' => 2,
            'participants' => ['twg:'.$third->id, 'twg:'.$first->id],
            'select_columns' => 1,
            'columns' => ['name', 'day_1', 'day_3'],
        ];

        $this->post($url, $payload)->assertRedirect(route('login'));
        $this->actingAs($otherUser)->post($url, $payload)->assertForbidden();
        $this->actingAs($registrar)->get(route('academy.activities.show', $activity))
            ->assertSee('Number of participants')->assertSee('Select exactly that many participants')
            ->assertSee('name="participant_count"', false)->assertSee('name="participants[]"', false);
        $response = $this->post($url, $payload)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Participants: 2')->assertSeeInOrder(['ATTENDEE, FIRST', 'ATTENDEE, THIRD'])
            ->assertDontSee('ATTENDEE, SECOND')->assertSee('Day 1')->assertDontSee('Day 2')->assertSee('Day 3');
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(2, $xpath->query('//table/tbody/tr')->length);
        $this->assertSame(3, $xpath->query('//table/thead/tr/th')->length);
        $this->assertDatabaseCount('academy_activity_attendances', 0);
        $jsonPayload = $payload;
        unset($jsonPayload['participants']);
        $jsonPayload['participants_json'] = json_encode($payload['participants']);
        $this->post($url, $jsonPayload)->assertOk()
            ->assertSee('ATTENDEE, FIRST')->assertSee('ATTENDEE, THIRD')->assertDontSee('ATTENDEE, SECOND');
        $this->get($url)->assertSee('ATTENDEE, FIRST')->assertSee('ATTENDEE, SECOND')->assertSee('ATTENDEE, THIRD');
        $this->post($url, ['participant_count' => 0])->assertOk()
            ->assertSee('Participants: 0')->assertSee('No participants selected for this sheet.')->assertDontSee('ATTENDEE, FIRST');

        $this->post($url, ['participant_count' => 1, 'participants' => $payload['participants']])->assertSessionHasErrors('participants');
        $this->post($url, ['participants' => ['twg:'.$first->id]])->assertSessionHasErrors('participant_count');
        $this->post($url, ['participant_count' => -1])->assertSessionHasErrors('participant_count');
        $this->post($url, ['participant_count' => 4])->assertSessionHasErrors('participant_count');
        $this->post($url, ['participant_count' => 2, 'participants' => ['twg:'.$first->id, 'twg:'.$first->id]])->assertSessionHasErrors('participants.0');
        $this->post($url, ['participant_count' => 1, 'participants_json' => '{'])->assertSessionHasErrors('participants');
        $this->post($url, ['participant_count' => 1, 'participants_json' => '[]', 'participants' => ['twg:'.$first->id]])->assertSessionHasErrors('participants');
        $this->post($url, ['participant_count' => 1, 'participants' => ['twg:999999']])->assertSessionHasErrors('participants');
        $this->post(route('academy.activities.exclude', $activity), ['participant_key' => 'twg:'.$second->id])->assertSessionHasNoErrors();
        $this->post($url, ['participant_count' => 1, 'participants' => ['twg:'.$second->id]])->assertSessionHasErrors('participants');
        $this->get(route('academy.activities.show', $activity))->assertDontSee('name="participants[]" value="twg:'.$second->id.'"', false);
    }

    public function test_meal_selection_is_restored_after_a_validation_error(): void
    {
        $registrar = User::factory()->create();
        $registrar->assignRole(Role::findOrCreate('registrar', 'web'));
        $activity = AcademyActivity::create(['name' => 'Workshop', 'venue' => 'Hall', 'start_date' => '2026-12-19', 'end_date' => '2026-12-21']);
        $first = AcademyTwg::create(['name' => 'First Attendee']);
        $second = AcademyTwg::create(['name' => 'Second Attendee']);
        AcademyTwg::create(['name' => 'Third Attendee']);
        $page = route('academy.activities.show', $activity);
        $this->actingAs($registrar)->from($page)->post(route('academy.activities.meal-attendance-sheet', $activity), [
            '_meal_selection' => '1',
            'participant_count' => 1,
            'participants_json' => json_encode(['twg:'.$first->id, 'twg:'.$second->id]),
            'select_columns' => 1,
            'columns' => ['name', 'day_1', 'day_3'],
        ])->assertSessionHasErrors('participants');
        $form = $this->get($page)->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($form->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(2, $xpath->query('//input[@name="participants[]" and @checked]')->length);
        $this->assertSame(3, $xpath->query('//form[input[@name="_meal_selection"]]//input[@name="columns[]" and @checked]')->length);
    }

    public function test_activity_attendance_certificates_and_activity_specific_roster(): void
    {
        foreach (['super_admin', 'registrar', 'judge'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        $category = ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']);
        $contest = Contest::factory()->for($category, 'category')->create();
        $learner = Contestant::factory()->for($contest)->for(Division::factory()->create())->create([
            'full_name' => 'Alice Learner', 'school' => 'School', 'coach' => 'Ann Coach',
        ]);
        FinalResult::create(['contest_id' => $contest->id, 'contestant_id' => $learner->id, 'rank_sum' => 1, 'final_rank' => 1, 'is_disqualified' => false]);
        $twg = AcademyTwg::create(['name' => 'Employee Person']);
        $create = ['name' => 'Enhancement cliniquing', 'venue' => 'Butuan', 'start_date' => '2026-12-19', 'end_date' => '2026-12-20'];
        $this->get(route('academy.activities.index'))->assertRedirect(route('login'));
        $this->actingAs($judge)->post(route('academy.activities.store'), $create)->assertForbidden();
        $this->actingAs($registrar)->post(route('academy.activities.store'), [...$create, 'end_date' => '2026-12-18'])->assertSessionHasErrors('end_date');
        $this->post(route('academy.activities.store'), $create)->assertSessionHasNoErrors();
        $activity = AcademyActivity::where('name', 'Enhancement cliniquing')->firstOrFail();
        $this->post(route('academy.activities.store'), [...$create, 'name' => 'Other seminar'])->assertSessionHasNoErrors();
        $other = AcademyActivity::where('name', 'Other seminar')->firstOrFail();
        $this->post(route('academy.activities.current', $activity))->assertSessionHasNoErrors();
        $this->get(route('academy.activities.index'))->assertSee('Enhancement cliniquing')->assertSee('(current)');

        $show = route('academy.activities.show', ['activity' => $activity, 'date' => '2026-12-19']);
        $response = $this->get($show)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Select all attendees for this day')->assertSee('LEARNER, ALICE')
            ->assertSee('COACH, ANN')->assertSee('PERSON, EMPLOYEE')->assertSee('Not marked');
        $rows = $response->viewData('rows');
        $learnerKey = $rows->firstWhere('participant_type', 'learner')['participant_key'];
        $coachKey = $rows->firstWhere('participant_type', 'coach')['participant_key'];
        $twgKey = 'twg:'.$twg->id;
        $fingerprint = $response->viewData('fingerprint');
        $this->actingAs($admin)->get(route('academy.certificates.activity', $activity))->assertSee('0 eligible attendees');
        $certificate = ['wording' => 'For participation in', 'signatory_name' => 'Director', 'signatory_title' => 'Regional Director'];
        $this->post(route('academy.certificates.activity.print', $activity), $certificate)->assertSessionHasErrors('participants');
        $this->actingAs($registrar)->get(route('academy.certificates.activity', $activity))->assertForbidden();
        $save = route('academy.activities.attendance', $activity);
        $base = ['date' => '2026-12-19', 'fingerprint' => $fingerprint, 'enhanced' => 1];
        $this->post($save, [...$base, 'present' => 'invalid'])->assertSessionHasErrors('present');
        $this->post($save, [...$base, 'present' => json_encode(['invalid'])])->assertSessionHasErrors('attendance');
        $this->post($save, [...$base, 'date' => '2026-12-21', 'present' => '[]'])->assertSessionHasErrors('date');
        $this->post($save, [...$base, 'present' => '[]', 'enhanced' => 0])->assertSessionHasErrors('enhanced');

        $late = AcademyTwg::create(['name' => 'Late Enrollee']);
        $this->post($save, [...$base, 'present' => '[]'])->assertSessionHasErrors('attendance');
        $response = $this->get($show)->assertOk()->assertSee('ENROLLEE, LATE');
        $fingerprint = $response->viewData('fingerprint');
        $this->post($save, [...$base, 'fingerprint' => $fingerprint, 'present' => json_encode([$learnerKey, $coachKey, $twgKey, 'twg:'.$late->id])])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('academy_activity_attendances', ['activity_id' => $activity->id, 'date' => '2026-12-19', 'participant_key' => $twgKey, 'present' => true]);
        $this->actingAs($admin)->get(route('academy.certificates.activity', $activity))->assertSee('0 eligible attendees');
        $this->actingAs($registrar);
        $this->post($save, [...$base, 'date' => '2026-12-20', 'fingerprint' => $fingerprint, 'present' => json_encode([$learnerKey, $coachKey, $twgKey])])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('academy_activity_attendances', ['activity_id' => $activity->id, 'date' => '2026-12-20', 'participant_key' => 'twg:'.$late->id, 'present' => false]);
        $this->get(route('academy.activities.show', ['activity' => $activity, 'date' => '2026-12-20']))->assertSee('Absent')->assertSee('Present');
        $this->actingAs($admin)->get(route('academy.certificates.activity', $activity))->assertSee('3 eligible attendees')->assertDontSee('ENROLLEE, LATE');
        $response = $this->post(route('academy.certificates.activity.print', $activity), $certificate)->assertOk()
            ->assertSee('LEARNER, ALICE')->assertSee('COACH, ANN')->assertSee('PERSON, EMPLOYEE')->assertDontSee('ENROLLEE, LATE')
            ->assertSee('as Learner, held at Butuan')->assertSee('as Coach, held at Butuan')
            ->assertSee('as Academy TWG, held at Butuan')
            ->assertSee('December 19, 2026')->assertSee('December 20, 2026');
        $this->assertSame(3, substr_count($response->getContent(), 'class="certificate"'));

        $this->actingAs($registrar)->post(route('academy.activities.exclude', $activity), ['participant_key' => $coachKey])->assertSessionHasNoErrors();
        $otherResponse = $this->get(route('academy.activities.show', $other))->assertSee('COACH, ANN');
        $this->post(route('academy.activities.attendance', $other), [
            'date' => '2026-12-19', 'fingerprint' => $otherResponse->viewData('fingerprint'), 'present' => '[]', 'enhanced' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('academy_activity_attendances', ['activity_id' => $other->id, 'date' => '2026-12-19', 'participant_key' => $coachKey, 'present' => false]);
        $this->actingAs($admin)->get(route('academy.certificates.activity', $activity))->assertSee('2 eligible attendees')->assertDontSee('COACH, ANN');
        $this->actingAs($registrar)->post(route('academy.activities.restore', $activity), ['participant_key' => $coachKey])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('academy.certificates.activity', $activity))->assertSee('3 eligible attendees')->assertSee('COACH, ANN');
        $this->assertDatabaseHas('audit_logs', ['action' => 'saved_academy_attendance', 'model_id' => (string) $activity->id]);
    }

    public function test_registrar_filters_checklists_and_id_cards_use_the_same_participant_roster(): void
    {
        foreach (['registrar', 'judge'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        $firstDivision = Division::factory()->create(['code' => 'ADN']);
        $secondDivision = Division::factory()->create(['code' => 'ADS']);
        $news = ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']);
        $broadcast = ContestCategory::factory()->create(['type' => 'group', 'name' => 'Radio Script Writing & Broadcasting']);
        $individual = Contest::factory()->for($news, 'category')->create(['level' => 'Elementary', 'language' => 'English']);
        $group = Contest::factory()->for($broadcast, 'category')->create(['level' => 'Elementary', 'language' => 'Filipino']);
        $learner = LearnerContestant::create(['full_name' => 'Jane Cruz', 'lrn' => '001234567890']);
        $person = Contestant::factory()->for($individual)->for($firstDivision)->create([
            'full_name' => 'Jane Cruz', 'school' => 'Shared School', 'coach' => 'Shared Coach', 'learner_contestant_id' => $learner->id,
        ]);
        $team = Contestant::factory()->for($group)->for($firstDivision)->create([
            'school' => 'Shared School', 'coach' => 'Shared Coach',
        ]);
        TeamMember::factory()->for($team, 'contestant')->create([
            'name' => 'Group Member', 'role' => 'Anchor', 'is_in_enhancement_cliniquing' => true,
        ]);
        TeamMember::factory()->for($team, 'contestant')->create([
            'name' => 'Jane Cruz', 'role' => 'Writer', 'learner_contestant_id' => $learner->id, 'is_in_enhancement_cliniquing' => true,
        ]);
        foreach ([$person, $team] as $entry) {
            FinalResult::create(['contest_id' => $entry->contest_id, 'contestant_id' => $entry->id, 'rank_sum' => 1, 'final_rank' => 1]);
        }
        $twg = AcademyTwg::create(['name' => 'Twg Person', 'division_id' => $secondDivision->id, 'employee_number' => '0012']);
        AcademyDocumentChecklist::create(['participant_key' => 'learner:'.$learner->id, 'authority_to_travel' => true, 'legal_basis' => true]);
        AcademyDocumentChecklist::create(['participant_key' => 'twg:'.$twg->id, 'authority_to_travel' => true, 'legal_basis' => false]);
        $url = route('academy.registrar.index');
        $this->actingAs($judge)->get($url)->assertForbidden();
        $this->actingAs($registrar)->get(route('academy.index'))->assertSee('Print Academy ID cards');
        $response = $this->get(route('academy.registrar.index', ['filters' => ['category_id' => $broadcast->id, 'participant_type' => 'coach']]))->assertOk();
        $this->assertSame(['COACH, SHARED'], $response->viewData('participants')->pluck('name')->all());
        $this->assertCount(0, $response->viewData('twgs'));
        $response = $this->get(route('academy.registrar.index', ['filters' => ['name' => 'Jane Cruz', 'document_status' => 'complete']]))->assertOk();
        $this->assertSame(['CRUZ, JANE'], $response->viewData('participants')->pluck('name')->all());
        $response = $this->get(route('academy.registrar.index', ['filters' => ['division_id' => $secondDivision->id, 'document_status' => 'missing_legal']]))->assertOk();
        $this->assertSame(['PERSON, TWG'], $response->viewData('participants')->pluck('name')->all());
        $this->assertCount(1, $response->viewData('twgs'));
        $filters = ['participant_type' => 'twg', 'division_id' => $secondDivision->id];
        $this->post(route('academy.registrar.checklist.update'), [
            'participant_key' => 'twg:'.$twg->id, 'authority_to_travel' => 1, 'legal_basis' => 1, 'filters' => $filters,
        ])->assertRedirect(route('academy.registrar.index', ['filters' => $filters]));
        $this->get(route('academy.registrar.index', ['filters' => ['document_status' => 'complete']]))
            ->assertViewHas('participants', fn ($list): bool => $list->count() === 2);

        $cardsUrl = route('academy.registrar.id-cards');
        $this->actingAs($judge)->get($cardsUrl)->assertForbidden();
        $response = $this->actingAs($registrar)->get(route('academy.registrar.id-cards', ['filters' => ['category_id' => $broadcast->id, 'participant_type' => 'coach']]))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('Caraga Regional Journalism Academy')
            ->assertSee('COACH, SHARED')->assertSee('NWEE, RSWBEF')->assertDontSee('MEMBER, GROUP');
        $this->assertCount(1, $response->viewData('cards'));
        $this->assertStringStartsWith('CRJA-', $response->viewData('cards')[0]['identifier']);
        $allCards = $this->get($cardsUrl)->assertOk()->viewData('cards');
        $this->assertCount(1, $allCards->where('name', 'CRUZ, JANE'));
        $this->assertSame('NWEE, RSWBEF', $allCards->firstWhere('name', 'CRUZ, JANE')['codes']);
        $response = $this->post($cardsUrl, ['internal_speakers' => "Speaker One\nSpeaker Two", 'external_speakers' => 'Speaker Three', 'filters' => ['participant_type' => 'speaker_internal']])
            ->assertOk()->assertSee('ONE, SPEAKER')->assertSee('TWO, SPEAKER')->assertDontSee('THREE, SPEAKER');
        $this->assertCount(2, $response->viewData('cards'));
        $this->assertStringStartsWith('CRJA-TEMP-', $response->viewData('cards')[0]['identifier']);
        $this->get($cardsUrl)->assertDontSee('ONE, SPEAKER');
        $this->post($cardsUrl, ['internal_speakers' => 'Speaker One', 'filters' => ['document_status' => 'missing_any']])
            ->assertOk()->assertDontSee('ONE, SPEAKER');
        $this->post($cardsUrl, ['internal_speakers' => implode("\n", array_fill(0, 101, 'Speaker'))])->assertSessionHasErrors('speakers');
        $this->get(route('academy.registrar.index', ['filters' => ['document_status' => 'invalid']]))->assertSessionHasErrors('filters.document_status');
    }

    public function test_academy_branding_and_shared_event_field(): void
    {
        Storage::fake('local');
        foreach (['super_admin', 'registrar', 'judge'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        $event = ['year' => 2026, 'venue' => 'Butuan', 'level' => 'Region'];

        $this->actingAs($registrar)->post(route('academy.event-field.update'), $event)->assertForbidden();
        $this->actingAs($admin)->post(route('academy.event-field.update'), [...$event, 'level' => 'Unknown'])
            ->assertSessionHasErrors('level');
        $this->post(route('academy.event-field.update'), $event)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated_academy_event_field']);
        $this->actingAs($registrar)->get(route('academy.index'))->assertSee('2026 - Butuan - Region');
        $this->get(route('academy.registrar.index'))->assertSee('DepEd / Bagong Pilipinas logo')->assertSee('Footer image');
        foreach (['deped', 'regional', 'journalism', 'academy', 'footer'] as $asset) {
            $this->post(route('academy.branding.upload', $asset), ['image' => UploadedFile::fake()->image($asset.'.png')])
                ->assertSessionHasNoErrors();
        }
        $this->post(route('academy.branding.upload', 'unknown'), ['image' => UploadedFile::fake()->image('image.png')])->assertNotFound();
        $attendance = $this->get(route('academy.registrar.attendance', ['date' => '2026-12-19']))->assertOk();
        foreach (['deped', 'regional', 'journalism', 'academy', 'footer'] as $asset) {
            $attendance->assertSee(route('academy.branding.show', $asset));
            $this->get(route('academy.branding.show', $asset))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        }
        $this->actingAs($judge)->get(route('academy.branding.show', 'footer'))->assertForbidden();
        $this->post(route('academy.branding.upload', 'footer'), ['image' => UploadedFile::fake()->image('image.png')])->assertForbidden();
        $this->actingAs($admin)->post(route('academy.certificates.print'), [
            'participants' => 'Learner', 'role' => 'Learner', 'activity' => 'Workshop',
            'start_date' => '2026-12-19', 'end_date' => '2026-12-19', 'venue' => 'Butuan',
            'wording' => 'For participation in', 'signatory_name' => 'Director', 'signatory_title' => 'Director',
        ])->assertOk()->assertSee(route('academy.branding.show', 'footer'))
            ->assertSee(route('academy.branding.show', 'deped'));
    }

    public function test_included_learners_can_be_marked_as_nspc_placers_and_academy_alumni(): void
    {
        foreach (['RTWG_admin', 'registrar', 'judge'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::factory()->create();
        $admin->assignRole('RTWG_admin');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        $individual = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'individual']), 'category')->create();
        $group = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'group']), 'category')->create();
        $identity = LearnerContestant::create(['full_name' => 'Linked Learner', 'lrn' => '001234567890']);
        $entry = Contestant::factory()->for($individual)->create([
            'full_name' => 'Linked Learner', 'learner_contestant_id' => $identity->id, 'is_in_enhancement_cliniquing' => true,
        ]);
        $notIncluded = Contestant::factory()->for($individual)->create(['is_in_enhancement_cliniquing' => false]);
        $unlinked = Contestant::factory()->for($individual)->create(['is_in_enhancement_cliniquing' => true]);
        $team = Contestant::factory()->for($group)->create();
        $member = TeamMember::factory()->for($team, 'contestant')->create([
            'name' => 'Linked Learner', 'learner_contestant_id' => $identity->id, 'is_in_enhancement_cliniquing' => true,
        ]);
        foreach ([[$entry, 2], [$notIncluded, 3], [$unlinked, 4], [$team, 2]] as [$contestant, $rank]) {
            FinalResult::create(['contest_id' => $contestant->contest_id, 'contestant_id' => $contestant->id, 'final_rank' => $rank]);
        }
        $url = route('academy.learner-flags.update');
        $data = ['participant_key' => 'learner:'.$identity->id, 'is_nspc_placer' => 1, 'is_academy_alumnus' => 1];
        $this->actingAs($judge)->post($url, $data)->assertForbidden();
        $this->actingAs($registrar)->withHeaders(['X-Batch-Checkbox-Save' => '1'])->post($url, $data)->assertNoContent();
        $this->assertDatabaseHas('academy_learner_flags', [...$data]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated_academy_learner_flags']);
        $this->assertTrue($entry->fresh()->is_in_enhancement_cliniquing);
        $this->assertTrue($member->fresh()->is_in_enhancement_cliniquing);
        $this->assertFalse($entry->fresh()->is_national_qualifier);

        $checkFlags = fn ($flags): bool => $flags->get($data['participant_key'])->is_nspc_placer
            && $flags->get($data['participant_key'])->is_academy_alumnus;
        $this->get(route('academy.registrar.index'))->assertOk()->assertSee('NSPC placer')->assertSee('Academy alumna/alumnus')
            ->assertSee('name="is_nspc_placer" value="1" checked', false)->assertViewHas('learnerFlags', $checkFlags);
        $this->actingAs($admin)->get(route('academy.cliniquing.index', ['contest_id' => $group->id]))
            ->assertOk()->assertSee('NSPC placer')->assertSee('Academy alumna/alumnus')
            ->assertViewHas('learnerFlags', $checkFlags);
        $this->post($url, ['participant_key' => 'contestant:'.$notIncluded->id, 'is_nspc_placer' => 1, 'is_academy_alumnus' => 1])->assertNotFound();
        $this->assertFalse($notIncluded->fresh()->is_in_enhancement_cliniquing);
        $this->post($url, ['participant_key' => 'contestant:'.$unlinked->id, 'is_nspc_placer' => 1, 'is_academy_alumnus' => 0])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('academy_learner_flags', ['participant_key' => 'contestant:'.$unlinked->id, 'is_nspc_placer' => true, 'is_academy_alumnus' => false]);
        $this->post($url, ['participant_key' => 'coach:invalid', 'is_nspc_placer' => 1, 'is_academy_alumnus' => 1])->assertNotFound();
        $this->post($url, [...$data, 'is_nspc_placer' => 0, 'is_academy_alumnus' => 0])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('academy_learner_flags', ['participant_key' => $data['participant_key'], 'is_nspc_placer' => false, 'is_academy_alumnus' => false]);
    }

    public function test_id_cards_use_independent_learner_and_coach_history_on_both_card_pages(): void
    {
        foreach (['super_admin', 'registrar', 'judge'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'individual']), 'category')->create();
        $division = Division::factory()->create();
        $entries = [];
        foreach (['Multi', 'Placer', 'Alumna', 'New'] as $index => $name) {
            $entry = Contestant::factory()->for($contest)->for($division)->create([
                'full_name' => $name.' Learner', 'school' => 'Example School', 'coach' => 'Case Coach',
                'is_in_enhancement_cliniquing' => true,
            ]);
            FinalResult::create(['contest_id' => $contest->id, 'contestant_id' => $entry->id, 'final_rank' => $index + 2]);
            $entries[$name] = $entry;
        }
        $cardFlags = route('admin.reports.id-cards.flags');
        $payload = ['participant_type' => 'learner', 'contestant_id' => $entries['Multi']->id,
            'is_nspc_placer' => 1, 'is_multi_year_nspc_placer' => 1, 'is_academy_alumnus' => 1];
        $this->actingAs($judge)->post($cardFlags, $payload)->assertForbidden();
        $this->actingAs($admin)->withHeaders(['X-Batch-Checkbox-Save' => '1'])->post($cardFlags, $payload)->assertNoContent();
        $this->post($cardFlags, [...$payload, 'contestant_id' => $entries['Placer']->id, 'is_multi_year_nspc_placer' => 0])->assertSessionHasNoErrors();
        $this->post($cardFlags, [...$payload, 'contestant_id' => $entries['Alumna']->id, 'is_nspc_placer' => 0, 'is_multi_year_nspc_placer' => 0])->assertSessionHasNoErrors();
        $coachKey = app(\App\Services\AcademyAttendanceService::class)->coachKey($division->id, 'Example School', 'Case Coach');
        $this->post($cardFlags, [...$payload, 'participant_type' => 'coach', 'coach_name' => 'Wrong Coach'])->assertNotFound();
        $this->post($cardFlags, [...$payload, 'participant_type' => 'coach', 'coach_name' => 'Case Coach', 'is_multi_year_nspc_placer' => 0])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('academy_learner_flags', ['participant_key' => $coachKey, 'is_nspc_placer' => true, 'is_multi_year_nspc_placer' => false]);
        $this->assertFalse($entries['Multi']->fresh()->is_national_qualifier);

        $academy = $this->actingAs($registrar)->get(route('academy.registrar.id-cards'))->assertOk()
            ->assertSee('width: 2in; height: 3in', false);
        $cards = $academy->viewData('cards')->keyBy('name');
        $this->assertSame(5, $cards['LEARNER, MULTI']['stars']);
        $this->assertSame(4, $cards['LEARNER, PLACER']['stars']);
        $this->assertSame(3, $cards['LEARNER, ALUMNA']['stars']);
        $this->assertSame(2, $cards['LEARNER, NEW']['stars']);
        $this->assertSame(4, $cards['COACH, CASE']['stars']);
        $this->post(route('academy.learner-flags.update'), [
            'participant_key' => $coachKey, 'is_nspc_placer' => 0, 'is_multi_year_nspc_placer' => 1, 'is_academy_alumnus' => 0,
        ])->assertSessionHasNoErrors();
        $this->assertSame(5, AcademyLearnerFlag::starsFor(AcademyLearnerFlag::where('participant_key', $coachKey)->firstOrFail()));

        $report = $this->actingAs($admin)->get(route('admin.reports.learner-coach-cards', $contest))->assertOk()
            ->assertSee('width: 2in; height: 3in', false)->assertSee('Set participant history');
        $reportCards = collect($report->viewData('cards'))->keyBy('name');
        $this->assertSame(5, $reportCards['Multi Learner']['stars']);
        $this->assertSame(5, $reportCards['Case Coach']['stars']);
        $this->assertSame(2, $reportCards['New Learner']['stars']);
        $this->get(route('admin.reports.id-cards', ['contest_id' => $contest->id, 'role' => 'learner_contestant']))
            ->assertOk()->assertSee('data-star-count="5"', false)->assertSee('data-star-count="2"', false);
    }

    public function test_cliniquing_selection_moves_to_academy_without_changing_national_qualifier(): void
    {
        foreach (['super_admin', 'RTWG_admin', 'registrar'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::factory()->create();
        $admin->assignRole('RTWG_admin');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $contest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']), 'category'
        )->create();
        $person = Contestant::factory()->for($contest)->create([
            'full_name' => 'Selected Learner', 'is_national_qualifier' => true,
        ]);
        FinalResult::create([
            'contest_id' => $contest->id, 'contestant_id' => $person->id,
            'rank_sum' => 2, 'final_rank' => 2, 'is_disqualified' => false,
        ]);
        $selectionUrl = route('academy.cliniquing.update', [$contest, $person]);
        $this->actingAs($registrar)->get(route('academy.cliniquing.index'))->assertForbidden();
        $this->patch($selectionUrl, ['is_in_enhancement_cliniquing' => 1])->assertForbidden();
        $this->actingAs($admin)->get(route('academy.index'))->assertSee('Manage enhancement cliniquing');
        $this->get(route('academy.cliniquing.index', ['contest_id' => $contest->id]))->assertOk()->assertSee('Selected Learner');
        $this->get(route('admin.tabulation.show', $contest))->assertOk()
            ->assertSee('National qualifier')->assertDontSee('name="is_in_enhancement_cliniquing"', false);
        $this->patch($selectionUrl, ['is_in_enhancement_cliniquing' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($person->fresh()->is_in_enhancement_cliniquing);
        $this->assertTrue($person->fresh()->is_national_qualifier);
        $this->patch(route('admin.tabulation.selections', [$contest, $person]), ['is_national_qualifier' => 0])->assertSessionHasNoErrors();
        $this->assertTrue($person->fresh()->is_in_enhancement_cliniquing);
        $this->assertFalse($person->fresh()->is_national_qualifier);
        $person->finalResult->update(['is_disqualified' => true]);
        $this->patch($selectionUrl, ['is_in_enhancement_cliniquing' => 0])->assertStatus(422);
    }

    public function test_academy_cliniquing_selection_checks_group_membership(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $contest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Group Event']), 'category'
        )->create();
        $team = Contestant::factory()->for($contest)->create();
        $member = TeamMember::factory()->for($team, 'contestant')->create(['name' => 'Team Learner']);
        $other = TeamMember::factory()->create();
        FinalResult::create([
            'contest_id' => $contest->id, 'contestant_id' => $team->id,
            'rank_sum' => 2, 'final_rank' => 2, 'is_disqualified' => false,
        ]);
        $this->actingAs($admin)->get(route('academy.cliniquing.index', ['contest_id' => $contest->id]))
            ->assertOk()->assertSee('Team Learner');
        $this->patch(route('academy.cliniquing.update', [$contest, $team, $other]), ['is_in_enhancement_cliniquing' => 1])
            ->assertNotFound();
        $this->patch(route('academy.cliniquing.update', [$contest, $team, $member]), ['is_in_enhancement_cliniquing' => 1])
            ->assertSessionHasNoErrors();
        $this->assertTrue($member->fresh()->is_in_enhancement_cliniquing);
        $this->assertFalse($member->fresh()->is_national_qualifier);
    }

    public function test_checkbox_save_all_requests_keep_validation_permissions_and_audit(): void
    {
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('registrar', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $contest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']), 'category'
        )->create();
        $learner = Contestant::factory()->for($contest)->create(['full_name' => 'Saved Learner']);
        FinalResult::create(['contest_id' => $contest->id, 'contestant_id' => $learner->id, 'rank_sum' => 2, 'final_rank' => 2]);
        $clinic = route('academy.cliniquing.update', [$contest, $learner]);
        $qualifier = route('admin.tabulation.selections', [$contest, $learner]);
        $exclusion = route('admin.reports.qualifiers.exclusion', [$contest, $learner]);
        $headers = ['X-Batch-Checkbox-Save' => '1', 'Accept' => 'application/json'];

        $this->actingAs($registrar)->withHeaders($headers)->patch($clinic, ['is_in_enhancement_cliniquing' => 1])->assertForbidden();
        $this->actingAs($admin)->get(route('academy.cliniquing.index', ['contest_id' => $contest->id]))
            ->assertOk()->assertSee('Save all checkbox changes')->assertSee('data-checkbox-save-form', false);
        $this->patch($clinic, ['is_in_enhancement_cliniquing' => 1])->assertNoContent();
        $this->assertTrue($learner->fresh()->is_in_enhancement_cliniquing);
        $this->get(route('admin.tabulation.show', $contest))->assertSee('Save all checkbox changes');
        $this->patch($qualifier, ['is_national_qualifier' => 1])->assertNoContent();
        $this->get(route('admin.reports.national-qualifiers'))->assertSee('Save all checkbox changes');
        $this->patch($exclusion, ['is_excluded_from_national_qualifiers' => 'invalid'])->assertUnprocessable();
        $this->assertFalse($learner->fresh()->is_excluded_from_national_qualifiers);
        $this->patch($exclusion, ['is_excluded_from_national_qualifiers' => 1])->assertNoContent();
        $this->assertTrue($learner->fresh()->is_excluded_from_national_qualifiers);
        $this->patch($exclusion, ['is_excluded_from_national_qualifiers' => 0])->assertNoContent();
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated_national_qualifier_exclusion', 'model_id' => $learner->id]);

        $this->actingAs($registrar)->get(route('academy.registrar.index'))->assertSee('Save all checkbox changes');
        $this->post(route('academy.registrar.checklist.update'), [
            'participant_key' => 'contestant:'.$learner->id, 'authority_to_travel' => 1, 'legal_basis' => 0,
        ])->assertNoContent();
        $this->assertDatabaseHas('academy_document_checklists', [
            'participant_key' => 'contestant:'.$learner->id, 'authority_to_travel' => true, 'legal_basis' => false,
        ]);
        $this->post(route('academy.registrar.checklist.update'), [
            'participant_key' => 'contestant:999999', 'authority_to_travel' => 1, 'legal_basis' => 1,
        ])->assertNotFound();
    }

    public function test_attendance_groups_coach_codes_and_formats_names_and_roles(): void
    {
        Role::findOrCreate('registrar', 'web');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $division = Division::factory()->create(['code' => 'ADN']);
        $news = ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']);
        $elementary = Contest::factory()->for($news, 'category')->create(['level' => 'Elementary', 'language' => 'English']);
        $secondary = Contest::factory()->for($news, 'category')->create(['level' => 'Secondary', 'language' => 'English']);
        $group = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Radio Script Writing & Broadcasting']), 'category'
        )->create(['level' => 'Elementary', 'language' => 'Filipino']);
        $person = Contestant::factory()->for($elementary)->for($division)->create([
            'full_name' => 'Individual Learner', 'school' => 'Elementary School', 'coach' => 'Shared Coach',
        ]);
        $other = Contestant::factory()->for($secondary)->for($division)->create([
            'full_name' => 'Secondary Learner', 'school' => 'Elementary School', 'coach' => 'Coach, Shared',
        ]);
        $team = Contestant::factory()->for($group)->for($division)->create([
            'school' => 'Elementary School', 'coach' => 'Shared Coach; Coach One; Coach Two; coach one',
        ]);
        foreach (['Member One', 'Member Two'] as $name) {
            TeamMember::factory()->for($team, 'contestant')->create([
                'name' => $name, 'role' => 'Anchor', 'is_in_enhancement_cliniquing' => true,
            ]);
        }
        foreach ([$person, $other, $team] as $entry) {
            FinalResult::create([
                'contest_id' => $entry->contest_id, 'contestant_id' => $entry->id,
                'rank_sum' => 1, 'final_rank' => 1, 'is_disqualified' => false,
            ]);
        }

        $response = $this->actingAs($registrar)->get(route('academy.registrar.attendance', ['date' => '2026-12-19']))->assertOk()
            ->assertSeeInOrder(['LEARNER, INDIVIDUAL', 'COACH, SHARED', 'LEARNER, SECONDARY', 'ONE, MEMBER', 'TWO, MEMBER', 'ONE, COACH', 'TWO, COACH'])
            ->assertSee('Writer · NWEE')->assertSee('Writer · NWSE')->assertSee('Anchor · RSWBEF')
            ->assertSee('Coach · NWEE, NWSE, RSWBEF')->assertDontSee('Coach (provisional)');
        $rows = $response->viewData('rows');
        $this->assertSame(7, $rows->count());
        $this->assertSame(['NWEE', 'NWEE, NWSE, RSWBEF', 'NWSE', 'RSWBEF', 'RSWBEF', 'RSWBEF', 'RSWBEF'], $rows->pluck('category_code')->all());
        $this->assertNull($rows->firstWhere('name', 'ONE, COACH')['number']);
        $this->assertSame('Elementary School', $rows->firstWhere('name', 'ONE, COACH')['school']);

        $checklistUrl = route('academy.registrar.checklist.update');
        $keys = [
            $rows->firstWhere('name', 'LEARNER, INDIVIDUAL')['participant_key'],
            $rows->firstWhere('name', 'COACH, SHARED')['participant_key'],
            $rows->firstWhere('name', 'ONE, MEMBER')['participant_key'],
        ];
        $this->get(route('academy.registrar.index'))->assertSee('Copy of Authority to Travel')->assertSee('Legal Basis / Issuance copy');
        foreach ($keys as $key) {
            $this->post($checklistUrl, ['participant_key' => $key, 'authority_to_travel' => 1, 'legal_basis' => 0])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('academy_document_checklists', ['participant_key' => $key, 'authority_to_travel' => true, 'legal_basis' => false]);
        }
        $this->post($checklistUrl, ['participant_key' => $keys[1], 'authority_to_travel' => 0, 'legal_basis' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('academy_document_checklists', ['participant_key' => $keys[1], 'authority_to_travel' => false, 'legal_basis' => true]);
        $this->post($checklistUrl, ['participant_key' => 'contestant:999999', 'authority_to_travel' => 1, 'legal_basis' => 1])->assertNotFound();
    }

    public function test_registrar_manages_twgs_and_attendance_includes_them_after_contestants(): void
    {
        foreach (['super_admin', 'registrar', 'judge', 'RTWG_admin'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        $rtwg = User::factory()->create();
        $rtwg->assignRole('RTWG_admin');
        $division = Division::factory()->create(['code' => 'ADN']);
        $contest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']), 'category'
        )->create(['level' => 'Elementary', 'language' => 'English']);
        $learner = Contestant::factory()->for($contest)->for($division)->create([
            'full_name' => 'Learner One', 'coach' => 'Coach One',
        ]);
        FinalResult::create([
            'contest_id' => $contest->id, 'contestant_id' => $learner->id,
            'rank_sum' => 1, 'final_rank' => 1, 'is_disqualified' => false,
        ]);

        $store = route('academy.registrar.twgs.store');
        $data = ['name' => 'Jane Cruz', 'designation' => 'Academy TWG', 'contest_categories' => ['not_applicable'], 'employee_number' => '00123', 'division_id' => $division->id, 'school_office' => 'Regional Office'];
        $this->post($store, $data)->assertRedirect(route('login'));
        $this->actingAs($judge)->post($store, $data)->assertForbidden();
        $this->actingAs($rtwg)->post($store, $data)->assertForbidden();
        $this->actingAs($registrar)->post($store, ['name' => '', 'division_id' => 99999])
            ->assertSessionHasErrors(['name', 'division_id']);
        $this->post($store, $data)->assertSessionHasNoErrors()->assertRedirect(route('academy.registrar.index'));
        $twg = AcademyTwg::query()->sole();
        $this->assertDatabaseHas('audit_logs', ['action' => 'enrolled_academy_twg', 'model_id' => $twg->id]);
        $checklist = ['participant_key' => 'twg:'.$twg->id, 'authority_to_travel' => 1, 'legal_basis' => 1];
        $this->actingAs($judge)->post(route('academy.registrar.checklist.update'), $checklist)->assertForbidden();
        $this->actingAs($registrar)->post(route('academy.registrar.checklist.update'), $checklist)->assertSessionHasNoErrors();
        $this->get(route('academy.registrar.index'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Jane Cruz')->assertSee('00123');

        $url = route('academy.registrar.attendance', ['date' => '2026-12-19']);
        $response = $this->get($url)->assertOk()->assertSeeInOrder(['ONE, LEARNER', 'ONE, COACH', 'CRUZ, JANE'])
            ->assertSee('00123')->assertSee('Regional Office');
        $twgRow = $response->viewData('rows')->last();
        $this->assertSame('TWG', $twgRow['role']);
        $this->assertNull($twgRow['category_code']);
        $this->assertSame('ADN', $twgRow['division']);

        $update = route('academy.registrar.twgs.update', $twg);
        $this->actingAs($judge)->put($update, $data)->assertForbidden();
        $this->actingAs($registrar)->put($update, ['name' => '', 'division_id' => 99999])
            ->assertSessionHasErrors(['name', 'division_id']);
        $this->assertSame('Jane Cruz', $twg->fresh()->name);
        $this->actingAs($registrar)->put($update, ['name' => 'Cruz, Maria', 'designation' => 'Academy TWG', 'contest_categories' => ['not_applicable'], 'employee_number' => '', 'division_id' => '', 'school_office' => ''])
            ->assertSessionHasNoErrors();
        $this->get($url)->assertSee('CRUZ, MARIA')->assertDontSee('CRUZ, JANE');
        $row = $this->get($url)->viewData('rows')->last();
        $this->assertNull($row['number']);
        $this->assertSame('—', $row['division']);
        $this->assertSame('—', $row['school']);

        $delete = route('academy.registrar.twgs.destroy', $twg);
        $this->actingAs($judge)->delete($delete)->assertForbidden();
        $this->actingAs($registrar)->delete($delete)->assertRedirect(route('academy.registrar.index'));
        $this->assertDatabaseMissing('academy_twgs', ['id' => $twg->id]);
        $this->assertDatabaseMissing('academy_document_checklists', ['participant_key' => 'twg:'.$twg->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'removed_academy_twg', 'model_id' => $twg->id]);
        $this->get($url)->assertDontSee('CRUZ, MARIA');

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $this->actingAs($admin)->post($store, ['name' => 'Cher', 'designation' => 'Academy TWG', 'contest_categories' => ['not_applicable']])->assertSessionHasNoErrors();
        $learner->finalResult->delete();
        $response = $this->get($url)->assertOk()->assertSee('CHER')->assertDontSee('No learners selected for enhancement cliniquing or TWGs enrolled.');
        $this->assertCount(1, $response->viewData('rows'));
    }

    public function test_twg_school_office_uses_and_adds_to_the_shared_masterlist(): void
    {
        Role::findOrCreate('registrar', 'web');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $division = Division::factory()->create();
        $contest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual']), 'category'
        )->create();
        Contestant::factory()->for($contest)->for($division)->create(['school' => 'Existing School']);
        AcademyTwg::create(['name' => 'Legacy TWG', 'school_office' => 'Legacy Office']);

        $this->actingAs($registrar)->get(route('academy.registrar.index'))->assertOk()
            ->assertSee('Add a new school / office')
            ->assertViewHas('schoolOffices', fn (array $names): bool => count(array_intersect(
                ['Existing School', 'Legacy Office', 'Regional Office', 'Division Office'], $names
            )) === 4);

        $this->post(route('academy.registrar.twgs.store'), ['name' => 'New TWG', 'designation' => 'Academy TWG', 'contest_categories' => ['not_applicable'], 'school_office' => 'New School'])
            ->assertSessionHasNoErrors();
        $twg = AcademyTwg::query()->where('name', 'New TWG')->sole();
        $this->assertDatabaseHas('school_office_options', ['name' => 'New School']);
        $this->put(route('academy.registrar.twgs.update', $twg), ['name' => 'New TWG', 'designation' => 'Academy TWG', 'contest_categories' => ['not_applicable'], 'school_office' => 'new school'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Models\SchoolOfficeOption::query()->whereRaw('LOWER(name) = ?', ['new school'])->count());
        $this->delete(route('academy.registrar.twgs.destroy', $twg))->assertSessionHasNoErrors();
        $this->get(route('academy.registrar.index'))->assertViewHas('schoolOffices', fn (array $names): bool => in_array('New School', $names, true));

        $this->from(route('academy.registrar.index'))->post(route('academy.registrar.twgs.store'), [
            '_twg_form' => 'new', 'name' => '', 'school_office' => 'Unfinished School',
        ])->assertSessionHasErrors('name');
        $this->assertDatabaseMissing('school_office_options', ['name' => 'Unfinished School']);
    }

    public function test_school_masterlist_merge_and_rename_update_academy_twgs_and_saved_options(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $division = Division::factory()->create();
        $contest = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual']), 'category'
        )->create();
        $entry = Contestant::factory()->for($contest)->for($division)->create(['school' => 'Existing School']);
        $twg = AcademyTwg::create(['name' => 'TWG', 'school_office' => 'Existing School']);
        $this->actingAs($admin)->post(route('academy.registrar.twgs.store'), ['name' => 'Second TWG', 'designation' => 'Academy TWG', 'contest_categories' => ['not_applicable'], 'school_office' => 'Another School'])
            ->assertSessionHasNoErrors();
        $this->patch(route('admin.reports.masterlists.schools.merge'), [
            'schools' => ['Existing School', 'Another School'], 'canonical_name' => 'Unified School',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Unified School', $entry->fresh()->school);
        $this->assertSame('Unified School', $twg->fresh()->school_office);
        $this->assertDatabaseHas('school_office_options', ['name' => 'Unified School']);
        $this->assertDatabaseMissing('school_office_options', ['name' => 'Another School']);

        $this->patch(route('admin.reports.masterlists.update', 'school'), [
            'old_name' => 'Unified School', 'new_name' => 'Renamed School',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Renamed School', $entry->fresh()->school);
        $this->assertSame('Renamed School', $twg->fresh()->school_office);
        $this->assertDatabaseHas('school_office_options', ['name' => 'Renamed School']);
        $this->assertDatabaseMissing('school_office_options', ['name' => 'Unified School']);

        $this->patch(route('admin.reports.masterlists.update', 'school'), [
            'old_name' => 'Division Office', 'new_name' => 'Division Office Updated',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('school_office_options', ['name' => 'Division Office Updated']);
        $this->get(route('admin.reports.masterlists'))->assertOk()->assertSee('Division Office Updated')->assertSee('Renamed School');
    }

    public function test_twg_designations_and_categories_are_required_and_filterable(): void
    {
        Role::findOrCreate('registrar', 'web');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $first = ContestCategory::factory()->create(['name' => 'News Writing', 'type' => 'individual']);
        $second = ContestCategory::factory()->create(['name' => 'Broadcasting', 'type' => 'group']);
        $store = route('academy.registrar.twgs.store');
        $this->actingAs($registrar)->get(route('academy.registrar.index'))->assertOk()
            ->assertSee('Academy TWG')->assertSee('Learning Resource Facilitator')->assertSee('Regional Officer/Secretariat')
            ->assertSee('Not applicable');
        $this->post($store, ['name' => 'Person'])->assertSessionHasErrors(['designation', 'contest_categories']);
        $this->post($store, ['name' => 'Person', 'designation' => 'Academy TWG', 'contest_categories' => ['not_applicable', $first->id]])
            ->assertSessionHasErrors('contest_categories');
        $this->post($store, ['name' => 'Person', 'designation' => 'Workshop Lead', 'contest_categories' => [$first->id, $second->id]])
            ->assertSessionHasNoErrors();
        $twg = AcademyTwg::query()->where('name', 'Person')->sole();
        $this->assertSame([$first->id, $second->id], $twg->categories()->orderBy('contest_categories.id')->pluck('contest_categories.id')->all());
        $this->assertDatabaseHas('academy_designations', ['name' => 'Workshop Lead']);
        $this->get(route('academy.registrar.index', ['filters' => ['participant_type' => 'twg', 'category_id' => $first->id]]))
            ->assertViewHas('twgs', fn ($twgs): bool => $twgs->contains('id', $twg->id));
        $this->put(route('academy.registrar.twgs.update', $twg), ['name' => 'Person', 'designation' => 'Workshop Lead', 'contest_categories' => ['not_applicable']])
            ->assertSessionHasNoErrors();
        $this->assertTrue($twg->fresh()->categories_not_applicable);
        $this->assertCount(0, $twg->fresh()->categories);
        $this->get(route('academy.registrar.index', ['filters' => ['participant_type' => 'twg', 'category_id' => $first->id]]))
            ->assertViewHas('twgs', fn ($twgs): bool => $twgs->isEmpty());
    }

    public function test_twg_validation_preserves_new_school_and_designation_inputs(): void
    {
        Role::findOrCreate('registrar', 'web');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $this->actingAs($registrar)->from(route('academy.registrar.index'))->followingRedirects()
            ->post(route('academy.registrar.twgs.store'), [
                '_twg_form' => 'new', 'name' => '', 'designation' => 'New Designation',
                'school_office' => 'New School', 'contest_categories' => ['not_applicable'],
            ])->assertOk()->assertSee('New Designation')->assertSee('New School');
        $this->assertDatabaseMissing('academy_designations', ['name' => 'New Designation']);
        $this->assertDatabaseMissing('school_office_options', ['name' => 'New School']);
    }

    public function test_twg_import_updates_matches_and_reports_invalid_and_ambiguous_rows(): void
    {
        Role::findOrCreate('registrar', 'web');
        Role::findOrCreate('judge', 'web');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        $division = Division::factory()->create(['code' => 'ADN', 'name' => 'Agusan del Norte']);
        $first = ContestCategory::factory()->create(['name' => 'News Writing', 'type' => 'individual']);
        $second = ContestCategory::factory()->create(['name' => 'Broadcasting', 'type' => 'group']);
        $existing = AcademyTwg::create(['name' => 'Old Name', 'employee_number' => 'ABC-123']);
        AcademyTwg::create(['name' => 'Duplicate Name']);
        AcademyTwg::create(['name' => 'Duplicate Name']);
        $rows = [
            ['New Name', 'Learning Resource Facilitator', 'ABC-123', 'ADN', 'Regional Office', 'News Writing; Broadcasting'],
            ['Added Person', 'Workshop Lead', '', 'Agusan del Norte', 'New Campus', 'Not applicable'],
            ['Duplicate Name', 'Academy TWG', '', '', '', 'Not applicable'],
            ['Bad Category', 'Academy TWG', '', '', '', 'Unknown'],
            ['Missing Designation', '', '', '', '', 'Not applicable'],
            ['Invalid Combination', 'Academy TWG', '', '', '', 'Not applicable; News Writing'],
        ];
        $url = route('academy.registrar.twgs.import');
        $this->actingAs($judge)->post($url, ['file' => $this->twgWorkbook($rows)])->assertForbidden();
        $this->actingAs($registrar)->followingRedirects()->post($url, ['file' => $this->twgWorkbook($rows)])
            ->assertOk()->assertSee('1 created')->assertSee('1 updated')->assertSee('4 failed')
            ->assertSee('Sheet 1, row 4')->assertSee('More than one TWG matches')
            ->assertSee('Sheet 1, row 5')->assertSee('Unknown');
        $existing->refresh();
        $this->assertSame('New Name', $existing->name);
        $this->assertSame($division->id, $existing->division_id);
        $this->assertSame([$first->id, $second->id], $existing->categories()->orderBy('contest_categories.id')->pluck('contest_categories.id')->all());
        $this->assertDatabaseHas('academy_twgs', ['name' => 'Added Person', 'categories_not_applicable' => true]);
        $this->assertDatabaseHas('school_office_options', ['name' => 'New Campus']);
        $this->assertDatabaseHas('academy_designations', ['name' => 'Workshop Lead']);
        $this->assertDatabaseMissing('academy_twgs', ['name' => 'Bad Category']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated_academy_twg', 'model_id' => $existing->id]);
    }

    public function test_twg_csv_import_updates_by_name_and_rejects_missing_headings(): void
    {
        Role::findOrCreate('registrar', 'web');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $existing = AcademyTwg::create(['name' => 'Existing Person']);
        $url = route('academy.registrar.twgs.import');
        $this->actingAs($registrar)->followingRedirects()->post($url, [
            'file' => $this->twgWorkbook([['Existing Person', 'Academy TWG', '', '', '', 'Not applicable']], true),
        ])->assertOk()->assertSee('1 updated')->assertSee('0 failed');
        $this->assertSame('Academy TWG', $existing->fresh()->designation);
        $numbered = AcademyTwg::create(['name' => 'Numbered Person', 'employee_number' => '00123']);
        $this->followingRedirects()->post($url, ['file' => UploadedFile::fake()->createWithContent('twgs.csv',
            "Name,Designation,Employee Number,Division,School Office,Contest Categories\nRenamed,Academy TWG,00123,,,Not applicable\n")])
            ->assertOk()->assertSee('1 updated')->assertSee('0 failed');
        $this->assertSame('00123', $numbered->fresh()->employee_number);
        $this->assertSame('Renamed', $numbered->fresh()->name);
        $this->post($url, ['file' => UploadedFile::fake()->createWithContent('twgs.csv', "Name,Designation\nPerson,Academy TWG\n")])
            ->assertSessionHas('twg_import_report', fn (array $report): bool => $report['failed'] === 1
                && str_contains($report['errors'][0]['message'], 'Missing required headings'));
    }

    private function twgWorkbook(array $rows, bool $csv = false): \Illuminate\Http\Testing\File
    {
        $export = new class($rows) implements FromArray, WithHeadings
        {
            public function __construct(private readonly array $rows) {}

            public function array(): array
            {
                return $this->rows;
            }

            public function headings(): array
            {
                return ['Name', 'Designation', 'Employee Number', 'Division', 'School Office', 'Contest Categories'];
            }
        };

        return UploadedFile::fake()->createWithContent(
            $csv ? 'twgs.csv' : 'twgs.xlsx',
            Excel::raw($export, $csv ? \Maatwebsite\Excel\Excel::CSV : \Maatwebsite\Excel\Excel::XLSX),
        );
    }

    public function test_linked_learner_has_one_checklist_across_contest_entries(): void
    {
        Role::findOrCreate('registrar', 'web');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $division = Division::factory()->create();
        $individual = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']), 'category'
        )->create();
        $group = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Group Event']), 'category'
        )->create();
        $learner = LearnerContestant::create(['full_name' => 'Jane Cruz', 'lrn' => '001234567890']);
        $person = Contestant::factory()->for($individual)->for($division)->create([
            'full_name' => 'Jane Cruz', 'learner_contestant_id' => $learner->id, 'coach' => '', 'school_paper_name' => 'First Paper',
        ]);
        $team = Contestant::factory()->for($group)->for($division)->create(['coach' => '', 'school_paper_name' => 'Second Paper']);
        TeamMember::factory()->for($team, 'contestant')->create([
            'name' => 'Jane Cruz', 'learner_contestant_id' => $learner->id, 'is_in_enhancement_cliniquing' => true,
        ]);
        foreach ([$person, $team] as $entry) {
            FinalResult::create(['contest_id' => $entry->contest_id, 'contestant_id' => $entry->id, 'rank_sum' => 1, 'final_rank' => 1]);
        }
        $key = 'learner:'.$learner->id;
        $response = $this->actingAs($registrar)->get(route('academy.registrar.index'))->assertOk();
        $this->assertCount(1, $response->viewData('participants')->where('participant_key', $key));
        $activity = AcademyActivity::create(['name' => 'Workshop', 'venue' => 'Hall', 'start_date' => '2026-12-19', 'end_date' => '2026-12-19']);
        $sheet = $this->get(route('academy.activities.attendance-sheet', ['activity' => $activity, 'date' => '2026-12-19']))->assertOk()
            ->assertSee('First Paper; Second Paper');
        $this->assertCount(1, $sheet->viewData('rows')->where('participant_key', $key));
        $this->post(route('academy.registrar.checklist.update'), [
            'participant_key' => $key, 'authority_to_travel' => 1, 'legal_basis' => 1,
        ])->assertSessionHasNoErrors();
        $person->finalResult->delete();
        $this->get(route('academy.registrar.index'))->assertOk()
            ->assertViewHas('checklists', fn ($checklists): bool => $checklists[$key]->authority_to_travel && $checklists[$key]->legal_basis);
    }

    public function test_academy_registrar_attendance_uses_the_full_cliniquing_list(): void
    {
        foreach (['super_admin', 'registrar', 'judge'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        $division = Division::factory()->create(['code' => 'ADN']);
        $individual = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'individual', 'name' => 'News Writing']), 'category'
        )->create(['level' => 'Elementary', 'language' => 'English']);
        $group = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Group Event']), 'category'
        )->create();
        $learner = LearnerContestant::create(['full_name' => 'LAST, FIRST', 'lrn' => '001234567890']);
        $person = Contestant::factory()->for($individual)->for($division)->create([
            'full_name' => 'LAST, FIRST', 'school' => 'Primary School', 'learner_contestant_id' => $learner->id, 'school_paper_name' => 'Academy Paper',
        ]);
        $team = Contestant::factory()->for($group)->for($division)->create(['school' => 'Team School', 'school_paper_name' => 'Team Gazette']);
        TeamMember::factory()->for($team, 'contestant')->create([
            'name' => 'GROUP MEMBER', 'school' => 'Member School', 'is_in_enhancement_cliniquing' => true,
        ]);
        TeamMember::factory()->for($team, 'contestant')->create([
            'name' => 'NOT SELECTED', 'is_in_enhancement_cliniquing' => false,
        ]);
        foreach ([$person, $team] as $entry) {
            FinalResult::create([
                'contest_id' => $entry->contest_id, 'contestant_id' => $entry->id,
                'rank_sum' => 1, 'final_rank' => 1, 'is_disqualified' => false,
            ]);
        }
        $url = route('academy.registrar.attendance', ['date' => '2026-12-19']);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($judge)->get($url)->assertForbidden();
        $this->actingAs($registrar)->get(route('academy.index'))->assertOk()
            ->assertSee('Academy registrar')->assertDontSee('Upload academy logo');
        $this->get(route('academy.registrar.index'))->assertOk()->assertDontSee('Preview attendance sheet');
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Caraga Regional Journalism Academy')->assertSee('December 19, 2026')
            ->assertSee('001234567890')->assertSee('LAST, FIRST')->assertSee('MEMBER, GROUP')
            ->assertDontSee('SELECTED, NOT')->assertSee('Writer · NWEE')->assertSee('ADN')
            ->assertSee('Member School')->assertSee('School Paper / Station')->assertSee('Academy Paper')->assertSee('Team Gazette')
            ->assertSee('Time')->assertSee('Signature');
        $this->get(route('academy.registrar.attendance', ['date' => 'invalid']))->assertSessionHasErrors('date');
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('LAST, FIRST');
    }

    public function test_super_admin_can_preview_participation_certificates_for_a_manual_batch(): void
    {
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('registrar', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');
        $data = [
            'participants' => "Learner One\n\n<script>alert(1)</script>",
            'role' => 'Resource Speaker (External)',
            'activity' => 'Academy Workshop',
            'start_date' => '2026-12-19',
            'end_date' => '2026-12-20',
            'venue' => 'Butuan',
            'wording' => 'For participation in',
            'signatory_name' => 'Director',
            'signatory_title' => 'Regional Director',
            'second_signatory_name' => 'Coordinator',
            'second_signatory_title' => 'Academy Coordinator',
        ];

        $this->get(route('academy.certificates.create'))->assertRedirect(route('login'));
        $this->actingAs($registrar)->get(route('academy.certificates.create'))->assertForbidden();
        $this->post(route('academy.certificates.print'), $data)->assertForbidden();
        $this->actingAs($admin)->get(route('academy.index'))->assertSee('Print certificates of participation');
        $this->get(route('academy.certificates.create'))->assertOk()
            ->assertSee('Resource Speaker (External)')->assertSee('Academy TWG');
        $response = $this->post(route('academy.certificates.print'), $data)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Learner One')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Resource Speaker (External)')
            ->assertSee('December 19, 2026')
            ->assertSee('December 20, 2026')
            ->assertSee('Academy Coordinator');
        $this->assertSame(2, substr_count($response->getContent(), 'class="certificate"'));
    }

    public function test_certificate_preview_validates_details_and_batch_limits(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $data = [
            'participants' => 'Participant',
            'role' => 'Learner',
            'activity' => 'Workshop',
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-19',
            'venue' => 'Butuan',
            'wording' => 'For participation in',
            'signatory_name' => 'Director',
            'signatory_title' => 'Director',
            'second_signatory_name' => 'Coordinator',
        ];

        $this->actingAs($admin)->post(route('academy.certificates.print'), $data)
            ->assertSessionHasErrors(['end_date', 'second_signatory_title']);
        $this->post(route('academy.certificates.print'), [
            ...$data, 'end_date' => '2026-12-20', 'second_signatory_name' => null,
            'participants' => implode("\n", array_fill(0, 101, 'Participant')),
        ])->assertSessionHasErrors('participants');
        $this->post(route('academy.certificates.print'), [
            ...$data, 'end_date' => '2026-12-20', 'second_signatory_name' => null, 'role' => 'Unauthorized',
        ])->assertSessionHasErrors('role');
    }

    public function test_super_admin_can_upload_and_view_academy_logo(): void
    {
        Storage::fake('local');
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('registrar', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');

        $this->get(route('academy.index'))->assertRedirect(route('login'));
        $this->actingAs($registrar)->get(route('academy.index'))->assertOk();
        $this->post(route('academy.logo.upload'), ['logo' => UploadedFile::fake()->image('logo.png')])->assertForbidden();
        $this->actingAs($admin)->get(route('academy.index'))
            ->assertOk()->assertSee('Caraga Regional Journalism Academy')->assertSee('No academy logo');
        $this->post(route('academy.logo.upload'), ['logo' => UploadedFile::fake()->createWithContent('logo.txt', 'not an image')])
            ->assertSessionHasErrors('logo');
        $this->post(route('academy.logo.upload'), ['logo' => UploadedFile::fake()->image('logo.png')])
            ->assertSessionHasNoErrors();

        $path = AppSetting::query()->findOrFail('academy_logo')->value['path'];
        Storage::disk('local')->assertExists($path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated_academy_logo', 'model_id' => 'academy_logo']);
        $this->get(route('academy.index'))->assertSee(route('academy.logo'));
        $this->get(route('academy.logo'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('academy.registrar.attendance', ['date' => '2026-12-19']))
            ->assertOk()->assertSee('src="'.route('academy.branding.show', 'academy').'"', false);
        $this->actingAs($registrar)->get(route('academy.logo'))->assertOk();
    }
}
