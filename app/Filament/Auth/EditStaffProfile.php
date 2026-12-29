<?php

namespace App\Filament\Auth;

use App\Actions\Team\CreateStaffMember;
use Closure;
use Filament\Auth\Pages\EditProfile;
use Filament\Schemas\Components\Component;
use Illuminate\Support\Str;

/** A staff member's own name, email and password. A new email must not already be staff in another workspace. */
class EditStaffProfile extends EditProfile
{
    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()
            ->dehydrateStateUsing(fn (?string $state) => $state === null ? null : Str::lower($state))
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (Str::lower((string) $value) !== Str::lower((string) $this->getUser()->getAttribute('email'))) {
                    (CreateStaffMember::freeEmailRule())($attribute, $value, $fail);
                }
            });
    }
}
