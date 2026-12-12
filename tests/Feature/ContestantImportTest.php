<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\PhaseCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ContestantImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_enclosure1a_imports_individual_and_group_rows_and_reports_unsupported_rows(): void
    {
        $division = Division::factory()->create(['code' => 'ADN', 'name' => 'Agusan del Norte']);
        $this->createContest('News Writing', 'individual', 'Elementary', 'English');
        $this->createContest('Radio Script Writing & Broadcasting', 'group', 'Secondary', 'Filipino');
        $this->createContest('News', 'school_paper', 'Elementary', 'English');

        $response = $this->actingAs($this->admin())
            ->followingRedirects()
            ->post(
                route('admin.registrations.import'),
                ['file' => $this->workbook([
                    ['Elem', 'News Writing', 'Eng', 'Reporter One', 'Female', 'Coach One', 'School One', 'ADN'],
                    ['Sec', 'Radio Script Writing & Broadcasting', 'Fil', 'Radio Team', '', 'Coach Two', 'School Two', 'Agusan del Norte'],
                    ['Elem', 'News', 'Eng', 'School Paper Title', '', 'Coach Three', 'School Three', 'ADN'],
                    ['Elem', 'News Writing', 'Eng', 'Duplicate Reporter', '', 'Coach Four', 'School Four', 'ADN'],
                ])]
            );

        $response->assertOk()
            ->assertSee('Import report')
            ->assertSee('3 imported')
            ->assertSee('1 failed')
            ->assertSee('4 non-empty rows processed')
            ->assertSee('row 4')
            ->assertSee('roster members');
        $this->assertDatabaseCount('contestants', 3);
        $this->assertDatabaseCount('team_members', 0);
        $this->assertSame(5, PhaseCode::query()->count());
        $this->assertDatabaseHas('contestants', [
            'division_id' => $division->id,
            'full_name' => 'REPORTER ONE',
            'school' => 'School One',
        ]);
    }

    public function test_import_rejects_workbooks_missing_required_headings(): void
    {
        $this->createContest('News Writing', 'individual', 'Elementary', 'English');
        $file = $this->workbook(
            [['Elem', 'Reporter One']],
            ['Level', 'Name']
        );

        $this->actingAs($this->admin())
            ->post(route('admin.registrations.import'), ['file' => $file])
            ->assertRedirect(route('admin.registrations.index'));

        $report = session('import_report');

        $this->assertSame(0, $report['imported']);
        $this->assertSame(1, $report['failed']);
        $this->assertStringContainsString('Missing required headings', $report['errors'][0]['message']);
        $this->assertDatabaseCount('contestants', 0);
    }

    public function test_import_supports_school_paper_and_station_headings(): void
    {
        $division = Division::factory()->create(['code' => 'ADN', 'name' => 'Agusan del Norte']);
        $this->createContest('News', 'school_paper', 'Elementary', 'English');
        $this->createContest('Radio Script Writing & Broadcasting', 'group', 'Secondary', 'Filipino');

        $this->actingAs($this->admin())
            ->followingRedirects()
            ->post(
                route('admin.registrations.import'),
                ['file' => $this->workbook([
                    ['Elem', 'News', 'Eng', 'Paper Entry', '', 'Coach One', 'School One', 'ADN', 'The Campus Voice', ''],
                    ['Sec', 'Radio Script Writing & Broadcasting', 'Fil', 'Radio Team', '', 'Coach Two', 'School Two', 'ADN', '', 'Campus Radio'],
                ], [
                    'Level', 'Category', 'Medium', 'Name', 'Gender', 'Coach', 'School', 'Division',
                    'School Paper Name', 'Station Name',
                ])]
            )
            ->assertOk()
            ->assertSee('2 imported');

        $this->assertDatabaseHas('contestants', [
            'division_id' => $division->id,
            'full_name' => 'PAPER ENTRY',
            'school_paper_name' => 'The Campus Voice',
        ]);
        $this->assertDatabaseHas('contestants', [
            'station_name' => 'Campus Radio',
        ]);
    }

    public function test_import_accepts_sex_and_school_paper_aliases_for_non_broadcast_entries(): void
    {
        $division = Division::factory()->create(['code' => 'ADN', 'name' => 'Agusan del Norte']);
        $this->createContest('News Writing', 'individual', 'Elementary', 'English');
        $this->createContest('Collaborative Desktop Publishing', 'group', 'Elementary', 'English');

        $this->actingAs($this->admin())
            ->followingRedirects()
            ->post(
                route('admin.registrations.import'),
                ['file' => $this->workbook([
                    ['Elem', 'News Writing', 'Eng', 'Reporter One', 'Female', 'Coach One', 'School One', 'ADN', 'The Campus Voice', ''],
                    ['Elem', 'Collaborative Desktop Publishing', 'Eng', 'Publishing Team', 'Mixed', 'Coach Two', 'School Two', 'ADN', 'The Ink House', ''],
                ], [
                    'Level', 'Category', 'Medium', 'Name', 'Sex', 'Coach', 'School', 'Division',
                    'School Paper', 'Station Name',
                ])]
            )
            ->assertOk()
            ->assertSee('2 imported');

        $this->assertDatabaseHas('contestants', [
            'division_id' => $division->id,
            'full_name' => 'REPORTER ONE',
            'gender' => 'Female',
            'school_paper_name' => 'The Campus Voice',
        ]);
        $this->assertDatabaseHas('contestants', [
            'full_name' => 'PUBLISHING TEAM',
            'gender' => 'Mixed',
            'school_paper_name' => 'The Ink House',
        ]);
    }

    private function createContest(
        string $name,
        string $type,
        string $level,
        string $language
    ): Contest {
        $category = ContestCategory::factory()->create(['name' => $name, 'type' => $type]);

        return Contest::factory()
            ->for($category, 'category')
            ->create(['level' => $level, 'language' => $language]);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('RTWG_admin', 'web'));

        return $user;
    }

    private function workbook(array $rows, array $headings = [
        'Level',
        'Category',
        'Medium',
        'Name',
        'Gender',
        'Coach',
        'School',
        'Division',
    ]): File
    {
        $export = new class($rows, $headings) implements FromArray, WithHeadings
        {
            public function __construct(
                private readonly array $rows,
                private readonly array $headingRow
            ) {}

            public function array(): array
            {
                return $this->rows;
            }

            public function headings(): array
            {
                return $this->headingRow;
            }
        };

        return UploadedFile::fake()->createWithContent(
            'enclosure-1a.xlsx',
            Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX)
        );
    }
}
