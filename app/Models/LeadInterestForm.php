<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeadInterestForm extends Model
{
    protected $fillable = ['lead_id', 'agent_id', 'purpose', 'property_type', 'bedroom_type', 'budget', 'timeline'];
}
