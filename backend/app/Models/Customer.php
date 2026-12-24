<?php

namespace App\Models;

use App\Traits\HasUuid;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, HasUuid, SoftDeletes;

    protected $hidden = ['id'];

    protected $fillable = [
        'uuid',
        'first_name',
        'last_name',
        'email',
        'phone',
        'address',
        'status',
        'total_spent',
        'company_id',
    ];

    /* -------------------------------------------------------------
     |  Relationships
     | ------------------------------------------------------------- */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
