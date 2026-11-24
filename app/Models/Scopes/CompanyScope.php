<?php

namespace App\Models\Scopes;

use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class CompanyScope implements Scope
{
    // company ids visible to each user, worked out once per request
    private static array $visibleIds = [];

    /**
     * Enforces strict silo access: a logged-in user only ever sees
     * records belonging to their own company. Super admins bypass
     * this entirely. Unauthenticated contexts (e.g. mid-login lookup,
     * console commands, queued jobs run as "the system") are left
     * unscoped on purpose — apply scoping explicitly in those cases
     * via ->forCompany($id) if needed.
     *
     * Group exception: an admin of a parent company (e.g. ACAS Farms
     * LTD) may also see the companies directly under it (Rice,
     * Poultry, ...). Controllers still filter by the company in the
     * URL, so this only stops the scope from hiding the unit's rows
     * from the group admin; it never mixes units together.
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (! auth()->check()) {
            return;
        }

        $user = auth()->user();

        if ($user->is_super_admin) {
            return;
        }

        $ids = $this->idsFor($user);

        if (count($ids) === 1) {
            $builder->where($model->getTable().'.company_id', $ids[0]);
        } else {
            $builder->whereIn($model->getTable().'.company_id', $ids);
        }
    }

    private function idsFor($user): array
    {
        if (isset(self::$visibleIds[$user->id])) {
            return self::$visibleIds[$user->id];
        }

        $ids = [$user->company_id];

        if ($user->hasRole('company_admin')) {
            $ids = array_merge(
                $ids,
                Company::where('parent_id', $user->company_id)->pluck('id')->all()
            );
        }

        return self::$visibleIds[$user->id] = $ids;
    }
}
