<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestCase extends Model
{
    use HasFactory;

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'user_story_id',
        'suite_id',
        'user_story_title',
        'title',
        'objective',
        'preconditions',
        'test_data',
        'steps',
        'expected_result',
        'type',
        'design_technique',
        'acceptance_criterion_covered',
        'status',
        'code_file',
        'code_generated_at',
        'last_run_status',
        'last_run_id',
        'last_run_at',
    ];

    protected $casts = [
        'preconditions' => 'array',
        'test_data' => 'array',
        'steps' => 'array',
        'code_generated_at' => 'datetime',
        'last_run_at' => 'datetime',
    ];

    /**
     * User story this test case belongs to.
     */
    public function userStory(): BelongsTo
    {
        return $this->belongsTo(UserStory::class, 'user_story_id', 'id');
    }

    public function suite(): BelongsTo
    {
        return $this->belongsTo(TestSuite::class, 'suite_id', 'id');
    }

    /**
     * Format into canonical structure conforming strictly to contracts/test_case.schema.json.
     */
    public function toCanonicalArray(): array
    {
        return [
            'id' => $this->id,
            'user_story' => $this->user_story_id,
            'objective' => $this->objective,
            'preconditions' => $this->preconditions ?? [],
            'test_data' => $this->test_data ?? (object)[],
            'steps' => $this->steps ?? [],
            'expected_result' => $this->expected_result,
            'type' => $this->type,
            'design_technique' => $this->design_technique,
            'acceptance_criterion_covered' => $this->acceptance_criterion_covered,
            // Platform extension attributes
            'title' => $this->title,
            'user_story_title' => $this->user_story_title,
            'status' => $this->status,
        ];
    }
}
