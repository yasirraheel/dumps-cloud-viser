<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lab extends Model
{
    protected $table = 'labs';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'lab_number',
        'item_label',
        'title',
        'topology_image',
        'tasks',
        'source_parts',
        'metadata',
    ];

    protected $casts = [
        'lab_number'   => 'integer',
        'tasks'        => 'array',
        'source_parts' => 'array',
        'metadata'     => 'array',
        'verified_by'  => 'integer',
        'verified_at'  => 'datetime',
    ];
}
