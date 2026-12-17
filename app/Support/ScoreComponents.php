<?php

namespace App\Support;

use App\Models\Contest;
use App\Models\Criterion;

class ScoreComponents
{
    public static function usesPublishingSections(Contest $contest, Criterion $criterion): bool
    {
        return $contest->category->type === 'group'
            && $contest->category->name === 'Collaborative Desktop Publishing'
            && in_array(mb_strtolower(trim($criterion->name)), ['content', 'technical', 'ethics'], true);
    }

    public static function labels(Contest $contest, Criterion $criterion): array
    {
        $category = $contest->category->name;
        $name = trim($criterion->name);

        if (self::usesPublishingSections($contest, $criterion)) {
            return ['News', 'Editorial', 'Feature', 'Sports'];
        }

        if (in_array($category, ['Radio Script Writing & Broadcasting', 'TV Script Writing & Broadcasting'], true)
            && strcasecmp($name, 'Anchor') === 0) {
            return ['Anchor 1', 'Anchor 2'];
        }

        if ($category === 'Radio Script Writing & Broadcasting' && strcasecmp($name, 'News Presenter') === 0) {
            return ['News Presenter 1', 'News Presenter 2', 'News Presenter 3', 'News Presenter 4'];
        }

        if ($category === 'TV Script Writing & Broadcasting' && strcasecmp($name, 'Reporter') === 0) {
            return ['Reporter 1', 'Reporter 2', 'Reporter 3', 'Reporter 4'];
        }

        return [];
    }

    public static function optionalPositions(Contest $contest, Criterion $criterion): array
    {
        $labels = self::labels($contest, $criterion);

        return in_array($labels[3] ?? null, ['News Presenter 4', 'Reporter 4'], true) ? [4] : [];
    }
}
