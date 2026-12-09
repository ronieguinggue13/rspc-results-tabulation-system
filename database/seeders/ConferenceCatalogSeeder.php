<?php

namespace Database\Seeders;

use App\Models\Contest;
use App\Models\ContestCategory;
use App\Models\Criterion;
use App\Models\Division;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

class ConferenceCatalogSeeder extends Seeder
{
    private const LANGUAGES = ['English', 'Filipino'];

    private const DIVISIONS = [
        ['ADN', 'Agusan del Norte'],
        ['ADS', 'Agusan del Sur'],
        ['BAY', 'Bayugan City'],
        ['BIS', 'Bislig City'],
        ['BXU', 'Butuan City'],
        ['CBR', 'Cabadbaran City'],
        ['DIN', 'Dinagat Islands'],
        ['SIA', 'Siargao'],
        ['SCT', 'Surigao City'],
        ['SDN', 'Surigao del Norte'],
        ['SDS', 'Surigao del Sur'],
        ['TAN', 'Tandag City'],
    ];

    private const MAX_POINTS = 100;

    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (self::DIVISIONS as [$code, $name]) {
                Division::updateOrCreate(['code' => $code], ['name' => $name]);
            }

            foreach ($this->categories() as $definition) {
                $weightTotal = round(array_sum(array_column($definition['criteria'], 'weight_percent')), 2);

                if ($weightTotal !== 100.0) {
                    throw new LogicException("Criteria weights for {$definition['name']} must total 100%.");
                }

                $category = ContestCategory::updateOrCreate(
                    ['name' => $definition['name'], 'type' => $definition['type']],
                    [
                        'has_levels' => true,
                        'level_allowed' => count($definition['levels']) > 1
                            ? 'both'
                            : $definition['levels'][0],
                        'is_active' => true,
                    ]
                );

                foreach ($definition['criteria'] as $index => $criterion) {
                    Criterion::updateOrCreate(
                        [
                            'category_id' => $category->id,
                            'group_name' => $criterion['group_name'],
                            'name' => $criterion['name'],
                        ],
                        [
                            'contest_id' => null,
                            'weight_percent' => $criterion['weight_percent'],
                            'max_points' => self::MAX_POINTS,
                            'sort' => $index + 1,
                        ]
                    );
                }

                foreach ($definition['levels'] as $level) {
                    foreach (self::LANGUAGES as $language) {
                        Contest::firstOrCreate(
                            [
                                'category_id' => $category->id,
                                'level' => $level,
                                'language' => $language,
                            ],
                            ['status' => 'draft']
                        );
                    }
                }
            }
        });
    }

    private function categories(): array
    {
        $standardWriting = $this->criteria([
            ['Form & Style', 40],
            ['Content', 50],
            ['Ethics', 10],
        ]);
        $featureWriting = $this->criteria([
            ['Form & Style', 30],
            ['Content', 60],
            ['Ethics', 10],
        ]);
        $columnWriting = $this->criteria([
            ['Form & Style', 30],
            ['Content', 50],
            ['Ethics', 20],
        ]);
        $schoolPaper = $this->criteria([
            ['Form & Style', 40],
            ['Content', 60],
        ], 'Section Evaluation');

        $categories = [
            $this->category('News Writing', 'individual', ['Elementary', 'Secondary'], $standardWriting),
            $this->category('Feature Writing', 'individual', ['Elementary', 'Secondary'], $featureWriting),
            $this->category('Editorial Writing', 'individual', ['Elementary', 'Secondary'], $standardWriting),
            $this->category('Sports Writing', 'individual', ['Elementary', 'Secondary'], $standardWriting),
            $this->category('Copyediting & Headline Writing', 'individual', ['Elementary', 'Secondary'], $this->criteria([
                ['Copyediting', 60],
                ['Headline', 40],
            ])),
            $this->category('Science & Technology Writing', 'individual', ['Elementary', 'Secondary'], $standardWriting),
            $this->category('Photojournalism', 'individual', ['Elementary', 'Secondary'], $this->criteria([
                ['Technical', 40],
                ['Communicative', 40],
                ['Caption', 10],
                ['Ethics', 10],
            ])),
            $this->category('Editorial Cartooning', 'individual', ['Elementary', 'Secondary'], $featureWriting),
            $this->category('Column Writing', 'individual', ['Elementary', 'Secondary'], $columnWriting),
            $this->category('Mobile Journalism', 'individual', ['Secondary'], $this->criteria([
                ['Story & Relevance', 30],
                ['Visual Storytelling', 25],
                ['Editing & Structure', 20],
                ['Audio & Technical', 15],
                ['Impact', 7],
                ['Originality', 3],
            ])),
            $this->category('Radio Script Writing & Broadcasting', 'group', ['Elementary', 'Secondary'], $this->criteria([
                ['Anchor', 15, 'Delivery'],
                ['News Presenter', 10, 'Delivery'],
                ['Technical Application', 25, 'Overall Production'],
                ['Script', 25, 'Overall Production'],
                ['Infomercial', 20, 'Overall Production'],
                ['Adherence to Time', 5, 'Overall Production'],
            ])),
            $this->category('Collaborative Desktop Publishing', 'group', ['Elementary', 'Secondary'], $this->criteria([
                ['Content', 50],
                ['Technical', 40],
                ['Ethics', 10],
            ])),
            $this->category('Online Publishing', 'group', ['Secondary'], $this->criteria([
                ['Content', 30],
                ['Layout', 20],
                ['Technical', 20],
                ['Language', 15],
                ['Ethics', 15],
            ])),
            $this->category('TV Script Writing & Broadcasting', 'group', ['Secondary'], $this->criteria([
                ['Script', 30, 'Overall Newscast'],
                ['Anchor', 12.5, 'Broadcast Presentation'],
                ['Reporter', 12.5, 'Broadcast Presentation'],
                ['Technical Application', 25, 'Overall Newscast'],
                ['Infomercial/DevCom', 15, 'Overall Newscast'],
                ['Time', 5, 'Overall Newscast'],
            ])),
        ];

        foreach (['News', 'Features', 'Editorial', 'Science & Technology', 'Sports'] as $section) {
            $categories[] = $this->category($section, 'school_paper', ['Elementary', 'Secondary'], $schoolPaper);
        }

        $categories[] = $this->category(
            'Layout & Page Design',
            'school_paper',
            ['Elementary', 'Secondary'],
            $this->criteria([
                ['Form & Style', 70],
                ['Content', 30],
            ], 'Section Evaluation')
        );

        return $categories;
    }

    private function category(string $name, string $type, array $levels, array $criteria): array
    {
        return compact('name', 'type', 'levels', 'criteria');
    }

    private function criteria(array $items, string $defaultGroup = 'Overall'): array
    {
        return array_map(
            static fn (array $item): array => [
                'name' => $item[0],
                'weight_percent' => $item[1],
                'group_name' => $item[2] ?? $defaultGroup,
            ],
            $items
        );
    }
}
