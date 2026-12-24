<?php

namespace App\Models;

use App\Traits\HasUuid;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Random\RandomException;

class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory, HasUuid, SoftDeletes;

    protected $hidden = ['id', 'logo_path', 'deleted_at'];

    protected $appends = ['logo_url'];

    protected $fillable = [
        'uuid',
        'name',
        'company_code',
        'slug',
        'address',
        'phone',
        'email',
        'website',
        'status',
        'logo_path',
        'country',
        'timezone',
        'currency',
        'tax_id',
        'registration_number',
        'industry',
        'plan',
        'trial_ends_at',
        'active_until',
        'locale',
        'default_units',
        'billing_address',
        'notes',
        'setup_complete',
    ];

    protected $casts = [
        'setup_complete' => 'boolean',
        'trial_ends_at' => 'datetime',
        'active_until' => 'datetime',
    ];

    /**
     * The "booted" method of the model.
     *
     * This method is called when the model is booting, and it's a great
     * place to register model event listeners.
     */
    protected static function booted(): void
    {
        /**
         * Listen for the "creating" event on the Company model.
         * This event fires when a new model instance is being saved for the first time.
         * We use this to generate a unique company code if one hasn't been provided.
         */
        static::creating(static function (self $company) {
            if (empty($company->company_code)) {
                // Generate a unique code and assign it to the model.
                $company->company_code = self::generateUniqueCompanyCode($company->name);
            }

            if (empty($company->slug)) {
                // Generate a slug from the company name.
                $company->slug = self::uniqueSlug($company->name);
            }
        });
    }

    /**
     * Generates a unique company code.
     *
     * It creates a code based on the company name and a random number,
     * ensuring the generated code does not already exist in the database.
     *
     * @param  string  $name  The name of the company.
     *
     * @throws RandomException
     */
    private static function generateUniqueCompanyCode(string $name): string
    {
        // Take the first 3 characters of the name, make them uppercase.
        // Fallback to 'CMP' if the name is empty.
        $prefix = strtoupper(substr(Str::slug($name, ''), 0, 3));
        if (empty($prefix)) {
            $prefix = 'CMP';
        }

        // Loop until we find a code that is not already in use.
        do {
            // Generate a random 6-digit number.
            $randomNumber = random_int(100000, 999999);
            $code = $prefix.'-'.$randomNumber;
        } while (self::query()->where('company_code', $code)->exists());

        return $code;
    }

    private static function uniqueSlug(string $name): string
    {
        $slug = Str::slug($name) ?: 'company';
        $try = $slug;
        while (self::withTrashed()->where('slug', $try)->exists()) {
            $try = $slug.'-'.Str::lower(Str::random(5));
        }

        return $try;
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    public function trialEnded(): bool
    {
        return $this->plan === 'Free' && $this->trial_ends_at?->isPast() === true;
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
