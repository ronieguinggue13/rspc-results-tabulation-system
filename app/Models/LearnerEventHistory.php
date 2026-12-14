<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearnerEventHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'learner_contestant_id',
        'conference_name',
        'contest_name',
        'contest_id',
        'contestant_id',
        'registration_id',
        'source',
    ];

    public function learnerContestant(): BelongsTo
    {
        return $this->belongsTo(LearnerContestant::class);
    }

    public function contest(): BelongsTo
    {
        return $this->belongsTo(Contest::class);
    }

    public function contestant(): BelongsTo
    {
        return $this->belongsTo(Contestant::class);
    }
}
