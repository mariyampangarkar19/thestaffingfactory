<?php

namespace App\Models;

use App\Enums\MemberType;
use Illuminate\Database\Eloquent\Builder;

/**
 * A freelancer signed in to the portal: the member row of the workspace in the address.
 *
 * The browser session remembers the account, not the member row. On each request the row is looked up inside the current
 * workspace, so moving to another workspace needs no new sign-in, and a workspace they do not belong to finds nobody.
 */
class PortalUser extends User
{
    protected $table = 'users';

    /** @var array<string, mixed> password and remember token, which live on the account */
    private array $credentials = [];

    protected static function booted(): void
    {
        static::addGlobalScope('freelancers', fn (Builder $query) => $query->where('member_type', MemberType::Freelancer)->whereNull('deactivated_at'));

        static::saving(function (self $user): void {
            if ($user->credentials !== []) {
                $user->account->changeCredentials($user->credentials);
                $user->credentials = [];
            }
        });
    }

    public function setAttribute($key, $value)
    {
        if (in_array($key, [$this->getAuthPasswordName(), $this->getRememberTokenName()], true)) {
            $this->credentials[$key] = $value;

            return $this;
        }

        return parent::setAttribute($key, $value);
    }

    public function getAuthIdentifierName(): string
    {
        return 'account_id';
    }

    public function getAuthPassword(): ?string
    {
        return $this->account?->password;
    }

    public function getRememberToken(): ?string
    {
        return $this->credentials[$this->getRememberTokenName()] ?? $this->account?->remember_token;
    }

    /** Stored links (roles, notifications, documents) treat this as the ordinary user it is. */
    public function getMorphClass(): string
    {
        return (new User)->getMorphClass();
    }

    public function getForeignKey(): string
    {
        return 'user_id';
    }
}
