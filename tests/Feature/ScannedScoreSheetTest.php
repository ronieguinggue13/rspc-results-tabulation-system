<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\ContestCategory;
use App\Models\Judge;
use App\Models\ScannedScoreSheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ScannedScoreSheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_attach_a_scan_and_only_its_assigned_judge_can_access_it(): void
    {
        Storage::fake('local');
        foreach (['super_admin', 'judge', 'RTWG_admin'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $judgeUser = User::factory()->create();
        $judgeUser->assignRole('judge');
        $judge = Judge::factory()->create(['user_id' => $judgeUser->id]);
        $otherUser = User::factory()->create();
        $otherUser->assignRole('judge');
        $otherJudge = Judge::factory()->create(['user_id' => $otherUser->id]);
        $rtwg = User::factory()->create();
        $rtwg->assignRole('RTWG_admin');
        $contest = Contest::factory()->for(ContestCategory::factory()->create(['type' => 'individual']), 'category')->create();
        $contest->judges()->attach($judge, ['phase' => 1]);
        $contest->judges()->attach($otherJudge, ['phase' => 2]);
        $upload = fn () => UploadedFile::fake()->createWithContent('sheet.pdf', "%PDF-1.4\n%%EOF");

        $this->actingAs($judgeUser)->post(route('scanned-score-sheets.store', $contest), [
            'assignment' => $judge->id.':1', 'scan' => $upload(),
        ])->assertForbidden();
        $this->actingAs($admin)->get(route('admin.assignments.index'))->assertSee('Upload scanned score sheet');
        $this->post(route('scanned-score-sheets.store', $contest), [
            'assignment' => $judge->id.':2', 'scan' => $upload(),
        ])->assertSessionHasErrors('assignment');
        $this->post(route('scanned-score-sheets.store', $contest), [
            'assignment' => $judge->id.':1', 'scan' => UploadedFile::fake()->createWithContent('sheet.txt', 'not a scan'),
        ])->assertSessionHasErrors('scan');
        $this->post(route('scanned-score-sheets.store', $contest), [
            'assignment' => $judge->id.':1', 'scan' => $upload(),
        ])->assertSessionHasNoErrors();

        $scan = ScannedScoreSheet::query()->sole();
        Storage::disk('local')->assertExists($scan->path);
        $this->assertDatabaseCount('scores', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'uploaded_scanned_score_sheet', 'model_id' => (string) $scan->id]);
        $this->get(route('scanned-score-sheets.download', $scan))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($judgeUser)->get(route('scanned-score-sheets.index', ['contest' => $contest, 'phase' => 1]))
            ->assertOk()->assertSee('Download');
        $this->get(route('scanned-score-sheets.download', $scan))->assertOk();
        $this->actingAs($otherUser)->get(route('scanned-score-sheets.download', $scan))->assertForbidden();
        $this->get(route('scanned-score-sheets.index', ['contest' => $contest, 'phase' => 1]))->assertForbidden();
        $this->actingAs($rtwg)->get(route('scanned-score-sheets.download', $scan))->assertForbidden();
        $contest->judges()->detach($judge->id);
        $this->actingAs($judgeUser)->get(route('scanned-score-sheets.download', $scan))->assertForbidden();
    }
}
