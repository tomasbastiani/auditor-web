<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Prospect extends Model
{
    use BelongsToAgency, HasFactory;

    public const STATUSES = ['lead', 'contacted', 'proposal_sent', 'won', 'lost'];

    protected $fillable = ['agency_id', 'name', 'company', 'email', 'phone', 'notes', 'status'];

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }
}
