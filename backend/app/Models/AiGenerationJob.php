<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiGenerationJob extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = ['id', 'user_story_id', 'status', 'result', 'error'];

    protected $casts = ['result' => 'array'];
}
