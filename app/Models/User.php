<?php
namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    public const MAIN_ADMIN_EMAIL = 'admin@poltekkes.ac.id';

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'id_prodi',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'is_main_admin'     => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin_akademik' || $this->isProgramAdmin();
    }

    public function isMainAdmin(): bool
    {
        return $this->role === 'admin_akademik'
            && ($this->is_main_admin || strcasecmp($this->email, self::MAIN_ADMIN_EMAIL) === 0);
    }

    public function canManageAccess(): bool
    {
        return $this->isMainAdmin();
    }

    public function isProgramAdmin(): bool
    {
        return $this->role === 'admin_prodi' && $this->id_prodi !== null;
    }
}
