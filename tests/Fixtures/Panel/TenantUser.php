<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel;

use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * A panel user that belongs to every team.
 */
class TenantUser extends PanelUser implements HasTenants
{
    /**
     * @return Collection<int, Team>
     */
    public function getTenants(Panel $panel): Collection
    {
        return Team::query()->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return true;
    }
}
