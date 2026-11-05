<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Unused in the MVP — exists so a future school/college tier has somewhere to attach to. */
#[Fillable(['name', 'type', 'region', 'admin_contact', 'billing_arrangement'])]
class Organization extends Model
{
}
