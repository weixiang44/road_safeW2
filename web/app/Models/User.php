<?php

namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A row in USERS on the User Management database (MySQL, Exabytes).
 * The user ID is the person's MyKad (IC) number, e.g. 900101-04-5123.
 */
class User extends Authenticatable
{
    public const ROLE_PUBLIC = 'ROL0001';
    public const ROLE_POLICE = 'ROL0002';
    public const ROLE_INSPECTOR = 'ROL0003';
    public const ROLE_IT = 'ROL0004';
    public const ROLE_SENIOR_POLICE = 'ROL0005';

    public const POLICE_ROLES = [
        self::ROLE_POLICE,
        self::ROLE_SENIOR_POLICE,
    ];
    /** Short names used in routes and the role middleware. */
    public const ROLE_KEYS = [
        self::ROLE_PUBLIC => 'public',
        self::ROLE_POLICE => 'police',
        self::ROLE_SENIOR_POLICE => 'senior_police',
        self::ROLE_INSPECTOR => 'inspector',
        self::ROLE_IT => 'it',
    ];

    public const ROLE_LABELS = [
        self::ROLE_PUBLIC => 'Public',
        self::ROLE_POLICE => 'Traffic Police',
        self::ROLE_SENIOR_POLICE => 'Senior Traffic Police',
        self::ROLE_INSPECTOR => 'Road Inspector',
        self::ROLE_IT => 'IT Officer',
    ];

    protected $connection = 'users';
    protected $table = 'USERS';
    protected $primaryKey = 'user_id';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'user_id', 'full_name', 'email', 'password', 'phone_number', 'account_status', 'created_at', 'role_id',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
{
    return [
        'created_at' => 'datetime',
        'password' => 'hashed',
        'must_change_password' => 'boolean',
    ];
}

    public function isSeniorPolice(): bool
    {
        return $this->role_id === self::ROLE_SENIOR_POLICE;
    }

    public function isPolice(): bool
    {
        return in_array($this->role_id, 
                        self::POLICE_ROLES);
    }

    public function roleKey(): string
    {
        return self::ROLE_KEYS[$this->role_id] ?? 'public';
    }

    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->role_id] ?? 'Unknown role';
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim($this->full_name));

        return strtoupper(substr($words[0] ?? '', 0, 1).substr($words[1] ?? '', 0, 1));
    }

    /** Where this user lands after signing in. */
    public function homeRoute(): string
    {
        return match ($this->roleKey()) {
            'police','senior_police' => 'police.dashboard',
            'inspector' => 'inspector.dashboard',
            'it' => 'it.audit',
            default => 'reports.dashboard',
        };
    }
}
