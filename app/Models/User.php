<?php

namespace App\Models;

use App\Enums\MemberType;
use App\Enums\Role;
use App\Tenancy\BelongsToTenant;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Traits\HasRoles;

/**
 * A member of one workspace: office staff (CRM) or a freelancer (portal). Staff sign in with the password on this row and
 * belong to one workspace only. A freelancer signs in with their account, which can be a member of many workspaces.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $email
 * @property ?string $locale
 * @property MemberType $member_type
 * @property ?string $account_id
 * @property ?Carbon $deactivated_at
 * @property ?Carbon $tour_completed_at
 */
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use BelongsToTenant, HasFactory, HasRoles, HasUuids, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

    protected $fillable = ['name', 'email', 'phone', 'locale', 'password'];

    protected $attributes = ['member_type' => 'staff', 'account_id' => null, 'deactivated_at' => null];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'tour_completed_at' => 'datetime',
            'password' => 'hashed',
            'member_type' => MemberType::class,
            'deactivated_at' => 'datetime',
        ];
    }

    /** Roles belong to the member, whichever way they signed in. */
    public function guardName(): string
    {
        return 'web';
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->deactivated_at !== null) {
            return false;
        }

        return match ($panel->getId()) {
            'crm' => $this->hasAnyRole(Role::staffValues()),
            'portal' => $this->hasRole(Role::Freelancer->value),
            default => false,
        };
    }

    /**
     * Reset links point at the agency's own workspace and the right panel (CRM for staff, portal for freelancers).
     */
    public function sendPasswordResetNotification($token): void
    {
        $panel = Filament::getPanel($this->hasAnyRole(Role::staffValues()) ? 'crm' : 'portal');
        $slug = $this->tenant()->first()?->slug;
        $previous = URL::getDefaultParameters()['workspace'] ?? null;

        URL::defaults(['workspace' => $slug]);

        try {
            $notification = new ResetPassword($token);
            $notification->url = $panel->getResetPasswordUrl($token, $this);
        } finally {
            URL::defaults(['workspace' => $previous]);
        }

        $this->notify($notification);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return HasOne<FreelancerProfile, $this> */
    public function freelancerProfile(): HasOne
    {
        return $this->hasOne(FreelancerProfile::class);
    }
}
