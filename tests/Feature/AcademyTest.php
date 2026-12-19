<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\FinalResult;
use App\Models\LearnerContestant;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AcademyTest extends TestCase
{
    use RefreshDatabase;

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
        )->create();
        $group = Contest::factory()->for(
            ContestCategory::factory()->create(['type' => 'group', 'name' => 'Group Event']), 'category'
        )->create();
        $learner = LearnerContestant::create(['full_name' => 'LAST, FIRST', 'lrn' => '001234567890']);
        $person = Contestant::factory()->for($individual)->for($division)->create([
            'full_name' => 'LAST, FIRST', 'school' => 'Primary School', 'learner_contestant_id' => $learner->id,
        ]);
        $team = Contestant::factory()->for($group)->for($division)->create(['school' => 'Team School']);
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
        $this->get(route('academy.registrar.index'))->assertOk()->assertSee('Preview attendance sheet');
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Caraga Regional Journalism Academy')->assertSee('December 19, 2026')
            ->assertSee('001234567890')->assertSee('LAST, FIRST')->assertSee('GROUP MEMBER')
            ->assertDontSee('NOT SELECTED')->assertSee('Learner · NW')->assertSee('ADN')
            ->assertSee('Member School')->assertSee('Time')->assertSee('Signature');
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
            ->assertOk()->assertSee('src="'.route('academy.logo').'"', false);
        $this->actingAs($registrar)->get(route('academy.logo'))->assertOk();
    }
}
