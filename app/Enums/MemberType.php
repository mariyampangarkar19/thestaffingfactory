<?php

namespace App\Enums;

/** How a member of a workspace signs in: office staff to the CRM, freelancers to the portal with their own account. */
enum MemberType: string
{
    case Staff = 'staff';
    case Freelancer = 'freelancer';
}
