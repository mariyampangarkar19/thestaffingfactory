<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A freelancer as a person: one email and one password, however many workspaces they belong to.
 * Their place in each workspace is a row in users (see PortalUser). Office staff have no account.
 *
 * The database lets a workspace read the accounts of its own members, and lets nobody but the person change one:
 * writes only work inside asSelf().
 *
 * @property string $id
 * @property string $email
 * @property string $first_name
 * @property string $last_name
 * @property ?string $phone
 * @property ?string $password
 * @property ?string $remember_token
 * @property ?Carbon $email_verified_at
 */
class Account extends Model
{
    use HasUuids;

    protected $fillable = ['email', 'first_name', 'last_name', 'phone', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed'];
    }

    /** @param array{email: string, first_name: string, last_name: string, phone?: ?string, password: string} $data */
    public static function register(array $data): self
    {
        $account = new self([...$data, 'email' => Str::lower($data['email'])]);
        $account->forceFill(['id' => (string) Str::uuid7(), 'email_verified_at' => now()]);
        self::asSelf($account->id, fn () => $account->save());

        return $account;
    }

    /** Only call this once the person has proved they own the email. */
    public static function findByVerifiedEmail(string $email): ?self
    {
        $id = DB::scalar('select account_id_by_email(?)', [$email]);

        return $id === null ? null : self::asSelf($id, fn () => self::query()->findOrFail($id));
    }

    /** @param array<string, mixed> $credentials password and/or remember_token */
    public function changeCredentials(array $credentials): void
    {
        self::asSelf($this->id, fn () => $this->forceFill($credentials)->save());
    }

    /** @return Collection<int, object{slug: string, name: string}> active workspaces this person belongs to */
    public function workspaces(): Collection
    {
        return collect(DB::select('select slug, name from account_workspaces(?)', [$this->id]));
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private static function asSelf(string $id, Closure $work): mixed
    {
        return DB::transaction(function () use ($id, $work) {
            DB::statement("select set_config('app.account_id', ?, true)", [$id]);
            $result = $work();
            DB::statement("select set_config('app.account_id', '', true)");

            return $result;
        });
    }
}
