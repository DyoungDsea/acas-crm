<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Assign one working role to each staff member. Separate from your
// existing Staff page (create/disable users); this only changes
// roles. You cannot change your own role, and you cannot change a
// System Administrator here, so nobody can lock the company out.
class StaffRolePageController extends Controller
{
    public function index(Company $company)
    {
        abort_unless(auth()->user()->can('users.manage'), 403);

        $users = User::where('company_id', $company->id)->with('roles')->orderBy('name')->get();

        return view('company.staff-roles.index', [
            'company' => $company,
            'users' => $users,
            'labels' => RolesAndPermissionsSeeder::LABELS,
            'assignable' => array_keys(array_diff_key(RolesAndPermissionsSeeder::LABELS, ['company_admin' => 1])),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function update(Request $request, Company $company, User $user)
    {
        abort_unless($request->user()->can('users.manage'), 403);
        abort_unless($user->company_id === $company->id, 404);
        abort_if($user->id === $request->user()->id, 422, 'You cannot change your own role.');
        abort_if($user->hasRole('company_admin'), 422, 'A System Administrator\'s role is changed on the Staff page.');

        $assignable = array_keys(array_diff_key(RolesAndPermissionsSeeder::LABELS, ['company_admin' => 1]));
        $data = $request->validate(['role' => ['required', Rule::in($assignable)]]);

        $user->syncRoles([$data['role']]);

        return redirect()->route('company.staff-roles.index', ['company' => $company->slug])
            ->with('status', "{$user->name} is now ".RolesAndPermissionsSeeder::LABELS[$data['role']].'.');
    }
}
