<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Exams extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'title',
        'status',
        'keys_id',
        'test',
    ];

    protected $table = 'exams';

    public function category()
    {
        return $this->belongsTo(Keys::class, 'keys_id')->withTrashed();
    }

    public function questions()
    {
        return $this->hasMany(KeysTag::class, 'question_id');
    }

    public function examQuestions(): HasMany
    {
        return $this->hasMany(ExamQuestion::class, 'exam_id');
    }
}
