<?php

namespace App\Models;

use Database\Factories\ClinicClosureFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** 臨時休診日 */
class ClinicClosure extends Model
{
    /** @use HasFactory<ClinicClosureFactory> */
    use HasFactory;
}
