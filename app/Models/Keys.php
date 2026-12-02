<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Keys extends Model
{
    use SoftDeletes;

    protected $fillable = [];
    protected $table = 'keys';

    public function keyTags()
    {
        return $this->hasMany(KeysTag::class, 'keys_id');
    }
}
