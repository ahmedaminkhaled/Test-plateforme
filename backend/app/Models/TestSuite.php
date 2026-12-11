<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestSuite extends Model
{
    use HasFactory;

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id', 'user_story_id', 'title', 'objective', 'status', 'case_count',
    ];

    protected $casts = ['case_count' => 'integer'];

    public function userStory(): BelongsTo
    {
        return $this->belongsTo(UserStory::class, 'user_story_id', 'id');
    }

    public function testCases(): HasMany
    {
        return $this->hasMany(TestCase::class, 'suite_id', 'id');
    }
}
