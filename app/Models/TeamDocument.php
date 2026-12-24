<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TeamDocument extends Model
{
    protected $fillable = ['team_id', 'folder_id', 'name', 'path', 'size'];

    protected $hidden = ['path'];
}
