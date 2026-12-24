<?php

namespace App\Enums;

/**
 * Built-in roles every agency gets. Permissions are attached in RolesAndPermissionsSeeder.
 */
enum Role: string
{
    case Owner = 'owner';           // the agency itself: everything, and the only role that can change owners
    case Admin = 'admin';           // runs the workspace: team, settings, money and everything below
    case Manager = 'manager';       // runs operations: approves hours, sees money and reports
    case Staff = 'staff';           // day-to-day work: freelancers, clients, requests, assignments, documents
    case Viewer = 'viewer';         // read-only
    case Freelancer = 'freelancer'; // freelancer portal only

    public function label(): string
    {
        return match ($this) {
            self::Owner => __('Owner'),
            self::Admin => __('Admin'),
            self::Manager => __('Manager'),
            self::Staff => __('Staff'),
            self::Viewer => __('Read only'),
            self::Freelancer => __('Freelancer'),
        };
    }

    public function isStaff(): bool
    {
        return $this !== self::Freelancer;
    }

    /** @return list<string> */
    public static function staffValues(): array
    {
        return array_values(array_map(fn (self $r) => $r->value, array_filter(self::cases(), fn (self $r) => $r->isStaff())));
    }
}
