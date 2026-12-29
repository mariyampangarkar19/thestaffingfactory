<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An email asking a freelancer to join one workspace. Only a hash of the link's token is stored.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $email
 * @property ?string $freelancer_profile_id
 * @property ?string $invited_by
 * @property ?string $code_hash
 * @property int $code_attempts
 * @property Carbon $sent_at
 * @property Carbon $expires_at
 * @property ?Carbon $accepted_at
 * @property ?Carbon $code_sent_at
 */
class WorkspaceInvitation extends Model
{
    use BelongsToTenant, HasUuids;

    public const VALID_DAYS = 7;

    protected $fillable = ['email'];

    protected $hidden = ['token_hash', 'code_hash'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'expires_at' => 'datetime', 'accepted_at' => 'datetime', 'code_sent_at' => 'datetime'];
    }

    /** @param Builder<self> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('accepted_at')->where('expires_at', '>', now());
    }

    public static function findByToken(string $token): ?self
    {
        return self::query()->open()->where('token_hash', self::hashToken($token))->first();
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** @return BelongsTo<FreelancerProfile, $this> */
    public function freelancerProfile(): BelongsTo
    {
        return $this->belongsTo(FreelancerProfile::class);
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
