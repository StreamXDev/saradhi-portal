<?php

namespace App\Models;

use App\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable, HasApiTokens, HasRoles;
    
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'calling_code',
        'email_verified_at',
        'phone_verified_at',
        'username',
        'password',
        'avatar',
        'profile_photo_updated_at',
        'provider_id',
        'provider_name',
        'fcm_token_ios',
        'fcm_token_android'
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    /*
    protected $hidden = [
        'password',
        'remember_token',
        'created_at', 
        'email_verified_at',
        'updated_at'
    ];
    */

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'profile_photo_updated_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Otp
     */
    public function otp(): MorphOne
    {
        return $this->morphOne(Otp::class, 'authable');
    }

    /**
     * Email verification notification (api)
     */
    public function sendApiEmailVerificationNotification()
    {
        $this->notify(new VerifyEmail); 
    }

}
