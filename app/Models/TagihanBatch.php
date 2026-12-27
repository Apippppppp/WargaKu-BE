<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TagihanBatch extends Model
{
    protected $table = 'tagihan_batch';
    public $timestamps = false;
    protected $guarded = [];

    public function diterbitkanOleh()
    {
        return $this->belongsTo(Pengguna::class, 'diterbitkan_oleh');
    }

    public function tagihan()
    {
        return $this->hasMany(Tagihan::class, 'batch_id');
    }
}
