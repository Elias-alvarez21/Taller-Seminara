<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LcpRun extends Model
{
    protected $fillable = ['operation', 'status', 'started_at', 'finished_at', 'summary', 'error'];

    protected $casts = ['started_at' => 'datetime', 'finished_at' => 'datetime', 'summary' => 'array'];
}
