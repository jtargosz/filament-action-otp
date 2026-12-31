<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The tenant of the "app" panel.
 */
class Team extends Model
{
    protected $guarded = [];

    /**
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }
}
