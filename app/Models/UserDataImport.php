<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserDataImport extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['error_report' => 'array'];

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
